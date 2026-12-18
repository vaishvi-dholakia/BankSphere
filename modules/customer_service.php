<?php
/**
 * BankSphere — Customer Profile, KYC & Directory Service
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit_service.php';
require_once __DIR__ . '/notification_service.php';

/**
 * Fetches a customer profile joined with users by user_id.
 */
function get_customer_profile_by_user_id(int $userId): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT c.customer_id, c.user_id, c.full_name, c.phone, c.dob, c.address,
                c.profile_image, c.kyc_status, c.created_at, c.updated_at,
                u.email, u.status AS user_status
         FROM customers c
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE c.user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute([':user_id' => $userId]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Fetches a customer profile joined with users by customer_id.
 */
function get_customer_profile_by_id(int $customerId): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT c.customer_id, c.user_id, c.full_name, c.phone, c.dob, c.address,
                c.profile_image, c.kyc_status, c.created_at, c.updated_at,
                u.email, u.status AS user_status
         FROM customers c
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE c.customer_id = :customer_id
         LIMIT 1'
    );
    $stmt->execute([':customer_id' => $customerId]);
    $row = $stmt->fetch();

    return $row ?: null;
}

/**
 * Updates editable customer profile details and optional profile image upload.
 *
 * @param array{full_name: string, phone: string, address: string} $input
 * @param array<string, mixed>|null $uploadedFile Entry from $_FILES['profile_image']
 * @return array{ok: bool, errors: array<string, string>}
 */
function update_customer_profile(int $userId, int $customerId, array $input, ?array $uploadedFile = null): array
{
    $fullName = trim((string) ($input['full_name'] ?? ''));
    $phone    = trim((string) ($input['phone'] ?? ''));
    $address  = trim((string) ($input['address'] ?? ''));

    $errors = [];

    if ($fullName === '' || mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120) {
        $errors['full_name'] = 'Full name must be between 2 and 120 characters.';
    }

    $digitsOnlyPhone = preg_replace('/\D+/', '', $phone) ?? '';
    if ($phone === '' || strlen($digitsOnlyPhone) < 10 || strlen($digitsOnlyPhone) > 15 || mb_strlen($phone) > 20) {
        $errors['phone'] = 'Please enter a valid phone number (10 to 15 digits).';
    }

    if ($address === '' || mb_strlen($address) < 5 || mb_strlen($address) > 255) {
        $errors['address'] = 'Address must be between 5 and 255 characters.';
    }

    $newImageFilename = null;
    $hasUpload = is_array($uploadedFile) && isset($uploadedFile['error']) && (int) $uploadedFile['error'] !== UPLOAD_ERR_NO_FILE;

    if ($hasUpload) {
        $errCode = (int) $uploadedFile['error'];
        if ($errCode !== UPLOAD_ERR_OK) {
            $errors['profile_image'] = 'Profile photo upload failed. Please try again.';
        } else {
            $size = (int) ($uploadedFile['size'] ?? 0);
            $tmpName = (string) ($uploadedFile['tmp_name'] ?? '');

            if ($size <= 0 || $size > 2 * 1024 * 1024) {
                $errors['profile_image'] = 'Profile photo must be smaller than 2 MB.';
            } elseif ($tmpName === '' || !is_uploaded_file($tmpName)) {
                $errors['profile_image'] = 'Invalid uploaded file.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string) $finfo->file($tmpName);
                $allowedMimes = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp',
                ];

                $imgInfo = @getimagesize($tmpName);
                if (!isset($allowedMimes[$mime]) || $imgInfo === false) {
                    $errors['profile_image'] = 'Only valid JPG, PNG, or WebP images are allowed.';
                } else {
                    $ext = $allowedMimes[$mime];
                    $newImageFilename = sprintf('cust_%d_%s.%s', $customerId, bin2hex(random_bytes(8)), $ext);
                }
            }
        }
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors];
    }

    $pdo = get_db();
    $current = get_customer_profile_by_id($customerId);
    if (!$current || (int) $current['user_id'] !== $userId) {
        return ['ok' => false, 'errors' => ['general' => 'Customer profile not found.']];
    }

    $profilesDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'profiles';
    if ($newImageFilename !== null) {
        if (!is_dir($profilesDir)) {
            mkdir($profilesDir, 0755, true);
        }
        $destPath = $profilesDir . DIRECTORY_SEPARATOR . $newImageFilename;
        if (!move_uploaded_file((string) $uploadedFile['tmp_name'], $destPath)) {
            return ['ok' => false, 'errors' => ['profile_image' => 'Could not save uploaded profile photo.']];
        }
    }

    $finalImage = $newImageFilename ?? $current['profile_image'];

    $stmt = $pdo->prepare(
        'UPDATE customers
         SET full_name = :full_name, phone = :phone, address = :address, profile_image = :profile_image
         WHERE customer_id = :customer_id AND user_id = :user_id'
    );
    $stmt->execute([
        ':full_name'     => $fullName,
        ':phone'         => $phone,
        ':address'       => $address,
        ':profile_image' => $finalImage,
        ':customer_id'   => $customerId,
        ':user_id'       => $userId,
    ]);

    // Remove old profile image if replaced
    if ($newImageFilename !== null && !empty($current['profile_image'])) {
        $oldFile = $profilesDir . DIRECTORY_SEPARATOR . basename((string) $current['profile_image']);
        if (is_file($oldFile)) {
            @unlink($oldFile);
        }
    }

    if (isset($_SESSION['user']) && (int) $_SESSION['user']['user_id'] === $userId) {
        $_SESSION['user']['full_name'] = $fullName;
    }

    log_audit_event(
        $pdo,
        $userId,
        'PROFILE_UPDATED',
        'customer',
        $customerId,
        $newImageFilename !== null ? 'Updated profile details and profile photo' : 'Updated profile details'
    );

    return ['ok' => true, 'errors' => []];
}

/**
 * Searches customers for Employee/Admin directory views.
 *
 * @return array<int, array<string, mixed>>
 */
function search_customers_for_staff(string $query = '', string $kycFilter = ''): array
{
    $pdo = get_db();
    $sql = 'SELECT c.customer_id, c.user_id, c.full_name, c.phone, c.dob, c.address,
                   c.profile_image, c.kyc_status, c.created_at,
                   u.email, u.status AS user_status,
                   COUNT(DISTINCT ah.account_id) AS active_accounts_count
            FROM customers c
            INNER JOIN users u ON u.user_id = c.user_id
            LEFT JOIN account_holders ah ON ah.customer_id = c.customer_id AND ah.holder_status = "active"
            WHERE 1=1';

    $params = [];

    $trimmed = trim($query);
    if ($trimmed !== '') {
        $sql .= ' AND (c.full_name LIKE :q_name OR u.email LIKE :q_email OR c.phone LIKE :q_phone)';
        $like = '%' . $trimmed . '%';
        $params[':q_name']  = $like;
        $params[':q_email'] = $like;
        $params[':q_phone'] = $like;
    }

    $allowedKyc = ['pending', 'verified', 'rejected'];
    if (in_array($kycFilter, $allowedKyc, true)) {
        $sql .= ' AND c.kyc_status = :kyc_status';
        $params[':kyc_status'] = $kycFilter;
    }

    $sql .= ' GROUP BY c.customer_id
              ORDER BY c.created_at DESC, c.customer_id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Updates a customer's KYC status (Employee/Admin operation) with audit & notification.
 *
 * @return array{ok: bool, error: ?string}
 */
function update_customer_kyc_status(int $actorUserId, int $customerId, string $newStatus, string $reason = ''): array
{
    $allowed = ['pending', 'verified', 'rejected'];
    if (!in_array($newStatus, $allowed, true)) {
        return ['ok' => false, 'error' => 'Invalid KYC status selected.'];
    }

    $reason = trim($reason);
    if ($newStatus === 'rejected' && $reason !== '' && mb_strlen($reason) > 255) {
        return ['ok' => false, 'error' => 'Discrepancy reason cannot exceed 255 characters.'];
    }

    $pdo = get_db();

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT customer_id, user_id, full_name, kyc_status
             FROM customers
             WHERE customer_id = :customer_id
             FOR UPDATE'
        );
        $stmt->execute([':customer_id' => $customerId]);
        $customer = $stmt->fetch();

        if (!$customer) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Customer record not found.'];
        }

        if ($customer['kyc_status'] === $newStatus) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Customer KYC status is already ' . ucfirst($newStatus) . '.'];
        }

        $upd = $pdo->prepare('UPDATE customers SET kyc_status = :kyc_status WHERE customer_id = :customer_id');
        $upd->execute([
            ':kyc_status'  => $newStatus,
            ':customer_id' => $customerId,
        ]);

        $notifMsg = 'Your customer KYC verification status is now: ' . ucfirst($newStatus) . '.';
        if ($newStatus === 'rejected' && $reason !== '') {
            $notifMsg = 'Your KYC document was rejected due to a discrepancy: ' . $reason;
        }

        create_notification(
            $pdo,
            (int) $customer['user_id'],
            'KYC Status Updated',
            $notifMsg,
            'account',
            'customer',
            $customerId
        );

        log_audit_event(
            $pdo,
            $actorUserId,
            'UPDATE_CUSTOMER_KYC',
            'customer',
            $customerId,
            sprintf('Changed KYC status for %s from %s to %s', $customer['full_name'], $customer['kyc_status'], $newStatus)
        );

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere KYC update failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to update KYC status right now.'];
    }
}

/**
 * Returns the filesystem path of a customer's uploaded KYC document, or null if none exists.
 */
function get_customer_kyc_document_path(int $customerId): ?string
{
    $kycDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'kyc_docs';
    if (!is_dir($kycDir)) {
        return null;
    }
    foreach (['pdf', 'jpg', 'png'] as $ext) {
        $candidate = $kycDir . DIRECTORY_SEPARATOR . "kyc_{$customerId}.{$ext}";
        if (is_file($candidate)) {
            return $candidate;
        }
    }
    return null;
}

/**
 * Validates and saves a customer's simulated KYC ID-proof document (PDF, JPG, PNG up to 5 MB).
 *
 * @param array<string, mixed>|null $uploadedFile
 * @return array{ok: bool, error: ?string}
 */
function upload_customer_kyc_document(int $userId, int $customerId, ?array $uploadedFile): array
{
    if (!is_array($uploadedFile) || !isset($uploadedFile['error']) || (int) $uploadedFile['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please select a PDF, JPG, or PNG file to upload.'];
    }

    if ((int) $uploadedFile['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'KYC document upload failed. Please try again.'];
    }

    $size = (int) ($uploadedFile['size'] ?? 0);
    $tmpName = (string) ($uploadedFile['tmp_name'] ?? '');
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'KYC document must be smaller than 5 MB.'];
    }
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return ['ok' => false, 'error' => 'Invalid uploaded file.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmpName);
    $allowed = [
        'application/pdf' => 'pdf',
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => 'Only PDF, JPG, or PNG files are allowed.'];
    }

    $kycDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'kyc_docs';
    if (!is_dir($kycDir)) {
        mkdir($kycDir, 0755, true);
    }

    // Remove any previous KYC document for this customer
    foreach (['pdf', 'jpg', 'png'] as $ext) {
        $old = $kycDir . DIRECTORY_SEPARATOR . "kyc_{$customerId}.{$ext}";
        if (is_file($old)) {
            @unlink($old);
        }
    }

    $destPath = $kycDir . DIRECTORY_SEPARATOR . "kyc_{$customerId}." . $allowed[$mime];
    if (!move_uploaded_file($tmpName, $destPath)) {
        return ['ok' => false, 'error' => 'Could not save KYC document.'];
    }

    $pdo = get_db();
    $upd = $pdo->prepare('UPDATE customers SET kyc_status = "pending" WHERE customer_id = :cid AND user_id = :uid');
    $upd->execute([':cid' => $customerId, ':uid' => $userId]);

    log_audit_event($pdo, $userId, 'UPLOAD_KYC_DOCUMENT', 'customer', $customerId, 'Uploaded simulated KYC ID proof (pending review)');

    return ['ok' => true, 'error' => null];
}

/**
 * Sends an in-app notification reminding a customer to upload their KYC document.
 *
 * @return array{ok: bool, error: ?string}
 */
function notify_customer_to_upload_kyc(int $actorUserId, int $customerId): array
{
    $customer = get_customer_profile_by_id($customerId);
    if (!$customer) {
        return ['ok' => false, 'error' => 'Customer record not found.'];
    }

    $pdo = get_db();
    create_notification(
        $pdo,
        (int) $customer['user_id'],
        'KYC Document Required',
        'Please upload your KYC document from My Profile so we can review and process your account request.',
        'account',
        'customer',
        $customerId
    );

    log_audit_event($pdo, $actorUserId, 'NOTIFY_KYC_UPLOAD', 'customer', $customerId, 'Sent KYC document upload reminder');
    return ['ok' => true, 'error' => null];
}
