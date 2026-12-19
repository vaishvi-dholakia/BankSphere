<?php
/**
 * BankSphere — Shared Page Header
 *
 * Expected optional variables:
 *  - $pageTitle  (string)  Browser & topbar title
 *  - $layoutMode (string)  'app' (sidebar + topbar) or 'public' (top navbar only)
 *  - $activePage (string)  Passed through to sidebar.php
 *  - $shellRole  (string)  Optional role override for Phase 3 UI preview
 *  - $shellName  (string)  Optional user display name for Phase 3 UI preview
 */

declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
start_secure_session();

$pageTitle = $pageTitle ?? APP_NAME;
$layoutMode = $layoutMode ?? 'app';
$user = current_user();
$displayName = $shellName ?? ($user['full_name'] ?? 'Guest Preview');
$displayRole = ucfirst($shellRole ?? ($user['role'] ?? 'guest'));
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css?v=' . @filemtime(PUBLIC_PATH . '/assets/css/style.css'))) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/responsive.css?v=' . @filemtime(PUBLIC_PATH . '/assets/css/responsive.css'))) ?>">
</head>
<body class="<?= $layoutMode === 'app' ? 'body-app' : 'body-public' ?>">

<?php if ($layoutMode === 'app'): ?>
    <div class="app-shell">
        <?php require __DIR__ . '/sidebar.php'; ?>

        <div class="app-main">
            <header class="topbar">
                <div class="topbar-left">
                    <button type="button" class="menu-toggle" id="sidebarToggleBtn" aria-label="Open navigation">
                        <span></span><span></span><span></span>
                    </button>
                    <div>
                        <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
                    </div>
                </div>

                <div class="topbar-right">
                    <div class="user-chip">
                        <span class="user-avatar" aria-hidden="true"><?= e(strtoupper(substr($displayName, 0, 1))) ?></span>
                        <div class="user-meta">
                            <span class="user-name"><?= e($displayName) ?></span>
                            <span class="user-role"><?= e($displayRole) ?></span>
                        </div>
                    </div>
                </div>
            </header>

            <main class="page-content">
<?php else: ?>
    <header class="public-header">
        <div class="container public-nav">
            <a href="<?= e(url('index.php')) ?>" class="public-brand">
                <svg width="34" height="34" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9.5" stroke="#0F2942" stroke-width="1.6"/>
                    <ellipse cx="12" cy="12" rx="4.2" ry="9.5" stroke="#0F2942" stroke-width="1.4"/>
                    <path d="M2.5 12h19" stroke="#0F2942" stroke-width="1.4"/>
                    <path d="M16.5 11.5L21 13.2v3.3c0 2.5-1.9 4.5-4.5 5.2-2.6-.7-4.5-2.7-4.5-5.2v-3.3l4.5-1.7z" fill="#1E5B94" stroke="#FFFFFF" stroke-width="1.1"/>
                </svg>
                <span>
                    <strong><?= e(APP_NAME) ?></strong>
                    <small><?= e(APP_TAGLINE) ?></small>
                </span>
            </a>

            <nav class="public-links" aria-label="Public Navigation">
                <a href="<?= e(url('index.php')) ?>">Home</a>
                <?php if ($user !== null): ?>
                    <?php
                    $dashPath = match ($user['role']) {
                        'admin'    => 'admin/dashboard.php',
                        'employee' => 'employee/dashboard.php',
                        default    => 'customer/dashboard.php',
                    };
                    ?>
                    <a href="<?= e(url($dashPath)) ?>">My Dashboard</a>
                    <a href="<?= e(url('logout.php')) ?>"
                       class="btn btn-secondary btn-sm"
                       data-confirm="Are you sure you want to log out of BankSphere?">Logout</a>
                <?php else: ?>
                    <a href="<?= e(url('login.php')) ?>">Login</a>
                    <a href="<?= e(url('register.php')) ?>" class="btn btn-primary btn-sm">Register</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="public-main">
<?php endif; ?>

<?php if (!empty($flashes)): ?>
    <div class="flash-stack <?= $layoutMode === 'public' ? 'container' : '' ?>">
        <?php foreach ($flashes as $flash): ?>
            <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                <span><?= e($flash['message']) ?></span>
                <button type="button" class="alert-close" aria-label="Dismiss message">&times;</button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
