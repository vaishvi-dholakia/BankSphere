<?php
/**
 * BankSphere — Customer Account-Opening Application Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/account_service.php';
require_once __DIR__ . '/../../modules/customer_service.php';

$user = require_role('customer');
$pdo = get_db();

$profile = get_customer_profile_by_user_id((int) $user['user_id']);
if (!$profile) {
    set_flash('error', 'Customer profile not found.');
    redirect('customer/dashboard.php');
}
$customerId = (int) $profile['customer_id'];

$formData = [
    'account_type'       => 'savings',
    'ownership_type'     => 'individual',
    'joint_holder_email' => '',
    'purpose'            => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'account_type'       => trim((string) ($_POST['account_type'] ?? 'savings')),
        'ownership_type'     => trim((string) ($_POST['ownership_type'] ?? 'individual')),
        'joint_holder_email' => trim((string) ($_POST['joint_holder_email'] ?? '')),
        'purpose'            => trim((string) ($_POST['purpose'] ?? '')),
    ];

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please submit the form again.';
    } else {
        $result = submit_account_request((int) $user['user_id'], $customerId, $formData);
        if ($result['ok']) {
            set_flash(
                'success',
                'Account request #' . $result['request_id'] . ' submitted! A bank employee will review it shortly.'
            );
            redirect('customer/accounts.php');
        }
        $errors = $result['errors'];
    }
}

$pageTitle = 'Open New Account';
$layoutMode = 'app';
$activePage = 'open_account';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Apply for a Simulated Bank Account</h2>
            <span class="badge badge-info">Requires Staff Approval</span>
        </div>
        <div class="card-body">
            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-error" role="alert">
                    <span><?= e($errors['general']) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('customer/open_account.php')) ?>" data-validate-form novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="reqAccountType">Account Type</label>
                    <select id="reqAccountType"
                            name="account_type"
                            class="form-control <?= isset($errors['account_type']) ? 'is-invalid' : '' ?>"
                            required>
                        <option value="savings" <?= $formData['account_type'] === 'savings' ? 'selected' : '' ?>>
                            Savings Account (Personal / Household)
                        </option>
                        <option value="current" <?= $formData['account_type'] === 'current' ? 'selected' : '' ?>>
                            Current Account (Business / Freelance)
                        </option>
                    </select>
                    <?php if (isset($errors['account_type'])): ?>
                        <span class="form-error"><?= e($errors['account_type']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="reqOwnershipType">Ownership Mode</label>
                    <select id="reqOwnershipType"
                            name="ownership_type"
                            class="form-control <?= isset($errors['ownership_type']) ? 'is-invalid' : '' ?>"
                            required>
                        <option value="individual" <?= $formData['ownership_type'] === 'individual' ? 'selected' : '' ?>>
                            Individual (Single Holder)
                        </option>
                        <option value="joint" <?= $formData['ownership_type'] === 'joint' ? 'selected' : '' ?>>
                            Joint Account (2 Co-Holders)
                        </option>
                    </select>
                    <?php if (isset($errors['ownership_type'])): ?>
                        <span class="form-error"><?= e($errors['ownership_type']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group" id="jointHolderGroup" <?= $formData['ownership_type'] === 'joint' ? '' : 'hidden' ?>>
                    <label class="form-label" for="reqJointEmail">Joint Co-Holder Email Address</label>
                    <input type="email"
                           id="reqJointEmail"
                           name="joint_holder_email"
                           class="form-control <?= isset($errors['joint_holder_email']) ? 'is-invalid' : '' ?>"
                           value="<?= e($formData['joint_holder_email']) ?>"
                           placeholder="e.g. priya@example.com"
                           <?= $formData['ownership_type'] === 'joint' ? 'required' : '' ?>>
                    <?php if (isset($errors['joint_holder_email'])): ?>
                        <span class="form-error"><?= e($errors['joint_holder_email']) ?></span>
                    <?php else: ?>
                        <small class="form-hint">Must be an existing active BankSphere customer email.</small>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="reqPurpose">Purpose of Account</label>
                    <textarea id="reqPurpose"
                              name="purpose"
                              rows="3"
                              maxlength="255"
                              class="form-control <?= isset($errors['purpose']) ? 'is-invalid' : '' ?>"
                              placeholder="Briefly describe why you are opening this simulated account..."
                              required><?= e($formData['purpose']) ?></textarea>
                    <?php if (isset($errors['purpose'])): ?>
                        <span class="form-error"><?= e($errors['purpose']) ?></span>
                    <?php endif; ?>
                </div>

                <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                    <button type="submit" class="btn btn-primary">Submit Account Request</button>
                    <a href="<?= e(url('customer/accounts.php')) ?>" class="btn btn-secondary">View My Accounts</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">How Account Opening Works</h2>
        </div>
        <div class="card-body">
            <p class="text-muted">
                Every new account starts as an application reviewed by a BankSphere Employee to ensure
                KYC details and ownership rules are verified before generating an account number.
            </p>
            <div class="table-wrapper">
                <table class="data-table">
                    <tbody>
                        <tr>
                            <th>Primary Applicant</th>
                            <td><?= e($profile['full_name']) ?> (<?= e($profile['email']) ?>)</td>
                        </tr>
                        <tr>
                            <th>KYC Status</th>
                            <td><span class="badge badge-info"><?= e(ucfirst($profile['kyc_status'])) ?></span></td>
                        </tr>
                        <tr>
                            <th>Joint Rule</th>
                            <td>Either active holder can deposit, withdraw, or transfer independently once approved.</td>
                        </tr>
                        <tr>
                            <th>Initial Balance</th>
                            <td class="numeric"><?= e(format_currency(0)) ?> (fund via Banking once approved)</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const ownershipSelect = document.getElementById('reqOwnershipType');
    const jointGroup = document.getElementById('jointHolderGroup');
    const jointEmail = document.getElementById('reqJointEmail');
    if (!ownershipSelect || !jointGroup || !jointEmail) return;

    function toggleJointField() {
        const isJoint = ownershipSelect.value === 'joint';
        jointGroup.hidden = !isJoint;
        jointEmail.required = isJoint;
    }

    ownershipSelect.addEventListener('change', toggleJointField);
    toggleJointField();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
