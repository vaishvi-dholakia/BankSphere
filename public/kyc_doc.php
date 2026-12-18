<?php
/**
 * BankSphere — Authorized Customer KYC Document Viewer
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

if ($user['role'] === 'customer' && (int) ($user['customer_id'] ?? 0) !== $customerId) {
    http_response_code(403);
    exit;
}

$filePath = get_customer_kyc_document_path($customerId);
if ($filePath === null || !is_file($filePath)) {
    http_response_code(404);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($filePath);
if (!in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
    http_response_code(403);
    exit;
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($filePath));
header('Content-Disposition: inline; filename="' . basename($filePath) . '"');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
