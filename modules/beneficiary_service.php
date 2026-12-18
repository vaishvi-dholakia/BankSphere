<?php
/**
 * BankSphere — Beneficiary Management Service
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit_service.php';

/**
 * Lists saved beneficiaries for a customer.
 *
 * @return array<int, array<string, mixed>>
 */
function get_customer_beneficiaries(int $customerId): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT b.beneficiary_id, b.nickname, b.created_at,
                a.account_id, a.account_number, a.account_type, a.status AS account_status
         FROM beneficiaries b
         INNER JOIN accounts a ON a.account_id = b.beneficiary_account_id
         WHERE b.customer_id = :customer_id
         ORDER BY b.nickname ASC, b.beneficiary_id DESC'
    );
    $stmt->execute([':customer_id' => $customerId]);
    return $stmt->fetchAll();
}

/**
 * Adds a validated BankSphere account as a saved beneficiary.
 *
 * @return array{ok: bool, errors: array<string, string>}
 */
function add_beneficiary(int $actorUserId, int $customerId, string $accountNumber, string $nickname): array
{
    $acctNo = strtoupper(trim($accountNumber));
    $nick   = trim($nickname);
    $errors = [];

    if ($acctNo === '') {
        $errors['account_number'] = 'Please enter a BankSphere account number.';
    }
    if ($nick === '' || mb_strlen($nick) < 2 || mb_strlen($nick) > 80) {
        $errors['nickname'] = 'Nickname must be between 2 and 80 characters.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    $pdo = get_db();
    $acctStmt = $pdo->prepare('SELECT account_id, status FROM accounts WHERE account_number = :num LIMIT 1');
    $acctStmt->execute([':num' => $acctNo]);
    $acct = $acctStmt->fetch();

    if (!$acct) {
        return ['ok' => false, 'errors' => ['account_number' => 'No BankSphere account found with that number.']];
    }
    if ($acct['status'] !== 'active') {
        return ['ok' => false, 'errors' => ['account_number' => 'Only active accounts can be saved as beneficiaries.']];
    }

    $destAccountId = (int) $acct['account_id'];

    $dupStmt = $pdo->prepare(
        'SELECT 1 FROM beneficiaries WHERE customer_id = :cid AND beneficiary_account_id = :aid LIMIT 1'
    );
    $dupStmt->execute([':cid' => $customerId, ':aid' => $destAccountId]);
    if ($dupStmt->fetch()) {
        return ['ok' => false, 'errors' => ['account_number' => 'This account is already in your saved beneficiaries.']];
    }

    $ins = $pdo->prepare(
        'INSERT INTO beneficiaries (customer_id, beneficiary_account_id, nickname)
         VALUES (:cid, :aid, :nick)'
    );
    $ins->execute([
        ':cid'  => $customerId,
        ':aid'  => $destAccountId,
        ':nick' => $nick,
    ]);

    log_audit_event(
        $pdo,
        $actorUserId,
        'ADD_BENEFICIARY',
        'beneficiary',
        (int) $pdo->lastInsertId(),
        sprintf('Saved beneficiary %s (%s)', $nick, $acctNo)
    );

    return ['ok' => true, 'errors' => []];
}

/**
 * Deletes a saved beneficiary owned by the customer.
 */
function delete_beneficiary(int $actorUserId, int $customerId, int $beneficiaryId): bool
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'DELETE FROM beneficiaries WHERE beneficiary_id = :bid AND customer_id = :cid'
    );
    $stmt->execute([':bid' => $beneficiaryId, ':cid' => $customerId]);

    if ($stmt->rowCount() > 0) {
        log_audit_event($pdo, $actorUserId, 'DELETE_BENEFICIARY', 'beneficiary', $beneficiaryId, 'Removed saved beneficiary');
        return true;
    }

    return false;
}
