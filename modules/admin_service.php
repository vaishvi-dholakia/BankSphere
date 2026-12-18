<?php
/**
 * BankSphere — Administrator Oversight, Staff Management, Monitoring & Settings Service
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit_service.php';
require_once __DIR__ . '/auth_service.php';

/**
 * Returns badge counts for the Admin sidebar.
 *
 * @return array{flags: int}
 */
function get_admin_nav_badges(PDO $pdo): array
{
    $flags = (int) $pdo->query('SELECT COUNT(*) FROM suspicious_activity_flags WHERE status = "open"')->fetchColumn();
    return ['flags' => $flags];
}

/**
 * Lists all staff profiles (employees & admins) joined with users.
 *
 * @return array<int, array<string, mixed>>
 */
function get_all_employees(): array
{
    $pdo = get_db();
    return $pdo->query(
        'SELECT e.*, u.email, u.role, u.status AS user_status
         FROM employees e
         INNER JOIN users u ON u.user_id = e.user_id
         ORDER BY FIELD(u.role, "admin", "employee"), e.employee_id ASC'
    )->fetchAll();
}

/**
 * Creates a new Bank Employee user and profile atomically.
 *
 * @param array{email: string, password: string, full_name: string, employee_code: string, phone: string, department: string, designation: string, hired_at: string} $input
 * @return array{ok: bool, errors: array<string, string>, employee_id: ?int}
 */
function create_employee_account(int $adminUserId, array $input): array
{
    $email       = strtolower(trim((string) ($input['email'] ?? '')));
    $password    = (string) ($input['password'] ?? '');
    $fullName    = trim((string) ($input['full_name'] ?? ''));
    $empCode     = strtoupper(trim((string) ($input['employee_code'] ?? '')));
    $phone       = trim((string) ($input['phone'] ?? ''));
    $department  = trim((string) ($input['department'] ?? ''));
    $designation = trim((string) ($input['designation'] ?? ''));
    $hiredAt     = trim((string) ($input['hired_at'] ?? date('Y-m-d')));

    $errors = [];
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Valid email address is required.';
    }
    $pwErr = validate_password_strength($password);
    if ($pwErr !== null) {
        $errors['password'] = $pwErr;
    }
    if ($fullName === '' || mb_strlen($fullName) < 2) {
        $errors['full_name'] = 'Full name is required.';
    }
    if ($empCode === '' || !preg_match('/^[A-Z0-9_-]{3,30}$/', $empCode)) {
        $errors['employee_code'] = 'Employee code must be 3-30 alphanumeric characters.';
    }
    if ($phone === '' || mb_strlen($phone) < 10) {
        $errors['phone'] = 'Valid phone number is required.';
    }
    if ($department === '') {
        $errors['department'] = 'Department is required.';
    }
    if ($designation === '') {
        $errors['designation'] = 'Designation is required.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hiredAt)) {
        $errors['hired_at'] = 'Valid hire date (YYYY-MM-DD) is required.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'employee_id' => null];
    }

    $pdo = get_db();
    $dupEmail = $pdo->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
    $dupEmail->execute([':email' => $email]);
    if ($dupEmail->fetch()) {
        return ['ok' => false, 'errors' => ['email' => 'Email already exists.'], 'employee_id' => null];
    }

    $dupCode = $pdo->prepare('SELECT 1 FROM employees WHERE employee_code = :code LIMIT 1');
    $dupCode->execute([':code' => $empCode]);
    if ($dupCode->fetch()) {
        return ['ok' => false, 'errors' => ['employee_code' => 'Employee code already exists.'], 'employee_id' => null];
    }

    try {
        $pdo->beginTransaction();

        $uStmt = $pdo->prepare(
            'INSERT INTO users (email, password_hash, role, status) VALUES (:email, :hash, "employee", "active")'
        );
        $uStmt->execute([
            ':email' => $email,
            ':hash'  => password_hash($password, PASSWORD_DEFAULT),
        ]);
        $newUserId = (int) $pdo->lastInsertId();

        $eStmt = $pdo->prepare(
            'INSERT INTO employees (user_id, employee_code, full_name, phone, department, designation, hired_at)
             VALUES (:uid, :code, :name, :phone, :dept, :desig, :hired)'
        );
        $eStmt->execute([
            ':uid'   => $newUserId,
            ':code'  => $empCode,
            ':name'  => $fullName,
            ':phone' => $phone,
            ':dept'  => $department,
            ':desig' => $designation,
            ':hired' => $hiredAt,
        ]);
        $empId = (int) $pdo->lastInsertId();

        log_audit_event($pdo, $adminUserId, 'CREATE_EMPLOYEE', 'employee', $empId, sprintf('Created employee %s (%s)', $fullName, $empCode));

        $pdo->commit();
        return ['ok' => true, 'errors' => [], 'employee_id' => $empId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere create employee failed: ' . $e->getMessage());
        return ['ok' => false, 'errors' => ['general' => 'Unable to create employee right now.'], 'employee_id' => null];
    }
}

/**
 * Activates or deactivates a user account (employee or customer).
 *
 * @return array{ok: bool, error: ?string}
 */
function update_user_status_by_admin(int $adminUserId, int $targetUserId, string $newStatus): array
{
    if (!in_array($newStatus, ['active', 'inactive', 'suspended'], true)) {
        return ['ok' => false, 'error' => 'Invalid user status.'];
    }
    if ($targetUserId === $adminUserId) {
        return ['ok' => false, 'error' => 'You cannot deactivate your own administrator account.'];
    }

    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT user_id, email, status FROM users WHERE user_id = :uid LIMIT 1');
    $stmt->execute([':uid' => $targetUserId]);
    $target = $stmt->fetch();
    if (!$target) {
        return ['ok' => false, 'error' => 'User not found.'];
    }

    $upd = $pdo->prepare('UPDATE users SET status = :status WHERE user_id = :uid');
    $upd->execute([':status' => $newStatus, ':uid' => $targetUserId]);

    log_audit_event(
        $pdo,
        $adminUserId,
        'UPDATE_USER_STATUS',
        'user',
        $targetUserId,
        sprintf('Changed %s status from %s to %s', $target['email'], $target['status'], $newStatus)
    );

    return ['ok' => true, 'error' => null];
}

/**
 * Lists system-wide transactions for Admin oversight.
 *
 * @return array<int, array<string, mixed>>
 */
function get_all_transactions_for_admin(string $typeFilter = '', string $search = ''): array
{
    $pdo = get_db();
    $sql = 'SELECT t.*, sa.account_number AS source_account_number, da.account_number AS dest_account_number,
                   u.email AS initiated_by_email
            FROM transactions t
            LEFT JOIN accounts sa ON sa.account_id = t.source_account_id
            LEFT JOIN accounts da ON da.account_id = t.destination_account_id
            INNER JOIN users u ON u.user_id = t.initiated_by_user_id
            WHERE 1=1';
    $params = [];

    if (in_array($typeFilter, ['deposit', 'withdrawal', 'transfer'], true)) {
        $sql .= ' AND t.transaction_type = :type';
        $params[':type'] = $typeFilter;
    }

    $trimmed = trim($search);
    if ($trimmed !== '') {
        $sql .= ' AND (t.reference_no LIKE :q_ref OR sa.account_number LIKE :q_src OR da.account_number LIKE :q_dst)';
        $like = '%' . $trimmed . '%';
        $params[':q_ref'] = $like;
        $params[':q_src'] = $like;
        $params[':q_dst'] = $like;
    }

    $sql .= ' ORDER BY t.created_at DESC, t.transaction_id DESC LIMIT 150';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Lists rule-based suspicious-activity flags for Admin monitoring.
 *
 * @return array<int, array<string, mixed>>
 */
function get_suspicious_flags(string $statusFilter = 'open'): array
{
    $pdo = get_db();
    $sql = 'SELECT f.*, a.account_number, a.status AS account_status,
                   t.reference_no, t.transaction_type, t.amount,
                   u.email AS reviewed_by_email
            FROM suspicious_activity_flags f
            INNER JOIN accounts a ON a.account_id = f.account_id
            INNER JOIN transactions t ON t.transaction_id = f.transaction_id
            LEFT JOIN users u ON u.user_id = f.reviewed_by_user_id
            WHERE 1=1';
    $params = [];

    if (in_array($statusFilter, ['open', 'reviewed', 'dismissed'], true)) {
        $sql .= ' AND f.status = :status';
        $params[':status'] = $statusFilter;
    }

    $sql .= ' ORDER BY FIELD(f.status, "open", "reviewed", "dismissed"), FIELD(f.severity, "high", "medium", "low"), f.created_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Marks a suspicious-activity flag as reviewed or dismissed with notes.
 *
 * @return array{ok: bool, error: ?string}
 */
function review_suspicious_flag(int $adminUserId, int $flagId, string $newStatus, string $notes): array
{
    if (!in_array($newStatus, ['reviewed', 'dismissed'], true)) {
        return ['ok' => false, 'error' => 'Invalid flag resolution status.'];
    }
    $notes = trim($notes);
    if ($notes === '' || mb_strlen($notes) < 3) {
        return ['ok' => false, 'error' => 'Please enter review notes.'];
    }

    $pdo = get_db();
    $upd = $pdo->prepare(
        'UPDATE suspicious_activity_flags
         SET status = :status, reviewed_by_user_id = :uid, notes = :notes, reviewed_at = NOW()
         WHERE flag_id = :fid'
    );
    $upd->execute([
        ':status' => $newStatus,
        ':uid'    => $adminUserId,
        ':notes'  => mb_substr($notes, 0, 255),
        ':fid'    => $flagId,
    ]);

    log_audit_event($pdo, $adminUserId, 'REVIEW_ACTIVITY_FLAG', 'suspicious_activity_flag', $flagId, sprintf('Marked flag #%d as %s: %s', $flagId, $newStatus, $notes));
    return ['ok' => true, 'error' => null];
}

/**
 * Fetches immutable audit logs with optional search.
 *
 * @return array<int, array<string, mixed>>
 */
function get_audit_logs(string $search = '', int $limit = 150): array
{
    $pdo = get_db();
    $sql = 'SELECT al.*, u.email AS actor_email, u.role AS actor_role
            FROM audit_logs al
            INNER JOIN users u ON u.user_id = al.actor_user_id
            WHERE 1=1';
    $params = [];

    $trimmed = trim($search);
    if ($trimmed !== '') {
        $sql .= ' AND (al.action LIKE :q_act OR u.email LIKE :q_email OR al.details LIKE :q_det)';
        $like = '%' . $trimmed . '%';
        $params[':q_act']   = $like;
        $params[':q_email'] = $like;
        $params[':q_det']   = $like;
    }

    $sql .= ' ORDER BY al.created_at DESC, al.log_id DESC LIMIT ' . max(1, min(300, $limit));
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Fetches all configurable system settings.
 *
 * @return array<int, array<string, mixed>>
 */
function get_all_system_settings(): array
{
    $pdo = get_db();
    return $pdo->query('SELECT * FROM system_settings ORDER BY setting_key ASC')->fetchAll();
}

/**
 * Updates system_settings values with positive numeric validation.
 *
 * @param array<string, string> $values
 * @return array{ok: bool, error: ?string}
 */
function update_system_settings(int $adminUserId, array $values): array
{
    $pdo = get_db();
    $existing = get_all_system_settings();
    $allowedKeys = array_column($existing, 'setting_key');

    try {
        $pdo->beginTransaction();
        $upd = $pdo->prepare(
            'UPDATE system_settings SET setting_value = :val, updated_by_user_id = :uid WHERE setting_key = :key'
        );

        foreach ($allowedKeys as $key) {
            if (!isset($values[$key])) {
                continue;
            }
            $raw = trim((string) $values[$key]);
            if (!is_numeric($raw) || (float) $raw <= 0) {
                $pdo->rollBack();
                return ['ok' => false, 'error' => "Setting '$key' must be a positive number."];
            }
            $formatted = $key === 'rapid_tx_count_threshold'
                ? (string) max(1, (int) $raw)
                : number_format((float) $raw, 2, '.', '');
            $upd->execute([
                ':val' => $formatted,
                ':uid' => $adminUserId,
                ':key' => $key,
            ]);
        }

        log_audit_event($pdo, $adminUserId, 'UPDATE_SYSTEM_SETTINGS', 'system_settings', null, 'Updated system limits and monitoring thresholds');
        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere settings update failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to update settings right now.'];
    }
}

/**
 * Computes Chart.js analytics series for Admin Reports.
 *
 * @return array{tx_by_type: array<string, float>, accounts_by_type: array<string, int>}
 */
function get_admin_analytics_data(): array
{
    $pdo = get_db();

    $txRows = $pdo->query(
        'SELECT transaction_type, COALESCE(SUM(amount), 0) AS total_amount
         FROM transactions
         WHERE status = "completed"
         GROUP BY transaction_type'
    )->fetchAll();

    $txByType = ['deposit' => 0.0, 'withdrawal' => 0.0, 'transfer' => 0.0];
    foreach ($txRows as $r) {
        $txByType[(string) $r['transaction_type']] = (float) $r['total_amount'];
    }

    $acctRows = $pdo->query(
        'SELECT CONCAT(account_type, "_", ownership_type) AS bucket, COUNT(*) AS cnt
         FROM accounts
         WHERE status != "closed"
         GROUP BY account_type, ownership_type'
    )->fetchAll();

    $accountsByType = [];
    foreach ($acctRows as $r) {
        $accountsByType[(string) $r['bucket']] = (int) $r['cnt'];
    }

    return [
        'tx_by_type'       => $txByType,
        'accounts_by_type' => $accountsByType,
    ];
}
