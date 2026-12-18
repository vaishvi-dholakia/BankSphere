<?php
/**
 * BankSphere — Authentication & Password Management Service
 *
 * Encapsulates customer registration, multi-role login, session hydration,
 * logout, and authenticated password updates using PDO prepared statements.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/audit_service.php';

/**
 * Returns the default home path for a given user role.
 */
function dashboard_path_for_role(string $role): string
{
    return match ($role) {
        'admin'    => 'admin/dashboard.php',
        'employee' => 'employee/dashboard.php',
        default    => 'customer/dashboard.php',
    };
}

/**
 * Validates password complexity rules used across registration and password change.
 *
 * @return string|null Error message if invalid, or null if acceptable.
 */
function validate_password_strength(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Password must include at least one uppercase letter, one lowercase letter, and one number.';
    }
    return null;
}

/**
 * Registers a new Customer user and linked customer profile atomically.
 *
 * @param array{
 *     full_name: string,
 *     email: string,
 *     phone: string,
 *     dob: string,
 *     address: string,
 *     password: string,
 *     confirm_password: string
 * } $input
 *
 * @return array{ok: bool, errors: array<string, string>, user_id: ?int}
 */
function register_customer(array $input): array
{
    $fullName        = trim((string) ($input['full_name'] ?? ''));
    $email           = strtolower(trim((string) ($input['email'] ?? '')));
    $phone           = trim((string) ($input['phone'] ?? ''));
    $dob             = trim((string) ($input['dob'] ?? ''));
    $address         = trim((string) ($input['address'] ?? ''));
    $password        = (string) ($input['password'] ?? '');
    $confirmPassword = (string) ($input['confirm_password'] ?? '');

    $errors = [];

    if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
        $errors['full_name'] = 'Full name must be between 2 and 120 characters.';
    }

    if ($email === '' || mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }

    $digitsOnlyPhone = preg_replace('/\D+/', '', $phone) ?? '';
    if ($phone === '' || strlen($digitsOnlyPhone) < 10 || strlen($digitsOnlyPhone) > 15 || mb_strlen($phone) > 20) {
        $errors['phone'] = 'Please enter a valid phone number (10 to 15 digits).';
    }

    if ($dob === '') {
        $errors['dob'] = 'Date of birth is required.';
    } else {
        $dobObj = DateTimeImmutable::createFromFormat('Y-m-d', $dob);
        $dobErrors = DateTimeImmutable::getLastErrors();
        if (!$dobObj || ($dobErrors !== false && ($dobErrors['warning_count'] > 0 || $dobErrors['error_count'] > 0))) {
            $errors['dob'] = 'Please enter a valid date of birth (YYYY-MM-DD).';
        } else {
            $today = new DateTimeImmutable('today');
            if ($dobObj >= $today) {
                $errors['dob'] = 'Date of birth must be in the past.';
            } elseif ($dobObj->diff($today)->y < 18) {
                $errors['dob'] = 'You must be at least 18 years old to register.';
            }
        }
    }

    if ($address === '' || mb_strlen($address) < 5 || mb_strlen($address) > 255) {
        $errors['address'] = 'Address must be between 5 and 255 characters.';
    }

    $passwordError = validate_password_strength($password);
    if ($passwordError !== null) {
        $errors['password'] = $passwordError;
    } elseif ($password !== $confirmPassword) {
        $errors['confirm_password'] = 'Password confirmation does not match.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'user_id' => null];
    }

    $pdo = get_db();

    $checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
    $checkStmt->execute([':email' => $email]);
    if ($checkStmt->fetch()) {
        return [
            'ok'      => false,
            'errors'  => ['email' => 'An account with this email address already exists.'],
            'user_id' => null,
        ];
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    try {
        $pdo->beginTransaction();

        $userStmt = $pdo->prepare(
            'INSERT INTO users (email, password_hash, role, status)
             VALUES (:email, :password_hash, :role, :status)'
        );
        $userStmt->execute([
            ':email'         => $email,
            ':password_hash' => $passwordHash,
            ':role'          => 'customer',
            ':status'        => 'active',
        ]);
        $userId = (int) $pdo->lastInsertId();

        $custStmt = $pdo->prepare(
            'INSERT INTO customers (user_id, full_name, phone, dob, address, kyc_status)
             VALUES (:user_id, :full_name, :phone, :dob, :address, :kyc_status)'
        );
        $custStmt->execute([
            ':user_id'    => $userId,
            ':full_name'  => $fullName,
            ':phone'      => $phone,
            ':dob'        => $dob,
            ':address'    => $address,
            ':kyc_status' => 'pending',
        ]);
        $customerId = (int) $pdo->lastInsertId();

        $notifStmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, title, message, type, related_entity_type, related_entity_id)
             VALUES (:user_id, :title, :message, :type, :entity_type, :entity_id)'
        );
        $notifStmt->execute([
            ':user_id'     => $userId,
            ':title'       => 'Welcome to BankSphere',
            ':message'     => 'Your customer profile has been created. Apply for an individual or joint bank account when ready.',
            ':type'        => 'system',
            ':entity_type' => 'customer',
            ':entity_id'   => $customerId,
        ]);

        log_audit_event(
            $pdo,
            $userId,
            'CUSTOMER_REGISTERED',
            'customer',
            $customerId,
            'New customer registration completed'
        );

        $pdo->commit();

        return ['ok' => true, 'errors' => [], 'user_id' => $userId];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((string) $e->getCode() === '23000') {
            return [
                'ok'      => false,
                'errors'  => ['email' => 'An account with this email address already exists.'],
                'user_id' => null,
            ];
        }
        error_log('BankSphere registration failed: ' . $e->getMessage());
        return [
            'ok'      => false,
            'errors'  => ['general' => 'Unable to complete registration right now. Please try again.'],
            'user_id' => null,
        ];
    }
}

/**
 * Authenticates a user by email and password across Customer, Employee, and Admin roles.
 *
 * @return array{ok: bool, error: ?string, user: ?array<string, mixed>}
 */
function authenticate_user(string $email, string $password): array
{
    $normalizedEmail = strtolower(trim($email));

    if ($normalizedEmail === '' || !filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) || $password === '') {
        return ['ok' => false, 'error' => 'Invalid email address or password.', 'user' => null];
    }

    $pdo = get_db();

    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.email, u.password_hash, u.role, u.status,
                c.customer_id, c.full_name AS customer_name,
                e.employee_id, e.full_name AS employee_name
         FROM users u
         LEFT JOIN customers c ON c.user_id = u.user_id
         LEFT JOIN employees e ON e.user_id = u.user_id
         WHERE u.email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $normalizedEmail]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, (string) $row['password_hash'])) {
        return ['ok' => false, 'error' => 'Invalid email address or password.', 'user' => null];
    }

    if ($row['status'] !== 'active') {
        $statusLabel = ucfirst((string) $row['status']);
        return [
            'ok'    => false,
            'error' => "Your account status is currently {$statusLabel}. Please contact an administrator.",
            'user'  => null,
        ];
    }

    // Rehash automatically if PHP updates the default bcrypt/argon algorithm cost
    if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :user_id');
        $rehashStmt->execute([
            ':hash'    => $newHash,
            ':user_id' => (int) $row['user_id'],
        ]);
    }

    $fullName = $row['role'] === 'customer'
        ? (string) ($row['customer_name'] ?? $row['email'])
        : (string) ($row['employee_name'] ?? $row['email']);

    $sessionUser = [
        'user_id'     => (int) $row['user_id'],
        'email'       => (string) $row['email'],
        'role'        => (string) $row['role'],
        'full_name'   => $fullName,
        'customer_id' => $row['customer_id'] !== null ? (int) $row['customer_id'] : null,
        'employee_id' => $row['employee_id'] !== null ? (int) $row['employee_id'] : null,
    ];

    start_secure_session();
    session_regenerate_id(true);
    $_SESSION['user'] = $sessionUser;
    $_SESSION['last_activity'] = time();
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    log_audit_event(
        $pdo,
        (int) $row['user_id'],
        'USER_LOGIN',
        'user',
        (int) $row['user_id'],
        'Successful login as ' . $row['role']
    );

    return ['ok' => true, 'error' => null, 'user' => $sessionUser];
}

/**
 * Logs out the current user cleanly, invalidates the session, and starts a fresh
 * session for flash messaging.
 */
function logout_current_user(): void
{
    start_secure_session();

    $userId = isset($_SESSION['user']['user_id']) ? (int) $_SESSION['user']['user_id'] : null;
    if ($userId !== null) {
        try {
            $pdo = get_db();
            log_audit_event($pdo, $userId, 'USER_LOGOUT', 'user', $userId, 'User logged out');
        } catch (Throwable) {
            // Do not block logout if DB logging is unavailable
        }
    }

    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    session_destroy();

    start_secure_session();
    session_regenerate_id(true);
}

/**
 * Changes the password for the currently authenticated user after verifying
 * their current password.
 *
 * @return array{ok: bool, errors: array<string, string>}
 */
function change_user_password(
    int $userId,
    string $currentPassword,
    string $newPassword,
    string $confirmPassword
): array {
    $errors = [];

    if ($currentPassword === '') {
        $errors['current_password'] = 'Please enter your current password.';
    }

    $strengthError = validate_password_strength($newPassword);
    if ($strengthError !== null) {
        $errors['new_password'] = $strengthError;
    } elseif ($newPassword === $currentPassword) {
        $errors['new_password'] = 'New password must be different from your current password.';
    } elseif ($newPassword !== $confirmPassword) {
        $errors['confirm_password'] = 'New password confirmation does not match.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    $pdo = get_db();
    $stmt = $pdo->prepare('SELECT password_hash, status FROM users WHERE user_id = :user_id LIMIT 1');
    $stmt->execute([':user_id' => $userId]);
    $userRow = $stmt->fetch();

    if (!$userRow || $userRow['status'] !== 'active') {
        return ['ok' => false, 'errors' => ['general' => 'Account is not active.']];
    }

    if (!password_verify($currentPassword, (string) $userRow['password_hash'])) {
        return ['ok' => false, 'errors' => ['current_password' => 'Current password is incorrect.']];
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $updateStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE user_id = :user_id');
    $updateStmt->execute([
        ':hash'    => $newHash,
        ':user_id' => $userId,
    ]);

    session_regenerate_id(true);
    log_audit_event($pdo, $userId, 'PASSWORD_CHANGED', 'user', $userId, 'User updated account password');

    return ['ok' => true, 'errors' => []];
}
