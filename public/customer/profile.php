<?php
/**
 * BankSphere — Customer Profile & Photo Upload Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/customer_service.php';

$user = require_role('customer');
$pdo = get_db();

$profile = get_customer_profile_by_user_id((int) $user['user_id']);
if (!$profile) {
    set_flash('error', 'Customer profile record was not found.');
    redirect('customer/dashboard.php');
}

$customerId = (int) $profile['customer_id'];
$formData = [
    'full_name' => (string) $profile['full_name'],
    'phone'     => (string) $profile['phone'],
    'address'   => (string) $profile['address'],
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please submit the form again.';
    } elseif (isset($_POST['upload_kyc_doc'])) {
        $kycRes = upload_customer_kyc_document((int) $user['user_id'], $customerId, $_FILES['kyc_document'] ?? null);
        if ($kycRes['ok']) {
            set_flash('success', 'KYC document uploaded and is pending bank employee review.');
            redirect('customer/profile.php');
        }
        $errors['kyc_document'] = $kycRes['error'] ?? 'Could not upload KYC document.';
    } else {
        $formData = [
            'full_name' => trim((string) ($_POST['full_name'] ?? '')),
            'phone'     => trim((string) ($_POST['phone'] ?? '')),
            'address'   => trim((string) ($_POST['address'] ?? '')),
        ];
        $result = update_customer_profile(
            (int) $user['user_id'],
            $customerId,
            $formData,
            $_FILES['profile_image'] ?? null
        );

        if ($result['ok']) {
            set_flash('success', 'Your profile details have been updated.');
            redirect('customer/profile.php');
        }

        $errors = $result['errors'];
    }
}

$kycDocPath = get_customer_kyc_document_path($customerId);

$kycBadgeClass = match ($profile['kyc_status']) {
    'verified' => 'badge-success',
    'rejected' => 'badge-error',
    default    => 'badge-warning',
};

$pageTitle = 'My Profile';
$layoutMode = 'app';
$activePage = 'profile';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Edit Personal Details</h2>
            <span class="badge <?= e($kycBadgeClass) ?>">KYC: <?= e(ucfirst($profile['kyc_status'])) ?></span>
        </div>
        <div class="card-body">
            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-error" role="alert">
                    <span><?= e($errors['general']) ?></span>
                </div>
            <?php endif; ?>

            <div class="profile-header-box">
                <?php if (!empty($profile['profile_image'])): ?>
                    <img src="<?= e(url('avatar.php?customer_id=' . $customerId)) ?>"
                         alt="<?= e($profile['full_name']) ?> profile photo"
                         class="profile-avatar-lg">
                <?php else: ?>
                    <span class="profile-avatar-lg" aria-hidden="true">
                        <?= e(strtoupper(substr($profile['full_name'], 0, 1))) ?>
                    </span>
                <?php endif; ?>
                <div>
                    <h3 style="margin-bottom: 0.15rem;"><?= e($profile['full_name']) ?></h3>
                    <span class="text-muted"><?= e($profile['email']) ?></span>
                </div>
            </div>

            <form method="POST" action="<?= e(url('customer/profile.php')) ?>" enctype="multipart/form-data" data-validate-form novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="profFullName">Full Name</label>
                    <input type="text"
                           id="profFullName"
                           name="full_name"
                           class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                           value="<?= e($formData['full_name']) ?>"
                           maxlength="120"
                           required>
                    <?php if (isset($errors['full_name'])): ?>
                        <span class="form-error"><?= e($errors['full_name']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profPhone">Phone Number</label>
                    <input type="tel"
                           id="profPhone"
                           name="phone"
                           class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                           value="<?= e($formData['phone']) ?>"
                           maxlength="20"
                           required>
                    <?php if (isset($errors['phone'])): ?>
                        <span class="form-error"><?= e($errors['phone']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profAddress">Residential Address</label>
                    <input type="text"
                           id="profAddress"
                           name="address"
                           class="form-control <?= isset($errors['address']) ? 'is-invalid' : '' ?>"
                           value="<?= e($formData['address']) ?>"
                           maxlength="255"
                           required>
                    <?php if (isset($errors['address'])): ?>
                        <span class="form-error"><?= e($errors['address']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profImage">Profile Photo (Optional)</label>
                    <input type="file"
                           id="profImage"
                           name="profile_image"
                           class="form-control <?= isset($errors['profile_image']) ? 'is-invalid' : '' ?>"
                           accept="image/jpeg,image/png,image/webp">
                    <?php if (isset($errors['profile_image'])): ?>
                        <span class="form-error"><?= e($errors['profile_image']) ?></span>
                    <?php else: ?>
                        <small class="form-hint">JPG, PNG, or WebP up to 2 MB. Stored outside public web execution.</small>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary">Save Profile Changes</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Verified Identity &amp; Account Summary</h2>
        </div>
        <div class="card-body">
            <div class="table-wrapper">
                <table class="data-table">
                    <tbody>
                        <tr>
                            <th>Customer ID</th>
                            <td class="numeric">#<?= e((string) $customerId) ?></td>
                        </tr>
                        <tr>
                            <th>Registered Email</th>
                            <td><?= e($profile['email']) ?></td>
                        </tr>
                        <tr>
                            <th>Date of Birth</th>
                            <td class="numeric"><?= e($profile['dob']) ?></td>
                        </tr>
                        <tr>
                            <th>KYC Status</th>
                            <td><span class="badge <?= e($kycBadgeClass) ?>"><?= e(ucfirst($profile['kyc_status'])) ?></span></td>
                        </tr>
                        <tr>
                            <th>Profile Created</th>
                            <td><?= e(format_datetime($profile['created_at'])) ?></td>
                        </tr>
                        <tr>
                            <th>Last Updated</th>
                            <td><?= e(format_datetime($profile['updated_at'])) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div style="margin-top: 1.25rem; display: flex; flex-wrap: wrap; gap: 0.75rem;">
                <a href="<?= e(url('customer/accounts.php')) ?>" class="btn btn-secondary">View My Accounts</a>
                <a href="<?= e(url('change_password.php')) ?>" class="btn btn-secondary">Change Password</a>
            </div>

            <hr style="border: none; border-top: 1px solid var(--border-color); margin: 1.5rem 0;">

            <h3 style="font-size: 0.95rem; margin-bottom: 0.5rem;">Simulated KYC Document Upload</h3>
            <p class="text-muted" style="font-size: 0.85rem;">
                Upload a simulated ID proof (PDF, JPG, or PNG, max 5 MB) for bank employee KYC verification.
                <?php if ($kycDocPath !== null): ?>
                    <br><a href="<?= e(url('kyc_doc.php?customer_id=' . $customerId)) ?>" target="_blank">View Uploaded KYC Document</a>
                <?php endif; ?>
            </p>
            <form method="POST" action="<?= e(url('customer/profile.php')) ?>" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="upload_kyc_doc" value="1">
                <div class="form-group">
                    <input type="file"
                           name="kyc_document"
                           class="form-control <?= isset($errors['kyc_document']) ? 'is-invalid' : '' ?>"
                           accept="application/pdf,image/jpeg,image/png"
                           required>
                    <?php if (isset($errors['kyc_document'])): ?>
                        <span class="form-error"><?= e($errors['kyc_document']) ?></span>
                    <?php endif; ?>
                </div>
                <button type="submit" class="btn btn-secondary btn-sm">Upload KYC Document</button>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
