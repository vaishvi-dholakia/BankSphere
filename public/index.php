<?php
/**
 * BankSphere — Public Landing Page (Full-Bleed Navy Hero + Overlapping Feature Strip)
 */

declare(strict_types=1);

$pageTitle = 'Welcome';
$layoutMode = 'public';

require_once __DIR__ . '/../includes/header.php';
?>

<section class="hero-fullbleed">
    <div class="container">
        <div class="hero-fullbleed-inner">
            <h1><?= e(APP_NAME) ?> &mdash; <?= e(APP_TAGLINE) ?></h1>
            <p>
                A modern hybrid digital banking platform for individual and joint accounts,
                instant atomic transfers, loan applications, and real-time staff oversight.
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
                    <a href="<?= e(url('register.php')) ?>" class="btn btn-accent">Open an Account</a>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-secondary">Sign In</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<div class="container hero-overlap-grid">
    <section class="grid-3">
        <div class="card">
            <div class="card-body">
                <div class="feature-icon-box" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="2" y="5" width="20" height="14" rx="2"/>
                        <line x1="2" y1="10" x2="22" y2="10"/>
                    </svg>
                </div>
                <h2 class="card-title" style="margin-bottom: 0.45rem;">Customer Portal</h2>
                <p class="text-muted" style="margin-bottom: 0;">
                    Open individual or joint accounts, perform instant deposits, withdrawals,
                    and atomic transfers, and export statements anytime.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="feature-icon-box" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 11l3 3L22 4"/>
                        <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
                    </svg>
                </div>
                <h2 class="card-title" style="margin-bottom: 0.45rem;">Employee Operations</h2>
                <p class="text-muted" style="margin-bottom: 0;">
                    Review account-opening applications, verify customer KYC documents,
                    evaluate loan requests, and manage account statuses.
                </p>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="feature-icon-box" aria-hidden="true">
                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                </div>
                <h2 class="card-title" style="margin-bottom: 0.45rem;">Administrator Oversight</h2>
                <p class="text-muted" style="margin-bottom: 0;">
                    Manage staff accounts, configure transaction limits, inspect append-only
                    audit logs, and review suspicious-activity alerts.
                </p>
            </div>
        </div>
    </section>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
