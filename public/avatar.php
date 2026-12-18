<?php
/**
 * BankSphere — Authorized Customer Profile Image Streamer
 *
 * Serves uploaded profile photos stored outside public/ (uploads/profiles/)
 * only to the owning customer or authorized BankSphere staff.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../modules/customer_service.php';

$user = require_login();
$customerId = isset($_GET['customer_id']) ? (int) $_GET['customer_id'] : 0;

if ($customerId <= 0) {
    http_response_code(404);
    exit;
}

// Customers may only view their own profile image; employees & admins may view any customer's image
if ($user['role'] === 'customer' && (int) ($user['customer_id'] ?? 0) !== $customerId) {
    http_response_code(403);
    exit;
}

$customer = get_customer_profile_by_id($customerId);
if (!$customer || empty($customer['profile_image'])) {
    http_response_code(404);
    exit;
}

$filename = basename((string) $customer['profile_image']);
$filePath = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'profiles' . DIRECTORY_SEPARATOR . $filename;

if (!is_file($filePath)) {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($filePath);
$allowed = ['image/jpeg', 'image/png', 'image/webp'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(403);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($filePath));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
readfile($filePath);
exit;
