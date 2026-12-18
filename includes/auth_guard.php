<?php
/**
 * BankSphere — Authentication & Role-Based Access Control (RBAC) Guards
 *
 * Include this file at the top of protected pages before any HTML output.
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../modules/auth_service.php';

if (!defined('SESSION_IDLE_TIMEOUT')) {
    define('SESSION_IDLE_TIMEOUT', 1800); // 30 minutes
}

/**
 * Validates that a post-login redirect target is a safe internal relative path.
 */
function sanitize_next_path(?string $next, string $fallback): string
{
    if (!is_string($next)) {
        return $fallback;
    }

    $trimmed = ltrim(trim($next), '/');
    if ($trimmed === '') {
        return $fallback;
    }

    // Block protocol schemes, protocol-relative URLs, backslashes, and newlines
    if (
        str_contains($trimmed, '://')
        || str_starts_with($next, '//')
        || str_contains($trimmed, '\\')
        || preg_match('/[\r\n]/', $trimmed)
        || str_starts_with($trimmed, 'logout.php')
    ) {
        return $fallback;
    }

    return $trimmed;
}

/**
 * Computes the current request's internal relative path (e.g. 'customer/dashboard.php')
 * for post-login redirect preservation.
 */
function current_relative_path(): string
{
    $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
    if (BASE_URL !== '' && str_starts_with($scriptName, BASE_URL . '/')) {
        $relative = substr($scriptName, strlen(BASE_URL) + 1);
    } else {
        $relative = ltrim($scriptName, '/');
    }

    return $relative !== '' ? $relative : 'index.php';
}

/**
 * Redirects already-authenticated users away from guest-only pages (login/register).
 */
function require_guest(): void
{
    $user = current_user();
    if ($user !== null) {
        redirect(dashboard_path_for_role($user['role']));
    }
}

/**
 * Ensures an authenticated, active user session exists; otherwise redirects to login.
 *
 * @return array{user_id: int, email: string, role: string, full_name: string, customer_id: ?int, employee_id: ?int}
 */
function require_login(): array
{
    start_secure_session();
    $user = current_user();

    if ($user === null || empty($user['user_id'])) {
        set_flash('warning', 'Please sign in to access that page.');
        $next = urlencode(current_relative_path());
        redirect('login.php?next=' . $next);
    }

    // Enforce idle session timeout
    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    if ($lastActivity > 0 && (time() - $lastActivity) > SESSION_IDLE_TIMEOUT) {
        logout_current_user();
        set_flash('warning', 'Your session expired due to inactivity. Please sign in again.');
        redirect('login.php');
    }

    // Re-verify account status in DB so suspended/deactivated users lose access immediately
    try {
        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT role, status FROM users WHERE user_id = :user_id LIMIT 1');
        $stmt->execute([':user_id' => (int) $user['user_id']]);
        $row = $stmt->fetch();

        if (!$row || $row['status'] !== 'active') {
            logout_current_user();
            set_flash('error', 'Your session is no longer valid because the account is inactive or suspended.');
            redirect('login.php');
        }

        $_SESSION['user']['role'] = (string) $row['role'];
    } catch (Throwable $e) {
        error_log('BankSphere session status check failed: ' . $e->getMessage());
    }

    $_SESSION['last_activity'] = time();
    return $_SESSION['user'];
}

/**
 * Restricts page access to one or more allowed roles.
 * Responds with HTTP 403 Forbidden and a clean Access Denied screen on mismatch.
 *
 * @param string|array<int, string> $allowedRoles
 * @return array{user_id: int, email: string, role: string, full_name: string, customer_id: ?int, employee_id: ?int}
 */
function require_role(string|array $allowedRoles): array
{
    $user = require_login();
    $roles = is_array($allowedRoles) ? $allowedRoles : [$allowedRoles];

    if (!in_array($user['role'], $roles, true)) {
        http_response_code(403);
        $pageTitle = 'Access Denied';
        $layoutMode = 'app';
        $activePage = '';
        $homePath = dashboard_path_for_role($user['role']);

        require __DIR__ . '/header.php';
        ?>
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">403 &mdash; Access Denied</h2>
                <span class="badge badge-error">Unauthorized Role</span>
            </div>
            <div class="card-body">
                <p>
                    Your current role (<strong><?= e(ucfirst($user['role'])) ?></strong>) does not have permission
                    to view this page.
                </p>
                <a href="<?= e(url($homePath)) ?>" class="btn btn-primary">Return to My Dashboard</a>
            </div>
        </div>
        <?php
        require __DIR__ . '/footer.php';
        exit;
    }

    return $user;
}
