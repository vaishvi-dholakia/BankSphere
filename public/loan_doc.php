<?php
/**
 * BankSphere — Authorized Loan Supporting Document Viewer
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/loan_service.php';

$user = require_login();
$loanId = isset($_GET['loan_id']) ? (int) $_GET['loan_id'] : 0;
if ($loanId <= 0) {
    http_response_code(404);
    exit;
}

$loan = get_loan_by_id($loanId);
if (!$loan || empty($loan['document_path'])) {
    http_response_code(404);
    exit;
}

if ($user['role'] === 'customer' && (int) $loan['customer_user_id'] !== (int) $user['user_id']) {
    http_response_code(403);
    exit;
}

$filename = basename((string) $loan['document_path']);
$filePath = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'loan_docs' . DIRECTORY_SEPARATOR . $filename;
if (!is_file($filePath)) {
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
header('Content-Disposition: inline; filename="' . $filename . '"');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
