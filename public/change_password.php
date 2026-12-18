<?php
/**
 * BankSphere — Authenticated Password Change Page (All Roles)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

$user = require_login();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please submit the form again.';
    } else {
        $result = change_user_password(
            (int) $user['user_id'],
            (string) ($_POST['current_password'] ?? ''),
            (string) ($_POST['new_password'] ?? ''),
            (string) ($_POST['confirm_password'] ?? '')
        );

        if ($result['ok']) {
            set_flash('success', 'Your password has been updated successfully.');
            redirect('change_password.php');
        }

        $errors = $result['errors'];
    }
}

$pageTitle = 'Change Password';
$layoutMode = 'app';
$activePage = 'change_password';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Update Account Password</h2>
            <span class="badge badge-info"><?= e(ucfirst($user['role'])) ?></span>
        </div>
        <div class="card-body">
            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-error" role="alert">
                    <span><?= e($errors['general']) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('change_password.php')) ?>" data-validate-form novalidate>
                <?= csrf_field() ?>

                <div class="form-group">
                    <label class="form-label" for="currentPassword">Current Password</label>
                    <input type="password"
                           id="currentPassword"
                           name="current_password"
                           class="form-control <?= isset($errors['current_password']) ? 'is-invalid' : '' ?>"
                           autocomplete="current-password"
                           required>
                    <?php if (isset($errors['current_password'])): ?>
                        <span class="form-error"><?= e($errors['current_password']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="newPassword">New Password</label>
                    <input type="password"
                           id="newPassword"
                           name="new_password"
                           class="form-control <?= isset($errors['new_password']) ? 'is-invalid' : '' ?>"
                           minlength="8"
                           autocomplete="new-password"
                           data-password-source
                           required>
                    <?php if (isset($errors['new_password'])): ?>
                        <span class="form-error"><?= e($errors['new_password']) ?></span>
                    <?php else: ?>
                        <small class="form-hint">Must be at least 8 characters with uppercase, lowercase, and a number.</small>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label class="form-label" for="confirmPassword">Confirm New Password</label>
                    <input type="password"
                           id="confirmPassword"
                           name="confirm_password"
                           class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                           minlength="8"
                           autocomplete="new-password"
                           data-password-confirm
                           required>
                    <?php if (isset($errors['confirm_password'])): ?>
                        <span class="form-error"><?= e($errors['confirm_password']) ?></span>
                    <?php endif; ?>
                </div>

                <div style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
                    <button type="submit" class="btn btn-primary">Update Password</button>
                    <a href="<?= e(url(dashboard_path_for_role($user['role']))) ?>" class="btn btn-secondary">Back to Dashboard</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Account Security Summary</h2>
        </div>
        <div class="card-body">
            <p class="text-muted">
                Passwords in BankSphere are hashed using PHP's <code>password_hash(..., PASSWORD_DEFAULT)</code>
                and verified in constant time. Changing your password regenerates your active session ID and records an entry in the audit log.
            </p>
            <div class="table-wrapper">
                <table class="data-table">
                    <tbody>
                        <tr>
                            <th>Signed-In User</th>
                            <td><?= e($user['full_name']) ?></td>
                        </tr>
                        <tr>
                            <th>Email</th>
                            <td><?= e($user['email']) ?></td>
                        </tr>
                        <tr>
                            <th>Role</th>
                            <td><span class="badge badge-info"><?= e(ucfirst($user['role'])) ?></span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
