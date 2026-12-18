<?php
/**
 * BankSphere — Shared Formatting, Escaping, and Navigation Helpers
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/session.php';

/**
 * Escapes text safely for HTML output to prevent Cross-Site Scripting (XSS).
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Builds an application URL relative to BASE_URL.
 */
function url(string $path = ''): string
{
    $trimmed = ltrim($path, '/');
    return $trimmed === '' ? (BASE_URL === '' ? '/' : BASE_URL . '/') : BASE_URL . '/' . $trimmed;
}

/**
 * Redirects safely to an internal path and terminates execution.
 */
function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Formats a numeric/decimal monetary amount with the configured currency symbol.
 */
function format_currency(float|int|string|null $amount): string
{
    $value = (float) ($amount ?? 0);
    $sign = $value < 0 ? '-' : '';
    return $sign . CURRENCY_SYMBOL . number_format(abs($value), 2);
}

/**
 * Formats a MySQL DATETIME string into a readable local date & time.
 */
function format_datetime(?string $datetime): string
{
    if (empty($datetime)) {
        return '—';
    }

    try {
        $dt = new DateTime($datetime);
        return $dt->format('d M Y, h:i A');
    } catch (Throwable) {
        return e($datetime);
    }
}

/**
 * Returns the authenticated user array from session, or null if not logged in.
 *
 * @return array{user_id: int, email: string, role: string, full_name: string}|null
 */
function current_user(): ?array
{
    start_secure_session();
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

/**
 * Returns 'is-active' CSS class if the sidebar item matches the current page key.
 */
function nav_active(string $key, string $activePage): string
{
    return $key === $activePage ? 'is-active' : '';
}
