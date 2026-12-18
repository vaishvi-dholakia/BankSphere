<?php
/**
 * BankSphere — Session Security, CSRF Protection & Flash Messages
 */

declare(strict_types=1);

/**
 * Starts a PHP session with hardened cookie settings if not already active.
 */
function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Returns the active CSRF token, generating one if needed.
 */
function csrf_token(): string
{
    start_secure_session();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Renders a hidden CSRF input field for HTML POST forms.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Validates a submitted CSRF token against the session token in constant time.
 */
function verify_csrf_token(?string $submittedToken): bool
{
    start_secure_session();

    if (empty($_SESSION['csrf_token']) || !is_string($submittedToken)) {
        return false;
    }

    return hash_equals($_SESSION['csrf_token'], $submittedToken);
}

/**
 * Stores a one-time flash message in the session for the next page load (PRG pattern).
 *
 * @param string $type    One of: 'success', 'error', 'warning', 'info'
 * @param string $message Plain-text message (escaped automatically on display)
 */
function set_flash(string $type, string $message): void
{
    start_secure_session();

    $allowed = ['success', 'error', 'warning', 'info'];
    if (!in_array($type, $allowed, true)) {
        $type = 'info';
    }

    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Retrieves and clears all pending flash messages.
 *
 * @return array<int, array{type: string, message: string}>
 */
function get_flashes(): array
{
    start_secure_session();

    $flashes = $_SESSION['flash_messages'] ?? [];
    unset($_SESSION['flash_messages']);

    return is_array($flashes) ? $flashes : [];
}
