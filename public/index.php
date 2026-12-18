<?php
/**
 * BankSphere — Public Landing Page
 */

declare(strict_types=1);

$pageTitle = 'Welcome';
$layoutMode = 'public';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container">
    <section class="hero-panel">
        <div>
            <h1><?= e(APP_NAME) ?> &mdash; <?= e(APP_TAGLINE) ?></h1>
            <p>
                A hybrid digital banking management simulation designed to demonstrate Core PHP,
                MySQL 8.0 relational modeling, joint-account permissions, and atomic transactions.
            </p>
            <div class="hero-actions">
                <?php if ($user !== null): ?>
                    <?php
                    $dashPath = match ($user['role']) {
                        'admin'    => 'admin/dashboard.php',
                        'employee' => 'employee/dashboard.php',
                        default    => 'customer/dashboard.php',
                    };
                    ?>
                    <a href="<?= e(url($dashPath)) ?>" class="btn btn-accent">Go to My Dashboard</a>
                    <a href="<?= e(url('change_password.php')) ?>" class="btn btn-secondary">Change Password</a>
                <?php else: ?>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-accent">Sign In</a>
                    <a href="<?= e(url('register.php')) ?>" class="btn btn-secondary">Create Customer Account</a>
                <?php endif; ?>
                <a href="<?= e(url('system_check.php')) ?>" class="btn btn-secondary">System Check</a>
            </div>
        </div>

        <div class="hero-notice-box">
            <strong>Educational Simulation Notice</strong>
            BankSphere does not connect to real bank accounts, UPI, or payment gateways.
            All balances, loans, and transfers displayed across the platform are simulated demo data.
        </div>
    </section>

    <section class="grid-3">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Customer Portal</h2>
                <span class="badge badge-info">Role 1</span>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    Manage individual and joint accounts, perform simulated deposits, withdrawals,
                    and atomic transfers, track statements, and submit support requests.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Employee Operations</h2>
                <span class="badge badge-warning">Role 2</span>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    Review individual and joint account-opening applications, evaluate simulated
                    loan requests, manage account statuses, and resolve customer tickets.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Administrator Oversight</h2>
                <span class="badge badge-success">Role 3</span>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    Manage staff accounts, configure transaction limits, inspect append-only audit logs,
                    and review rule-based suspicious-activity alerts.
                </p>
            </div>
        </div>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
