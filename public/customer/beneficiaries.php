<?php
/**
 * BankSphere — Customer Saved Beneficiaries Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/beneficiary_service.php';
require_once __DIR__ . '/../../modules/customer_service.php';

$user = require_role('customer');
$pdo = get_db();

$profile = get_customer_profile_by_user_id((int) $user['user_id']);
if (!$profile) {
    set_flash('error', 'Customer profile not found.');
    redirect('customer/dashboard.php');
}
$customerId = (int) $profile['customer_id'];

$formData = ['account_number' => '', 'nickname' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please submit again.';
    } elseif (isset($_POST['delete_beneficiary_id'])) {
        $bid = (int) $_POST['delete_beneficiary_id'];
        if (delete_beneficiary((int) $user['user_id'], $customerId, $bid)) {
            set_flash('info', 'Beneficiary removed.');
        } else {
            set_flash('error', 'Beneficiary not found.');
        }
        redirect('customer/beneficiaries.php');
    } else {
        $formData = [
            'account_number' => trim((string) ($_POST['account_number'] ?? '')),
            'nickname'       => trim((string) ($_POST['nickname'] ?? '')),
        ];
        $res = add_beneficiary((int) $user['user_id'], $customerId, $formData['account_number'], $formData['nickname']);
        if ($res['ok']) {
            set_flash('success', 'Beneficiary "' . $formData['nickname'] . '" saved.');
            redirect('customer/beneficiaries.php');
        }
        $errors = $res['errors'];
    }
}

$beneficiaries = get_customer_beneficiaries($customerId);

$pageTitle = 'Beneficiaries';
$layoutMode = 'app';
$activePage = 'beneficiaries';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Add Saved Beneficiary</h2>
        </div>
        <div class="card-body">
            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-error" role="alert"><span><?= e($errors['general']) ?></span></div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('customer/beneficiaries.php')) ?>" data-validate-form novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="benAccountNo">BankSphere Account Number</label>
                    <input type="text"
                           id="benAccountNo"
                           name="account_number"
                           class="form-control numeric <?= isset($errors['account_number']) ? 'is-invalid' : '' ?>"
                           value="<?= e($formData['account_number']) ?>"
                           placeholder="e.g. BS10000002"
                           maxlength="20"
                           required>
                    <?php if (isset($errors['account_number'])): ?>
                        <span class="form-error"><?= e($errors['account_number']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="benNickname">Nickname</label>
                    <input type="text"
                           id="benNickname"
                           name="nickname"
                           class="form-control <?= isset($errors['nickname']) ? 'is-invalid' : '' ?>"
                           value="<?= e($formData['nickname']) ?>"
                           placeholder="e.g. Ananya Current Account"
                           maxlength="80"
                           required>
                    <?php if (isset($errors['nickname'])): ?>
                        <span class="form-error"><?= e($errors['nickname']) ?></span>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary">Save Beneficiary</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Saved Recipients (<?= e((string) count($beneficiaries)) ?>)</h2>
            <a href="<?= e(url('customer/banking.php?tab=transfer')) ?>" class="btn btn-secondary btn-sm">Go to Transfer</a>
        </div>
        <div class="card-body">
            <?php if (empty($beneficiaries)): ?>
                <div class="empty-state">
                    <p>No saved beneficiaries yet.</p>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Nickname</th>
                                <th>Account</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($beneficiaries as $b): ?>
                                <tr>
                                    <td><strong><?= e($b['nickname']) ?></strong></td>
                                    <td class="numeric">
                                        <?= e($b['account_number']) ?>
                                        <br><small class="text-muted"><?= e(ucfirst($b['account_type'])) ?></small>
                                    </td>
                                    <td>
                                        <span class="badge <?= $b['account_status'] === 'active' ? 'badge-success' : 'badge-warning' ?>">
                                            <?= e(ucfirst($b['account_status'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <form method="POST"
                                              action="<?= e(url('customer/beneficiaries.php')) ?>"
                                              data-confirm="Remove <?= e($b['nickname']) ?> from saved beneficiaries?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="delete_beneficiary_id" value="<?= e((string) $b['beneficiary_id']) ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm">Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
