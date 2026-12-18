<?php
/**
 * BankSphere — Role-Aware Sidebar Navigation
 *
 * Expected variables (optional):
 *  - $activePage (string)  Key of the current page for active highlighting
 *  - $shellRole  (string)  Explicit role override (used by UI preview in Phase 3)
 *  - $navBadges  (array)   Optional numeric counts ['notifications' => 2, 'requests' => 1]
 */

declare(strict_types=1);

$user = current_user();
$role = $shellRole ?? ($user['role'] ?? 'customer');
$activePage = $activePage ?? 'dashboard';
$navBadges = $navBadges ?? [];

$menusByRole = [
    'customer' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'customer/dashboard.php'],
        ],
        'Money & Accounts' => [
            ['key' => 'accounts', 'label' => 'My Accounts', 'href' => 'customer/accounts.php'],
            ['key' => 'open_account', 'label' => 'Open Account', 'href' => 'customer/open_account.php'],
            ['key' => 'banking', 'label' => 'Deposit / Transfer', 'href' => 'customer/banking.php'],
            ['key' => 'transactions', 'label' => 'Transactions', 'href' => 'customer/transactions.php'],
            ['key' => 'beneficiaries', 'label' => 'Beneficiaries', 'href' => 'customer/beneficiaries.php'],
        ],
        'Services' => [
            ['key' => 'loans', 'label' => 'Loans', 'href' => 'customer/loans.php'],
        ],
        'Account' => [
            ['key' => 'notifications', 'label' => 'Notifications', 'href' => 'customer/notifications.php', 'badge' => 'notifications'],
            ['key' => 'profile', 'label' => 'My Profile', 'href' => 'customer/profile.php'],
        ],
    ],
    'employee' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'employee/dashboard.php'],
        ],
        'Operations' => [
            ['key' => 'account_requests', 'label' => 'Account Requests', 'href' => 'employee/account_requests.php', 'badge' => 'requests'],
            ['key' => 'accounts', 'label' => 'Manage Accounts', 'href' => 'employee/accounts.php'],
            ['key' => 'customers', 'label' => 'Customers', 'href' => 'employee/customers.php'],
        ],
        'Reviews & Support' => [
            ['key' => 'loans', 'label' => 'Loan Applications', 'href' => 'employee/loans.php', 'badge' => 'loans'],
            ['key' => 'support', 'label' => 'Support Requests', 'href' => 'employee/support.php', 'badge' => 'support'],
        ],
    ],
    'admin' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => 'admin/dashboard.php'],
            ['key' => 'reports', 'label' => 'Reports & Analytics', 'href' => 'admin/reports.php'],
        ],
        'People & Accounts' => [
            ['key' => 'customers', 'label' => 'Customers', 'href' => 'admin/customers.php'],
            ['key' => 'employees', 'label' => 'Employees', 'href' => 'admin/employees.php'],
            ['key' => 'accounts', 'label' => 'Accounts', 'href' => 'admin/accounts.php'],
        ],
        'Oversight' => [
            ['key' => 'transactions', 'label' => 'Transactions', 'href' => 'admin/transactions.php'],
            ['key' => 'loans', 'label' => 'Loans', 'href' => 'admin/loans.php'],
            ['key' => 'monitoring', 'label' => 'Activity Monitoring', 'href' => 'admin/monitoring.php', 'badge' => 'flags'],
            ['key' => 'audit_logs', 'label' => 'Audit Logs', 'href' => 'admin/audit_logs.php'],
        ],
        'System' => [
            ['key' => 'settings', 'label' => 'Settings', 'href' => 'admin/settings.php'],
        ],
    ],
];

$sections = $menusByRole[$role] ?? $menusByRole['customer'];
$roleLabel = ucfirst($role) . ' Portal';

$navIcons = [
    'dashboard'        => '<path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>',
    'accounts'         => '<path d="M2 6a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6zm2 2v2h16V8H4zm0 4v6h16v-6H4z"/>',
    'open_account'     => '<path d="M12 5v14m-7-7h14"/>',
    'banking'          => '<path d="M7 10l5-5 5 5M17 14l-5 5-5-5"/>',
    'transactions'     => '<path d="M4 6h16M4 12h16M4 18h10"/>',
    'beneficiaries'    => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m14-10a4 4 0 1 1-8 0 4 4 0 0 1 8 0zm6 10v-2a4 4 0 0 0-3-3.87"/>',
    'loans'            => '<path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/>',
    'support'          => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    'notifications'    => '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9zm-4.27 13a2 2 0 0 1-3.46 0"/>',
    'profile'          => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m8-10a4 4 0 1 0 0-8 4 4 0 0 0 0 8z"/>',
    'account_requests' => '<path d="M9 11l3 3L22 4M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>',
    'customers'        => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2m12-10a4 4 0 1 1-8 0 4 4 0 0 1 8 0z"/>',
    'employees'        => '<path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2m14-10a4 4 0 1 1-8 0 4 4 0 0 1 8 0z"/>',
    'reports'          => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
    'monitoring'       => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
    'audit_logs'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>',
    'settings'         => '<path d="M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/>',
];
$defaultNavIcon = '<circle cx="12" cy="12" r="4"/>';
?>
<aside class="sidebar" id="appSidebar" aria-label="Primary Navigation">
    <div class="sidebar-brand">
        <a href="<?= e(url('index.php')) ?>" class="brand-link">
            <span class="brand-mark" aria-hidden="true">BS</span>
            <span class="brand-text">
                <strong><?= e(APP_NAME) ?></strong>
                <small><?= e($roleLabel) ?></small>
            </span>
        </a>
        <button type="button" class="sidebar-close" id="sidebarCloseBtn" aria-label="Close navigation">&times;</button>
    </div>

    <div class="sim-notice-pill" title="All balances and transactions are educational demo data">
        Educational Simulation
    </div>

    <nav class="sidebar-nav">
        <?php foreach ($sections as $sectionTitle => $items): ?>
            <div class="nav-section">
                <div class="nav-section-title"><?= e($sectionTitle) ?></div>
                <ul class="nav-list">
                    <?php foreach ($items as $item): ?>
                        <?php
                        $badgeKey = $item['badge'] ?? null;
                        $badgeCount = $badgeKey !== null ? (int) ($navBadges[$badgeKey] ?? 0) : 0;
                        $iconSvg = $navIcons[$item['key']] ?? $defaultNavIcon;
                        ?>
                        <li>
                            <a href="<?= e(url($item['href'])) ?>"
                               class="nav-link <?= e(nav_active($item['key'], $activePage)) ?>">
                                <span class="nav-link-inner">
                                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $iconSvg ?></svg>
                                    <span><?= e($item['label']) ?></span>
                                </span>
                                <?php if ($badgeCount > 0): ?>
                                    <span class="nav-badge"><?= e((string) $badgeCount) ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <?php if ($user !== null): ?>
            <a href="<?= e(url('change_password.php')) ?>"
               class="nav-link <?= e(nav_active('change_password', $activePage)) ?>">
                <span>Change Password</span>
            </a>
            <a href="<?= e(url('logout.php')) ?>"
               class="nav-link nav-link-logout"
               data-confirm="Are you sure you want to log out of BankSphere?">
                <span>Logout</span>
            </a>
        <?php else: ?>
            <a href="<?= e(url('index.php')) ?>" class="nav-link">
                <span>Back to Home</span>
            </a>
        <?php endif; ?>
    </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
