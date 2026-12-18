<?php
/**
 * BankSphere — Logout Handler
 *
 * Clears session data, expires the session cookie, writes an audit entry,
 * and redirects cleanly to the login screen with a flash notice.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../modules/auth_service.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid logout request token.');
        redirect('index.php');
    }
}

logout_current_user();
set_flash('info', 'You have been logged out securely.');
redirect('login.php');
