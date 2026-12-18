<?php
/**
 * BankSphere — Core Simulated Banking & Atomic Transaction Service
 *
 * Implements Deposit, Withdrawal, and Account-to-Account Transfer using:
 *  - InnoDB transactions with SELECT ... FOR UPDATE row-level locking
 *  - Ascending account_id lock ordering on transfers to prevent deadlocks
 *  - Joint-account ownership & can_transact permission enforcement
 *  - Configurable system_settings limits & suspicious-activity flag checks
 *  - Multi-holder notifications and audit logging
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit_service.php';
require_once __DIR__ . '/notification_service.php';

/**
 * Loads system settings key/value pairs with safe fallback defaults.
 *
 * @return array{
 *     max_single_deposit: float,
 *     max_single_withdrawal: float,
 *     max_single_transfer: float,
 *     suspicious_amount_threshold: float,
 *     rapid_tx_count_threshold: int
 * }
 */
function get_banking_limits(?PDO $pdo = null): array
{
    $pdo = $pdo ?? get_db();
    $defaults = [
        'max_single_deposit'          => 100000.00,
        'max_single_withdrawal'       => 50000.00,
        'max_single_transfer'         => 100000.00,
        'suspicious_amount_threshold' => 45000.00,
        'rapid_tx_count_threshold'    => 5,
    ];

    try {
        $rows = $pdo->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
        foreach ($rows as $row) {
            $k = (string) $row['setting_key'];
            if (!array_key_exists($k, $defaults)) {
                continue;
            }
            $defaults[$k] = $k === 'rapid_tx_count_threshold'
                ? max(1, (int) $row['setting_value'])
                : max(0.01, (float) $row['setting_value']);
        }
    } catch (Throwable $e) {
        error_log('BankSphere settings load warning: ' . $e->getMessage());
    }

    return $defaults;
}

/**
 * Returns active, transactable accounts held by a customer for Banking operations.
 *
 * @return array<int, array<string, mixed>>
 */
function get_transactable_customer_accounts(int $customerId): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT a.account_id, a.account_number, a.account_type, a.ownership_type, a.balance, a.status,
                ah.holder_role, ah.can_transact
         FROM account_holders ah
         INNER JOIN accounts a ON a.account_id = ah.account_id
         WHERE ah.customer_id = :customer_id
           AND ah.holder_status = "active"
           AND ah.can_transact = 1
           AND a.status = "active"
         ORDER BY a.account_id ASC'
    );
    $stmt->execute([':customer_id' => $customerId]);
    return $stmt->fetchAll();
}

/**
 * Fetches saved beneficiaries for a customer to pre-populate transfer recipients.
 *
 * @return array<int, array<string, mixed>>
 */
function get_customer_beneficiaries_for_transfer(int $customerId): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT b.beneficiary_id, b.nickname, a.account_id, a.account_number, a.account_type, a.status
         FROM beneficiaries b
         INNER JOIN accounts a ON a.account_id = b.beneficiary_account_id
         WHERE b.customer_id = :customer_id
           AND a.status = "active"
         ORDER BY b.nickname ASC'
    );
    $stmt->execute([':customer_id' => $customerId]);
    return $stmt->fetchAll();
}

/**
 * Parses and validates a positive monetary amount with at most 2 decimal places.
 *
 * @return array{ok: bool, amount: float, formatted: string, error: ?string}
 */
function parse_transaction_amount(string $rawAmount, float $maxLimit, string $operationLabel): array
{
    $trimmed = trim($rawAmount);
    if ($trimmed === '' || !preg_match('/^\d+(?:\.\d{1,2})?$/', $trimmed)) {
        return [
            'ok'        => false,
            'amount'    => 0.0,
            'formatted' => '0.00',
            'error'     => 'Please enter a valid positive amount (up to 2 decimal places).',
        ];
    }

    $amount = round((float) $trimmed, 2);
    if ($amount <= 0.00) {
        return [
            'ok'        => false,
            'amount'    => 0.0,
            'formatted' => '0.00',
            'error'     => 'Amount must be greater than ₹0.00.',
        ];
    }

    if ($amount > $maxLimit) {
        return [
            'ok'        => false,
            'amount'    => $amount,
            'formatted' => number_format($amount, 2, '.', ''),
            'error'     => sprintf(
                '%s amount exceeds the single-transaction limit of ₹%s.',
                ucfirst($operationLabel),
                number_format($maxLimit, 2)
            ),
        ];
    }

    return [
        'ok'        => true,
        'amount'    => $amount,
        'formatted' => number_format($amount, 2, '.', ''),
        'error'     => null,
    ];
}

/**
 * Generates a unique transaction reference number (e.g. TXN20261215123456AB12).
 */
function generate_transaction_reference(PDO $pdo): string
{
    $check = $pdo->prepare('SELECT 1 FROM transactions WHERE reference_no = :ref LIMIT 1');
    for ($i = 0; $i < 10; $i++) {
        $ref = 'TXN' . date('YmdHis') . strtoupper(bin2hex(random_bytes(3)));
        $check->execute([':ref' => $ref]);
        if (!$check->fetch()) {
            return $ref;
        }
    }
    return 'TXN' . date('YmdHis') . random_int(100000, 999999);
}

/**
 * Checks that a customer is an active holder with can_transact = 1 on an account.
 */
function customer_can_transact_account(PDO $pdo, int $customerId, int $accountId): bool
{
    $stmt = $pdo->prepare(
        'SELECT 1
         FROM account_holders
         WHERE account_id = :account_id
           AND customer_id = :customer_id
           AND holder_status = "active"
           AND can_transact = 1
         LIMIT 1'
    );
    $stmt->execute([
        ':account_id'  => $accountId,
        ':customer_id' => $customerId,
    ]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Fetches all active holders (user_id, full_name) for an account to send notifications.
 *
 * @return array<int, array{user_id: int, full_name: string, holder_role: string}>
 */
function get_active_account_holder_users(PDO $pdo, int $accountId): array
{
    $stmt = $pdo->prepare(
        'SELECT c.user_id, c.full_name, ah.holder_role
         FROM account_holders ah
         INNER JOIN customers c ON c.customer_id = ah.customer_id
         WHERE ah.account_id = :account_id
           AND ah.holder_status = "active"'
    );
    $stmt->execute([':account_id' => $accountId]);
    return $stmt->fetchAll();
}

/**
 * Evaluates rule-based demo suspicious-activity checks inside the active DB transaction.
 */
function evaluate_suspicious_activity_flags(
    PDO $pdo,
    int $transactionId,
    int $accountId,
    float $amount,
    array $limits
): void {
    $threshold = (float) $limits['suspicious_amount_threshold'];
    if ($amount > $threshold) {
        $severity = $amount >= ($threshold * 2) ? 'high' : 'medium';
        $rule = sprintf('SINGLE_TX_EXCEEDS_THRESHOLD (%.2f)', $threshold);
        $ins = $pdo->prepare(
            'INSERT INTO suspicious_activity_flags (transaction_id, account_id, rule_triggered, severity, status)
             VALUES (:tx_id, :acct_id, :rule, :severity, "open")'
        );
        $ins->execute([
            ':tx_id'    => $transactionId,
            ':acct_id'  => $accountId,
            ':rule'     => $rule,
            ':severity' => $severity,
        ]);
    }

    $rapidThreshold = (int) $limits['rapid_tx_count_threshold'];
    $countStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM transactions
         WHERE (source_account_id = :acct_id_src OR destination_account_id = :acct_id_dst)
           AND status = "completed"
           AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)'
    );
    $countStmt->execute([
        ':acct_id_src' => $accountId,
        ':acct_id_dst' => $accountId,
    ]);
    $recentCount = (int) $countStmt->fetchColumn();

    if ($recentCount >= $rapidThreshold) {
        $dupStmt = $pdo->prepare(
            'SELECT 1
             FROM suspicious_activity_flags
             WHERE account_id = :acct_id
               AND rule_triggered LIKE "RAPID_TX_ACTIVITY%"
               AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)
             LIMIT 1'
        );
        $dupStmt->execute([':acct_id' => $accountId]);
        if (!$dupStmt->fetch()) {
            $insRapid = $pdo->prepare(
                'INSERT INTO suspicious_activity_flags (transaction_id, account_id, rule_triggered, severity, status)
                 VALUES (:tx_id, :acct_id, :rule, "medium", "open")'
            );
            $insRapid->execute([
                ':tx_id'   => $transactionId,
                ':acct_id' => $accountId,
                ':rule'    => sprintf('RAPID_TX_ACTIVITY (%d tx in 10 min)', $recentCount),
            ]);
        }
    }
}

/**
 * Performs an atomic simulated deposit into an active account held by the customer.
 *
 * @return array{ok: bool, errors: array<string, string>, reference_no: ?string}
 */
function perform_deposit(
    int $actorUserId,
    int $customerId,
    string $actorName,
    int $accountId,
    string $rawAmount,
    string $description = ''
): array {
    $pdo = get_db();
    $limits = get_banking_limits($pdo);
    $errors = [];

    if ($accountId <= 0) {
        $errors['account_id'] = 'Please select an active account.';
    }

    $amtCheck = parse_transaction_amount($rawAmount, (float) $limits['max_single_deposit'], 'deposit');
    if (!$amtCheck['ok']) {
        $errors['amount'] = (string) $amtCheck['error'];
    }

    $desc = trim($description);
    if (mb_strlen($desc) > 255) {
        $errors['description'] = 'Remark cannot exceed 255 characters.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'reference_no' => null];
    }

    if (!customer_can_transact_account($pdo, $customerId, $accountId)) {
        return [
            'ok'           => false,
            'errors'       => ['account_id' => 'You do not have permission to transact on this account.'],
            'reference_no' => null,
        ];
    }

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare(
            'SELECT account_id, account_number, ownership_type, balance, status
             FROM accounts
             WHERE account_id = :account_id
             FOR UPDATE'
        );
        $lockStmt->execute([':account_id' => $accountId]);
        $account = $lockStmt->fetch();

        if (!$account || $account['status'] !== 'active') {
            $pdo->rollBack();
            return [
                'ok'           => false,
                'errors'       => ['account_id' => 'Selected account is not active and cannot accept deposits.'],
                'reference_no' => null,
            ];
        }

        $updStmt = $pdo->prepare(
            'UPDATE accounts SET balance = balance + :amount WHERE account_id = :account_id'
        );
        $updStmt->execute([
            ':amount'     => $amtCheck['formatted'],
            ':account_id' => $accountId,
        ]);

        $refNo = generate_transaction_reference($pdo);
        $finalDesc = $desc !== '' ? $desc : 'Simulated deposit';

        $txStmt = $pdo->prepare(
            'INSERT INTO transactions
                (reference_no, transaction_type, source_account_id, destination_account_id, amount, initiated_by_user_id, status, description, posted_at)
             VALUES
                (:ref, "deposit", NULL, :dest_id, :amount, :actor_id, "completed", :desc, NOW())'
        );
        $txStmt->execute([
            ':ref'      => $refNo,
            ':dest_id'  => $accountId,
            ':amount'   => $amtCheck['formatted'],
            ':actor_id' => $actorUserId,
            ':desc'     => $finalDesc,
        ]);
        $transactionId = (int) $pdo->lastInsertId();

        evaluate_suspicious_activity_flags($pdo, $transactionId, $accountId, $amtCheck['amount'], $limits);

        $holders = get_active_account_holder_users($pdo, $accountId);
        foreach ($holders as $holder) {
            $isActor = (int) $holder['user_id'] === $actorUserId;
            $title = $account['ownership_type'] === 'joint' && !$isActor
                ? 'Joint Account Credited'
                : 'Deposit Successful';
            $msg = sprintf(
                '₹%s was deposited into %s %s (%s). Ref: %s',
                number_format($amtCheck['amount'], 2),
                $account['ownership_type'] === 'joint' ? 'joint account' : 'account',
                $account['account_number'],
                $isActor ? 'by you' : 'by ' . $actorName,
                $refNo
            );
            create_notification($pdo, (int) $holder['user_id'], $title, $msg, 'transaction', 'transaction', $transactionId);
        }

        log_audit_event(
            $pdo,
            $actorUserId,
            'SIMULATED_DEPOSIT',
            'transaction',
            $transactionId,
            sprintf('Deposited ₹%s into %s (%s)', number_format($amtCheck['amount'], 2), $account['account_number'], $refNo)
        );

        $pdo->commit();
        return ['ok' => true, 'errors' => [], 'reference_no' => $refNo];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere deposit failed: ' . $e->getMessage());
        return [
            'ok'           => false,
            'errors'       => ['general' => 'Unable to process deposit right now. Please try again.'],
            'reference_no' => null,
        ];
    }
}

/**
 * Performs an atomic simulated withdrawal from an active account held by the customer.
 *
 * @return array{ok: bool, errors: array<string, string>, reference_no: ?string}
 */
function perform_withdrawal(
    int $actorUserId,
    int $customerId,
    string $actorName,
    int $accountId,
    string $rawAmount,
    string $description = ''
): array {
    $pdo = get_db();
    $limits = get_banking_limits($pdo);
    $errors = [];

    if ($accountId <= 0) {
        $errors['account_id'] = 'Please select an active account.';
    }

    $amtCheck = parse_transaction_amount($rawAmount, (float) $limits['max_single_withdrawal'], 'withdrawal');
    if (!$amtCheck['ok']) {
        $errors['amount'] = (string) $amtCheck['error'];
    }

    $desc = trim($description);
    if (mb_strlen($desc) > 255) {
        $errors['description'] = 'Remark cannot exceed 255 characters.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'reference_no' => null];
    }

    if (!customer_can_transact_account($pdo, $customerId, $accountId)) {
        return [
            'ok'           => false,
            'errors'       => ['account_id' => 'You do not have permission to transact on this account.'],
            'reference_no' => null,
        ];
    }

    try {
        $pdo->beginTransaction();

        $lockStmt = $pdo->prepare(
            'SELECT account_id, account_number, ownership_type, balance, status
             FROM accounts
             WHERE account_id = :account_id
             FOR UPDATE'
        );
        $lockStmt->execute([':account_id' => $accountId]);
        $account = $lockStmt->fetch();

        if (!$account || $account['status'] !== 'active') {
            $pdo->rollBack();
            return [
                'ok'           => false,
                'errors'       => ['account_id' => 'Selected account is not active and cannot process withdrawals.'],
                'reference_no' => null,
            ];
        }

        if (round((float) $account['balance'], 2) < $amtCheck['amount']) {
            $pdo->rollBack();
            return [
                'ok'           => false,
                'errors'       => ['amount' => 'Insufficient simulated balance in the selected account.'],
                'reference_no' => null,
            ];
        }

        $updStmt = $pdo->prepare(
            'UPDATE accounts SET balance = balance - :amount WHERE account_id = :account_id'
        );
        $updStmt->execute([
            ':amount'     => $amtCheck['formatted'],
            ':account_id' => $accountId,
        ]);

        $refNo = generate_transaction_reference($pdo);
        $finalDesc = $desc !== '' ? $desc : 'Simulated withdrawal';

        $txStmt = $pdo->prepare(
            'INSERT INTO transactions
                (reference_no, transaction_type, source_account_id, destination_account_id, amount, initiated_by_user_id, status, description, posted_at)
             VALUES
                (:ref, "withdrawal", :src_id, NULL, :amount, :actor_id, "completed", :desc, NOW())'
        );
        $txStmt->execute([
            ':ref'      => $refNo,
            ':src_id'   => $accountId,
            ':amount'   => $amtCheck['formatted'],
            ':actor_id' => $actorUserId,
            ':desc'     => $finalDesc,
        ]);
        $transactionId = (int) $pdo->lastInsertId();

        evaluate_suspicious_activity_flags($pdo, $transactionId, $accountId, $amtCheck['amount'], $limits);

        $holders = get_active_account_holder_users($pdo, $accountId);
        foreach ($holders as $holder) {
            $isActor = (int) $holder['user_id'] === $actorUserId;
            $title = $account['ownership_type'] === 'joint' && !$isActor
                ? 'Joint Account Debited'
                : 'Withdrawal Successful';
            $msg = sprintf(
                '₹%s was withdrawn from %s %s (%s). Ref: %s',
                number_format($amtCheck['amount'], 2),
                $account['ownership_type'] === 'joint' ? 'joint account' : 'account',
                $account['account_number'],
                $isActor ? 'by you' : 'by ' . $actorName,
                $refNo
            );
            create_notification($pdo, (int) $holder['user_id'], $title, $msg, 'transaction', 'transaction', $transactionId);
        }

        log_audit_event(
            $pdo,
            $actorUserId,
            'SIMULATED_WITHDRAWAL',
            'transaction',
            $transactionId,
            sprintf('Withdrew ₹%s from %s (%s)', number_format($amtCheck['amount'], 2), $account['account_number'], $refNo)
        );

        $pdo->commit();
        return ['ok' => true, 'errors' => [], 'reference_no' => $refNo];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere withdrawal failed: ' . $e->getMessage());
        return [
            'ok'           => false,
            'errors'       => ['general' => 'Unable to process withdrawal right now. Please try again.'],
            'reference_no' => null,
        ];
    }
}

/**
 * Performs an atomic Account-to-Account transfer using ordered FOR UPDATE row locking.
 *
 * @return array{ok: bool, errors: array<string, string>, reference_no: ?string}
 */
function perform_transfer(
    int $actorUserId,
    int $customerId,
    string $actorName,
    int $sourceAccountId,
    string $destAccountNumber,
    string $rawAmount,
    string $description = ''
): array {
    $pdo = get_db();
    $limits = get_banking_limits($pdo);
    $errors = [];

    $destNumber = strtoupper(trim($destAccountNumber));

    if ($sourceAccountId <= 0) {
        $errors['source_account_id'] = 'Please select a source account.';
    }

    if ($destNumber === '') {
        $errors['destination_account_number'] = 'Please enter the destination BankSphere account number.';
    }

    $amtCheck = parse_transaction_amount($rawAmount, (float) $limits['max_single_transfer'], 'transfer');
    if (!$amtCheck['ok']) {
        $errors['amount'] = (string) $amtCheck['error'];
    }

    $desc = trim($description);
    if (mb_strlen($desc) > 255) {
        $errors['description'] = 'Remark cannot exceed 255 characters.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'reference_no' => null];
    }

    if (!customer_can_transact_account($pdo, $customerId, $sourceAccountId)) {
        return [
            'ok'           => false,
            'errors'       => ['source_account_id' => 'You do not have permission to transfer from this account.'],
            'reference_no' => null,
        ];
    }

    // Resolve destination account ID first
    $destLookup = $pdo->prepare(
        'SELECT account_id, status FROM accounts WHERE account_number = :num LIMIT 1'
    );
    $destLookup->execute([':num' => $destNumber]);
    $destRow = $destLookup->fetch();

    if (!$destRow) {
        return [
            'ok'           => false,
            'errors'       => ['destination_account_number' => 'Destination account number was not found.'],
            'reference_no' => null,
        ];
    }

    $destAccountId = (int) $destRow['account_id'];
    if ($destAccountId === $sourceAccountId) {
        return [
            'ok'           => false,
            'errors'       => ['destination_account_number' => 'Source and destination accounts must be different.'],
            'reference_no' => null,
        ];
    }

    try {
        $pdo->beginTransaction();

        // Lock accounts in ascending account_id order to prevent deadlocks
        $firstId = min($sourceAccountId, $destAccountId);
        $secondId = max($sourceAccountId, $destAccountId);

        $lockStmt = $pdo->prepare(
            'SELECT account_id, account_number, ownership_type, balance, status
             FROM accounts
             WHERE account_id = :account_id
             FOR UPDATE'
        );

        $lockStmt->execute([':account_id' => $firstId]);
        $firstLocked = $lockStmt->fetch();

        $lockStmt->execute([':account_id' => $secondId]);
        $secondLocked = $lockStmt->fetch();

        $sourceAccount = $firstId === $sourceAccountId ? $firstLocked : $secondLocked;
        $destAccount   = $firstId === $destAccountId ? $firstLocked : $secondLocked;

        if (!$sourceAccount || $sourceAccount['status'] !== 'active') {
            $pdo->rollBack();
            return [
                'ok'           => false,
                'errors'       => ['source_account_id' => 'Your source account is not active.'],
                'reference_no' => null,
            ];
        }

        if (!$destAccount || $destAccount['status'] !== 'active') {
            $pdo->rollBack();
            return [
                'ok'           => false,
                'errors'       => ['destination_account_number' => 'Destination account is currently ' . ($destAccount['status'] ?? 'unavailable') . ' and cannot receive transfers.'],
                'reference_no' => null,
            ];
        }

        if (round((float) $sourceAccount['balance'], 2) < $amtCheck['amount']) {
            $pdo->rollBack();
            return [
                'ok'           => false,
                'errors'       => ['amount' => 'Insufficient simulated balance in your source account.'],
                'reference_no' => null,
            ];
        }

        $debitStmt = $pdo->prepare('UPDATE accounts SET balance = balance - :amount WHERE account_id = :id');
        $debitStmt->execute([':amount' => $amtCheck['formatted'], ':id' => $sourceAccountId]);

        $creditStmt = $pdo->prepare('UPDATE accounts SET balance = balance + :amount WHERE account_id = :id');
        $creditStmt->execute([':amount' => $amtCheck['formatted'], ':id' => $destAccountId]);

        $refNo = generate_transaction_reference($pdo);
        $finalDesc = $desc !== '' ? $desc : ('Transfer to ' . $destAccount['account_number']);

        $txStmt = $pdo->prepare(
            'INSERT INTO transactions
                (reference_no, transaction_type, source_account_id, destination_account_id, amount, initiated_by_user_id, status, description, posted_at)
             VALUES
                (:ref, "transfer", :src_id, :dest_id, :amount, :actor_id, "completed", :desc, NOW())'
        );
        $txStmt->execute([
            ':ref'      => $refNo,
            ':src_id'   => $sourceAccountId,
            ':dest_id'  => $destAccountId,
            ':amount'   => $amtCheck['formatted'],
            ':actor_id' => $actorUserId,
            ':desc'     => $finalDesc,
        ]);
        $transactionId = (int) $pdo->lastInsertId();

        evaluate_suspicious_activity_flags($pdo, $transactionId, $sourceAccountId, $amtCheck['amount'], $limits);

        $srcHolders  = get_active_account_holder_users($pdo, $sourceAccountId);
        $destHolders = get_active_account_holder_users($pdo, $destAccountId);

        foreach ($srcHolders as $holder) {
            $isActor = (int) $holder['user_id'] === $actorUserId;
            $msg = sprintf(
                '₹%s was transferred from %s to %s (%s). Ref: %s',
                number_format($amtCheck['amount'], 2),
                $sourceAccount['account_number'],
                $destAccount['account_number'],
                $isActor ? 'by you' : 'by ' . $actorName,
                $refNo
            );
            create_notification($pdo, (int) $holder['user_id'], 'Transfer Sent', $msg, 'transaction', 'transaction', $transactionId);
        }

        foreach ($destHolders as $holder) {
            $msg = sprintf(
                '₹%s was credited to %s from %s. Ref: %s',
                number_format($amtCheck['amount'], 2),
                $destAccount['account_number'],
                $sourceAccount['account_number'],
                $refNo
            );
            create_notification($pdo, (int) $holder['user_id'], 'Transfer Received', $msg, 'transaction', 'transaction', $transactionId);
        }

        log_audit_event(
            $pdo,
            $actorUserId,
            'SIMULATED_TRANSFER',
            'transaction',
            $transactionId,
            sprintf(
                'Transferred ₹%s from %s to %s (%s)',
                number_format($amtCheck['amount'], 2),
                $sourceAccount['account_number'],
                $destAccount['account_number'],
                $refNo
            )
        );

        $pdo->commit();
        return ['ok' => true, 'errors' => [], 'reference_no' => $refNo];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere transfer failed: ' . $e->getMessage());
        return [
            'ok'           => false,
            'errors'       => ['general' => 'Unable to complete transfer right now. Please try again.'],
            'reference_no' => null,
        ];
    }
}

/**
 * Fetches filtered transaction history across a customer's viewable accounts.
 *
 * @param array{
 *     account_id?: int,
 *     type?: string,
 *     from_date?: string,
 *     to_date?: string,
 *     q?: string
 * } $filters
 * @return array<int, array<string, mixed>>
 */
function get_customer_transactions(int $customerId, array $filters = [], int $limit = 100): array
{
    $pdo = get_db();

    $acctStmt = $pdo->prepare(
        'SELECT ah.account_id
         FROM account_holders ah
         WHERE ah.customer_id = :customer_id
           AND ah.holder_status = "active"
           AND ah.can_view = 1'
    );
    $acctStmt->execute([':customer_id' => $customerId]);
    $heldAccountIds = array_map('intval', $acctStmt->fetchAll(PDO::FETCH_COLUMN));

    if (empty($heldAccountIds)) {
        return [];
    }

    $selectedAccountId = (int) ($filters['account_id'] ?? 0);
    if ($selectedAccountId > 0) {
        if (!in_array($selectedAccountId, $heldAccountIds, true)) {
            return [];
        }
        $targetIds = [$selectedAccountId];
    } else {
        $targetIds = $heldAccountIds;
    }

    $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
    $sql = "SELECT t.transaction_id, t.reference_no, t.transaction_type,
                   t.source_account_id, t.destination_account_id, t.amount,
                   t.initiated_by_user_id, t.status, t.description, t.created_at,
                   sa.account_number AS source_account_number,
                   da.account_number AS dest_account_number,
                   COALESCE(c.full_name, e.full_name, u.email) AS initiated_by_name
            FROM transactions t
            LEFT JOIN accounts sa ON sa.account_id = t.source_account_id
            LEFT JOIN accounts da ON da.account_id = t.destination_account_id
            LEFT JOIN users u ON u.user_id = t.initiated_by_user_id
            LEFT JOIN customers c ON c.user_id = u.user_id
            LEFT JOIN employees e ON e.user_id = u.user_id
            WHERE (t.source_account_id IN ($placeholders) OR t.destination_account_id IN ($placeholders))";

    $params = array_merge($targetIds, $targetIds);

    $type = trim((string) ($filters['type'] ?? ''));
    if (in_array($type, ['deposit', 'withdrawal', 'transfer'], true)) {
        $sql .= ' AND t.transaction_type = ?';
        $params[] = $type;
    }

    $fromDate = trim((string) ($filters['from_date'] ?? ''));
    if ($fromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
        $sql .= ' AND t.created_at >= ?';
        $params[] = $fromDate . ' 00:00:00';
    }

    $toDate = trim((string) ($filters['to_date'] ?? ''));
    if ($toDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
        $sql .= ' AND t.created_at <= ?';
        $params[] = $toDate . ' 23:59:59';
    }

    $q = trim((string) ($filters['q'] ?? ''));
    if ($q !== '') {
        $sql .= ' AND (t.reference_no LIKE ? OR t.description LIKE ?)';
        $like = '%' . $q . '%';
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= ' ORDER BY t.created_at DESC, t.transaction_id DESC LIMIT ' . max(1, min(500, $limit));

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

