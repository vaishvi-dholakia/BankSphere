<?php
/**
 * BankSphere — Phase 3 Shared UI Shell Preview
 *
 * Allows testing Customer, Employee, and Admin layouts, responsive sidebar,
 * typography, tables, badges, and confirmation modals before Phase 4 Auth is built.
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/helpers.php';

$allowedRoles = ['customer', 'employee', 'admin'];
$selectedRole = $_GET['role'] ?? 'customer';
if (!in_array($selectedRole, $allowedRoles, true)) {
    $selectedRole = 'customer';
}

$sampleNames = [
    'customer' => 'Rahul Sharma (Preview)',
    'employee' => 'Neha Kapoor (Preview)',
    'admin'    => 'Vikram Mehta (Preview)',
];

$pageTitle = 'UI Shell Preview — ' . ucfirst($selectedRole);
$layoutMode = 'app';
$activePage = 'dashboard';
$shellRole = $selectedRole;
$shellName = $sampleNames[$selectedRole];
$navBadges = [
    'notifications' => 2,
    'requests'      => 1,
    'flags'         => 1,
];

require_once __DIR__ . '/../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Switch Role Sidebar Preview</h2>
        <span class="badge badge-info">Phase 3 Layout Test</span>
    </div>
    <div class="card-body">
        <p class="text-muted">
            Note: Role links inside the sidebar will become active as each module is built in Phases 4&ndash;10.
            Use the buttons below to inspect how the shared layout adapts for each role and screen width.
        </p>
        <div style="display: flex; flex-wrap: wrap; gap: 0.6rem;">
            <a href="<?= e(url('ui_preview.php?role=customer')) ?>"
               class="btn <?= $selectedRole === 'customer' ? 'btn-accent' : 'btn-secondary' ?>">Customer View</a>
            <a href="<?= e(url('ui_preview.php?role=employee')) ?>"
               class="btn <?= $selectedRole === 'employee' ? 'btn-accent' : 'btn-secondary' ?>">Employee View</a>
            <a href="<?= e(url('ui_preview.php?role=admin')) ?>"
               class="btn <?= $selectedRole === 'admin' ? 'btn-accent' : 'btn-secondary' ?>">Admin View</a>
            <a href="<?= e(url('system_check.php')) ?>" class="btn btn-secondary">Back to System Check</a>
        </div>
    </div>
</div>

<div class="grid-3" style="margin-bottom: 1.25rem;">
    <div class="stat-tile">
        <div class="stat-label">Simulated Balance Sample</div>
        <div class="stat-value numeric"><?= e(format_currency(25000)) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">Joint Account Sample</div>
        <div class="stat-value numeric"><?= e(format_currency(20000)) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">Active Role Layout</div>
        <div class="stat-value"><?= e(ucfirst($selectedRole)) ?></div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Sample Data Table &amp; Badges</h2>
        </div>
        <div class="card-body">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th>Ownership</th>
                            <th>Balance</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="numeric">BS10000001</td>
                            <td>Individual</td>
                            <td class="numeric"><?= e(format_currency(25000)) ?></td>
                            <td><span class="badge badge-success">Active</span></td>
                        </tr>
                        <tr>
                            <td class="numeric">BS10000003</td>
                            <td>Joint (2 Holders)</td>
                            <td class="numeric"><?= e(format_currency(20000)) ?></td>
                            <td><span class="badge badge-info">Joint Active</span></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Confirmation Modal &amp; Form Components</h2>
        </div>
        <div class="card-body">
            <div class="form-group">
                <label class="form-label" for="sampleInput">Sample Input Field</label>
                <input type="text" id="sampleInput" class="form-control" value="BS10000003" readonly>
                <small class="form-hint">Tabular numbers and focus rings follow the BankSphere design tokens.</small>
            </div>
            <a href="<?= e(url('ui_preview.php?role=' . $selectedRole)) ?>"
               class="btn btn-primary"
               data-confirm="Confirmation modal test passed! Click Confirm to reload the preview.">
                Test Confirmation Modal
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
