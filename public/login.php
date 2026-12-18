<?php
/**
 * BankSphere — Unified Login Page (Customer, Employee, Administrator)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

require_guest();

$emailValue = '';
$loginError = null;
$nextParam = sanitize_next_path($_GET['next'] ?? ($_POST['next'] ?? null), '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailValue = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $loginError = 'Your security token expired. Please submit the form again.';
    } else {
        $result = authenticate_user($emailValue, $password);
        if ($result['ok'] && $result['user'] !== null) {
            $role = (string) $result['user']['role'];
            $defaultTarget = dashboard_path_for_role($role);
            $target = $nextParam !== '' ? sanitize_next_path($nextParam, $defaultTarget) : $defaultTarget;

            // Only honour ?next= if it does not point to a different role's folder
            if (
                (str_starts_with($target, 'admin/') && $role !== 'admin')
                || (str_starts_with($target, 'employee/') && $role !== 'employee')
                || (str_starts_with($target, 'customer/') && $role !== 'customer')
            ) {
                $target = $defaultTarget;
            }

            set_flash('success', 'Welcome back, ' . $result['user']['full_name'] . '.');
            redirect($target);
        }

        $loginError = $result['error'] ?? 'Unable to sign in.';
    }
}

$pageTitle = 'Sign In';
$layoutMode = 'public';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container">
    <div class="card" style="max-width: 460px; margin: 2.5rem auto; box-shadow: var(--shadow-md);">
        <section class="auth-panel">
            <div class="auth-panel-header" style="text-align: center;">
                <h2>Sign In to Your Account</h2>
                <p class="text-muted">Enter your registered email address and password.</p>
            </div>

            <?php if ($loginError !== null): ?>
                <div class="alert alert-error" role="alert">
                    <span><?= e($loginError) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('login.php')) ?>" autocomplete="off" data-validate-form novalidate>
                <?= csrf_field() ?>
                <?php if ($nextParam !== ''): ?>
                    <input type="hidden" name="next" value="<?= e($nextParam) ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label class="form-label" for="loginEmail">Email Address</label>
                    <input type="email"
                           id="loginEmail"
                           name="email"
                           class="form-control <?= $loginError !== null ? 'is-invalid' : '' ?>"
                           value="<?= e($emailValue) ?>"
                           placeholder="xyz@gmail.com"
                           autocomplete="off"
                           required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="loginPassword">Password</label>
                    <input type="password"
                           id="loginPassword"
                           name="password"
                           class="form-control <?= $loginError !== null ? 'is-invalid' : '' ?>"
                           placeholder="Enter your password"
                           autocomplete="new-password"
                           required>
                </div>

                <button type="submit" class="btn btn-primary btn-block">Sign In</button>
            </form>

            <div class="auth-panel-footer" style="text-align: center;">
                New to BankSphere? <a href="<?= e(url('register.php')) ?>">Create a Customer Account</a>
            </div>
        </section>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
