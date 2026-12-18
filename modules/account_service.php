<?php
/**
 * BankSphere — Account Opening, Joint Ownership & Staff Account Management Service
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit_service.php';
require_once __DIR__ . '/notification_service.php';

/**
 * Lists all bank accounts held by a customer, including co-holders for joint accounts.
 *
 * @return array<int, array<string, mixed>>
 */
function get_customer_accounts(int $customerId): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT a.account_id, a.request_id, a.account_number, a.account_type,
                a.ownership_type, a.balance, a.status, a.created_at,
                ah.holder_role, ah.can_view, ah.can_transact
         FROM account_holders ah
         INNER JOIN accounts a ON a.account_id = ah.account_id
         WHERE ah.customer_id = :customer_id
           AND ah.holder_status = "active"
           AND ah.can_view = 1
         ORDER BY a.account_id ASC'
    );
    $stmt->execute([':customer_id' => $customerId]);
    $accounts = $stmt->fetchAll();

    if (empty($accounts)) {
        return [];
    }

    $accountIds = array_map(static fn (array $r): int => (int) $r['account_id'], $accounts);
    $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
    $holdersStmt = $pdo->prepare(
        "SELECT ah.account_id, ah.customer_id, ah.holder_role, ah.can_transact,
                c.full_name, u.email
         FROM account_holders ah
         INNER JOIN customers c ON c.customer_id = ah.customer_id
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE ah.account_id IN ($placeholders)
           AND ah.holder_status = 'active'
         ORDER BY FIELD(ah.holder_role, 'primary', 'joint'), ah.account_holder_id ASC"
    );
    $holdersStmt->execute($accountIds);
    $holdersByAccount = [];
    foreach ($holdersStmt->fetchAll() as $h) {
        $holdersByAccount[(int) $h['account_id']][] = $h;
    }

    foreach ($accounts as &$acct) {
        $acct['holders'] = $holdersByAccount[(int) $acct['account_id']] ?? [];
    }

    return $accounts;
}

/**
 * Lists all account-opening requests involving a customer (submitted by them or as joint holder).
 *
 * @return array<int, array<string, mixed>>
 */
function get_customer_account_requests(int $customerId): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT ar.request_id, ar.submitted_by_customer_id, ar.account_type, ar.ownership_type,
                ar.purpose, ar.status, ar.decision_reason, ar.reviewed_at, ar.created_at,
                arh.requested_holder_role,
                a.account_number
         FROM account_request_holders arh
         INNER JOIN account_requests ar ON ar.request_id = arh.request_id
         LEFT JOIN accounts a ON a.request_id = ar.request_id
         WHERE arh.customer_id = :customer_id
         ORDER BY ar.created_at DESC, ar.request_id DESC'
    );
    $stmt->execute([':customer_id' => $customerId]);
    $requests = $stmt->fetchAll();

    if (empty($requests)) {
        return [];
    }

    $reqIds = array_map(static fn (array $r): int => (int) $r['request_id'], $requests);
    $placeholders = implode(',', array_fill(0, count($reqIds), '?'));
    $holdersStmt = $pdo->prepare(
        "SELECT arh.request_id, arh.customer_id, arh.requested_holder_role, c.full_name, u.email
         FROM account_request_holders arh
         INNER JOIN customers c ON c.customer_id = arh.customer_id
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE arh.request_id IN ($placeholders)
         ORDER BY FIELD(arh.requested_holder_role, 'primary', 'joint')"
    );
    $holdersStmt->execute($reqIds);
    $holdersMap = [];
    foreach ($holdersStmt->fetchAll() as $h) {
        $holdersMap[(int) $h['request_id']][] = $h;
    }

    foreach ($requests as &$req) {
        $req['holders'] = $holdersMap[(int) $req['request_id']] ?? [];
    }

    return $requests;
}

/**
 * Submits a new individual or joint account-opening request for a customer.
 *
 * @param array{account_type: string, ownership_type: string, joint_holder_email?: string, purpose: string} $input
 * @return array{ok: bool, errors: array<string, string>, request_id: ?int}
 */
function submit_account_request(int $actorUserId, int $customerId, array $input): array
{
    $accountType      = trim((string) ($input['account_type'] ?? ''));
    $ownershipType    = trim((string) ($input['ownership_type'] ?? ''));
    $jointHolderEmail = strtolower(trim((string) ($input['joint_holder_email'] ?? '')));
    $purpose          = trim((string) ($input['purpose'] ?? ''));

    $errors = [];

    if (!in_array($accountType, ['savings', 'current'], true)) {
        $errors['account_type'] = 'Please select Savings or Current account.';
    }

    if (!in_array($ownershipType, ['individual', 'joint'], true)) {
        $errors['ownership_type'] = 'Please select Individual or Joint ownership.';
    }

    if ($purpose === '' || mb_strlen($purpose) < 5 || mb_strlen($purpose) > 255) {
        $errors['purpose'] = 'Please describe your purpose in 5 to 255 characters.';
    }

    $pdo = get_db();
    $jointCustomer = null;

    if ($ownershipType === 'joint') {
        if ($jointHolderEmail === '' || !filter_var($jointHolderEmail, FILTER_VALIDATE_EMAIL)) {
            $errors['joint_holder_email'] = 'Please enter a valid email address for the joint account co-holder.';
        } else {
            $stmt = $pdo->prepare(
                'SELECT c.customer_id, c.user_id, c.full_name, u.email, u.status
                 FROM users u
                 INNER JOIN customers c ON c.user_id = u.user_id
                 WHERE u.email = :email AND u.role = "customer"
                 LIMIT 1'
            );
            $stmt->execute([':email' => $jointHolderEmail]);
            $jointCustomer = $stmt->fetch();

            if (!$jointCustomer) {
                $errors['joint_holder_email'] = 'No registered BankSphere customer was found with that email address.';
            } elseif ($jointCustomer['status'] !== 'active') {
                $errors['joint_holder_email'] = 'The selected co-holder account is not active.';
            } elseif ((int) $jointCustomer['customer_id'] === $customerId) {
                $errors['joint_holder_email'] = 'You cannot add yourself as the second joint holder.';
            }
        }
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'request_id' => null];
    }

    try {
        $pdo->beginTransaction();

        $reqStmt = $pdo->prepare(
            'INSERT INTO account_requests (submitted_by_customer_id, account_type, ownership_type, purpose, status)
             VALUES (:customer_id, :account_type, :ownership_type, :purpose, "pending")'
        );
        $reqStmt->execute([
            ':customer_id'    => $customerId,
            ':account_type'   => $accountType,
            ':ownership_type' => $ownershipType,
            ':purpose'        => $purpose,
        ]);
        $requestId = (int) $pdo->lastInsertId();

        $holderStmt = $pdo->prepare(
            'INSERT INTO account_request_holders (request_id, customer_id, requested_holder_role)
             VALUES (:request_id, :customer_id, :role)'
        );
        $holderStmt->execute([
            ':request_id'  => $requestId,
            ':customer_id' => $customerId,
            ':role'        => 'primary',
        ]);

        if ($ownershipType === 'joint' && $jointCustomer !== null) {
            $holderStmt->execute([
                ':request_id'  => $requestId,
                ':customer_id' => (int) $jointCustomer['customer_id'],
                ':role'        => 'joint',
            ]);

            create_notification(
                $pdo,
                (int) $jointCustomer['user_id'],
                'Joint Account Request Submitted',
                sprintf('You were added as a joint co-applicant on %s account request #%d.', ucfirst($accountType), $requestId),
                'account',
                'account_request',
                $requestId
            );
        }

        create_notification(
            $pdo,
            $actorUserId,
            'Account Request Submitted',
            sprintf('Your %s %s account request (#%d) has been submitted for bank review.', $ownershipType, $accountType, $requestId),
            'account',
            'account_request',
            $requestId
        );

        log_audit_event(
            $pdo,
            $actorUserId,
            'SUBMIT_ACCOUNT_REQUEST',
            'account_request',
            $requestId,
            sprintf('Submitted %s %s account request', $ownershipType, $accountType)
        );

        $pdo->commit();
        return ['ok' => true, 'errors' => [], 'request_id' => $requestId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere submit account request failed: ' . $e->getMessage());
        return [
            'ok'         => false,
            'errors'     => ['general' => 'Unable to submit account request right now. Please try again.'],
            'request_id' => null,
        ];
    }
}

/**
 * Cancels a customer's own pending account-opening request.
 *
 * @return array{ok: bool, error: ?string}
 */
function cancel_account_request(int $actorUserId, int $customerId, int $requestId): array
{
    $pdo = get_db();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT request_id, submitted_by_customer_id, status
             FROM account_requests
             WHERE request_id = :request_id
             FOR UPDATE'
        );
        $stmt->execute([':request_id' => $requestId]);
        $req = $stmt->fetch();

        if (!$req || (int) $req['submitted_by_customer_id'] !== $customerId) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Account request not found or not owned by you.'];
        }

        if ($req['status'] !== 'pending') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Only pending requests can be cancelled.'];
        }

        $upd = $pdo->prepare('UPDATE account_requests SET status = "cancelled" WHERE request_id = :request_id');
        $upd->execute([':request_id' => $requestId]);

        log_audit_event(
            $pdo,
            $actorUserId,
            'CANCEL_ACCOUNT_REQUEST',
            'account_request',
            $requestId,
            'Customer cancelled pending account request'
        );

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere cancel request failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to cancel request right now.'];
    }
}

/**
 * Lists account-opening requests for Employee review, optionally filtered by status.
 *
 * @return array<int, array<string, mixed>>
 */
function get_account_requests_for_staff(string $statusFilter = 'pending'): array
{
    $pdo = get_db();
    $sql = 'SELECT ar.request_id, ar.submitted_by_customer_id, ar.account_type, ar.ownership_type,
                   ar.purpose, ar.status, ar.decision_reason, ar.reviewed_at, ar.created_at,
                   c.full_name AS primary_name, c.kyc_status AS primary_kyc,
                   u.email AS primary_email,
                   e.full_name AS reviewed_by_name,
                   a.account_number
            FROM account_requests ar
            INNER JOIN customers c ON c.customer_id = ar.submitted_by_customer_id
            INNER JOIN users u ON u.user_id = c.user_id
            LEFT JOIN employees e ON e.employee_id = ar.reviewed_by_employee_id
            LEFT JOIN accounts a ON a.request_id = ar.request_id
            WHERE 1=1';

    $params = [];
    $allowedStatuses = ['pending', 'approved', 'rejected', 'cancelled'];
    if (in_array($statusFilter, $allowedStatuses, true)) {
        $sql .= ' AND ar.status = :status';
        $params[':status'] = $statusFilter;
    }

    $sql .= ' ORDER BY FIELD(ar.status, "pending", "approved", "rejected", "cancelled"), ar.created_at DESC, ar.request_id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Loads full detail for one account-opening request including all applicants and KYC info.
 */
function get_account_request_detail(int $requestId): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT ar.*, e.full_name AS reviewed_by_name, a.account_id, a.account_number
         FROM account_requests ar
         LEFT JOIN employees e ON e.employee_id = ar.reviewed_by_employee_id
         LEFT JOIN accounts a ON a.request_id = ar.request_id
         WHERE ar.request_id = :request_id
         LIMIT 1'
    );
    $stmt->execute([':request_id' => $requestId]);
    $request = $stmt->fetch();

    if (!$request) {
        return null;
    }

    $holdersStmt = $pdo->prepare(
        'SELECT arh.requested_holder_role, c.customer_id, c.user_id, c.full_name, c.phone,
                c.dob, c.address, c.kyc_status, u.email,
                (SELECT COUNT(*) FROM account_holders ah WHERE ah.customer_id = c.customer_id AND ah.holder_status = "active") AS existing_accounts_count
         FROM account_request_holders arh
         INNER JOIN customers c ON c.customer_id = arh.customer_id
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE arh.request_id = :request_id
         ORDER BY FIELD(arh.requested_holder_role, "primary", "joint")'
    );
    $holdersStmt->execute([':request_id' => $requestId]);
    $request['applicants'] = $holdersStmt->fetchAll();

    return $request;
}

/**
 * Generates the next unique BS-prefixed 10-character account number (e.g. BS10000004).
 */
function generate_unique_account_number(PDO $pdo): string
{
    $maxNum = (int) $pdo->query(
        'SELECT COALESCE(MAX(CAST(SUBSTRING(account_number, 3) AS UNSIGNED)), 10000000)
         FROM accounts
         WHERE account_number REGEXP "^BS[0-9]+$"'
    )->fetchColumn();

    $candidate = max(10000001, $maxNum + 1);
    $checkStmt = $pdo->prepare('SELECT 1 FROM accounts WHERE account_number = :num LIMIT 1');

    while (true) {
        $accountNumber = 'BS' . $candidate;
        $checkStmt->execute([':num' => $accountNumber]);
        if (!$checkStmt->fetch()) {
            return $accountNumber;
        }
        $candidate++;
    }
}

/**
 * Approves or rejects a pending account-opening request atomically.
 *
 * @return array{ok: bool, error: ?string, account_number: ?string}
 */
function review_account_request(
    int $employeeUserId,
    int $employeeId,
    int $requestId,
    string $decision,
    string $reason
): array {
    $reason = trim($reason);

    if (!in_array($decision, ['approved', 'rejected'], true)) {
        return ['ok' => false, 'error' => 'Invalid decision selected.', 'account_number' => null];
    }

    if ($reason === '' || mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
        return ['ok' => false, 'error' => 'Please provide a decision reason (5 to 255 characters).', 'account_number' => null];
    }

    $pdo = get_db();

    try {
        $pdo->beginTransaction();

        $reqStmt = $pdo->prepare(
            'SELECT request_id, account_type, ownership_type, status
             FROM account_requests
             WHERE request_id = :request_id
             FOR UPDATE'
        );
        $reqStmt->execute([':request_id' => $requestId]);
        $req = $reqStmt->fetch();

        if (!$req) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Account request not found.', 'account_number' => null];
        }

        if ($req['status'] !== 'pending') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This request has already been processed (' . $req['status'] . ').', 'account_number' => null];
        }

        $applicantsStmt = $pdo->prepare(
            'SELECT arh.customer_id, arh.requested_holder_role, c.user_id, c.full_name
             FROM account_request_holders arh
             INNER JOIN customers c ON c.customer_id = arh.customer_id
             WHERE arh.request_id = :request_id
             ORDER BY FIELD(arh.requested_holder_role, "primary", "joint")'
        );
        $applicantsStmt->execute([':request_id' => $requestId]);
        $applicants = $applicantsStmt->fetchAll();

        if (empty($applicants)) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'No applicants found on this request.', 'account_number' => null];
        }

        $createdAccountNumber = null;

        if ($decision === 'approved') {
            $createdAccountNumber = generate_unique_account_number($pdo);

            $acctStmt = $pdo->prepare(
                'INSERT INTO accounts (request_id, account_number, account_type, ownership_type, balance, status)
                 VALUES (:request_id, :account_number, :account_type, :ownership_type, 0.00, "active")'
            );
            $acctStmt->execute([
                ':request_id'     => $requestId,
                ':account_number' => $createdAccountNumber,
                ':account_type'   => $req['account_type'],
                ':ownership_type' => $req['ownership_type'],
            ]);
            $accountId = (int) $pdo->lastInsertId();

            $holderInsert = $pdo->prepare(
                'INSERT INTO account_holders (account_id, customer_id, holder_role, holder_status, can_view, can_transact)
                 VALUES (:account_id, :customer_id, :holder_role, "active", 1, 1)'
            );

            foreach ($applicants as $app) {
                $holderInsert->execute([
                    ':account_id'  => $accountId,
                    ':customer_id' => (int) $app['customer_id'],
                    ':holder_role' => $app['requested_holder_role'],
                ]);

                create_notification(
                    $pdo,
                    (int) $app['user_id'],
                    'Bank Account Approved',
                    sprintf(
                        'Your %s %s account request #%d was approved. Account number: %s.',
                        $req['ownership_type'],
                        $req['account_type'],
                        $requestId,
                        $createdAccountNumber
                    ),
                    'account',
                    'account',
                    $accountId
                );
            }

            log_audit_event(
                $pdo,
                $employeeUserId,
                'APPROVE_ACCOUNT_REQUEST',
                'account_request',
                $requestId,
                sprintf('Approved %s %s request #%d and created account %s', $req['ownership_type'], $req['account_type'], $requestId, $createdAccountNumber)
            );
        } else {
            foreach ($applicants as $app) {
                create_notification(
                    $pdo,
                    (int) $app['user_id'],
                    'Bank Account Request Rejected',
                    sprintf('Your %s %s account request #%d was rejected. Reason: %s', $req['ownership_type'], $req['account_type'], $requestId, $reason),
                    'account',
                    'account_request',
                    $requestId
                );
            }

            log_audit_event(
                $pdo,
                $employeeUserId,
                'REJECT_ACCOUNT_REQUEST',
                'account_request',
                $requestId,
                sprintf('Rejected request #%d: %s', $requestId, $reason)
            );
        }

        $updReq = $pdo->prepare(
            'UPDATE account_requests
             SET status = :status,
                 reviewed_by_employee_id = :employee_id,
                 decision_reason = :reason,
                 reviewed_at = NOW()
             WHERE request_id = :request_id'
        );
        $updReq->execute([
            ':status'      => $decision,
            ':employee_id' => $employeeId,
            ':reason'      => $reason,
            ':request_id'  => $requestId,
        ]);

        $pdo->commit();
        return ['ok' => true, 'error' => null, 'account_number' => $createdAccountNumber];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere review account request failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to process this request right now.', 'account_number' => null];
    }
}

/**
 * Lists bank accounts for Employee/Admin management views with search & filters.
 *
 * @return array<int, array<string, mixed>>
 */
function get_accounts_for_staff(string $search = '', string $statusFilter = '', string $typeFilter = ''): array
{
    $pdo = get_db();
    $sql = 'SELECT a.account_id, a.account_number, a.account_type, a.ownership_type,
                   a.balance, a.status, a.created_at,
                   GROUP_CONCAT(
                       CONCAT(c.full_name, " (", ah.holder_role, ")")
                       ORDER BY FIELD(ah.holder_role, "primary", "joint")
                       SEPARATOR ", "
                   ) AS holders_summary
            FROM accounts a
            INNER JOIN account_holders ah ON ah.account_id = a.account_id AND ah.holder_status = "active"
            INNER JOIN customers c ON c.customer_id = ah.customer_id
            WHERE 1=1';

    $params = [];

    $trimmed = trim($search);
    if ($trimmed !== '') {
        $sql .= ' AND (a.account_number LIKE :q_acct OR c.full_name LIKE :q_name)';
        $like = '%' . $trimmed . '%';
        $params[':q_acct'] = $like;
        $params[':q_name'] = $like;
    }

    if (in_array($statusFilter, ['active', 'frozen', 'closed'], true)) {
        $sql .= ' AND a.status = :status';
        $params[':status'] = $statusFilter;
    }

    if (in_array($typeFilter, ['savings', 'current'], true)) {
        $sql .= ' AND a.account_type = :account_type';
        $params[':account_type'] = $typeFilter;
    }

    $sql .= ' GROUP BY a.account_id
              ORDER BY a.account_id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Fetches full details & active holders for a single bank account (staff view).
 */
function get_account_detail_for_staff(int $accountId): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT * FROM accounts WHERE account_id = :account_id LIMIT 1');
    $stmt->execute([':account_id' => $accountId]);
    $account = $stmt->fetch();

    if (!$account) {
        return null;
    }

    $holdersStmt = $pdo->prepare(
        'SELECT ah.*, c.full_name, c.phone, c.kyc_status, u.email
         FROM account_holders ah
         INNER JOIN customers c ON c.customer_id = ah.customer_id
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE ah.account_id = :account_id
         ORDER BY FIELD(ah.holder_role, "primary", "joint"), ah.account_holder_id ASC'
    );
    $holdersStmt->execute([':account_id' => $accountId]);
    $account['holders'] = $holdersStmt->fetchAll();

    return $account;
}

/**
 * Updates an account's operational status (active, frozen, closed) with integrity checks.
 *
 * @return array{ok: bool, error: ?string}
 */
function update_account_status_by_staff(int $actorUserId, int $accountId, string $newStatus, string $reason): array
{
    $reason = trim($reason);

    if (!in_array($newStatus, ['active', 'frozen', 'closed'], true)) {
        return ['ok' => false, 'error' => 'Invalid account status selected.'];
    }

    if ($reason === '' || mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
        return ['ok' => false, 'error' => 'Please enter a reason (5 to 255 characters).'];
    }

    $pdo = get_db();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT account_id, account_number, balance, status
             FROM accounts
             WHERE account_id = :account_id
             FOR UPDATE'
        );
        $stmt->execute([':account_id' => $accountId]);
        $account = $stmt->fetch();

        if (!$account) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Account not found.'];
        }

        if ($account['status'] === $newStatus) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Account is already ' . ucfirst($newStatus) . '.'];
        }

        if ($account['status'] === 'closed') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Closed accounts cannot be reopened.'];
        }

        if ($newStatus === 'closed' && (float) $account['balance'] > 0.00) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Cannot close an account with a non-zero simulated balance.'];
        }

        $upd = $pdo->prepare('UPDATE accounts SET status = :status WHERE account_id = :account_id');
        $upd->execute([
            ':status'     => $newStatus,
            ':account_id' => $accountId,
        ]);

        // Notify all active holders
        $holdersStmt = $pdo->prepare(
            'SELECT c.user_id
             FROM account_holders ah
             INNER JOIN customers c ON c.customer_id = ah.customer_id
             WHERE ah.account_id = :account_id AND ah.holder_status = "active"'
        );
        $holdersStmt->execute([':account_id' => $accountId]);
        foreach ($holdersStmt->fetchAll() as $holder) {
            create_notification(
                $pdo,
                (int) $holder['user_id'],
                'Account Status Updated',
                sprintf('Account %s status was changed to %s. Reason: %s', $account['account_number'], ucfirst($newStatus), $reason),
                'account',
                'account',
                $accountId
            );
        }

        log_audit_event(
            $pdo,
            $actorUserId,
            'UPDATE_ACCOUNT_STATUS',
            'account',
            $accountId,
            sprintf('Changed %s status from %s to %s: %s', $account['account_number'], $account['status'], $newStatus, $reason)
        );

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere update account status failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to update account status right now.'];
    }
}
