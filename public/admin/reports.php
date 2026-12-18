<?php
/**
 * BankSphere — Admin Reports & Chart.js Analytics Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';

$user = require_role('admin');
$pdo = get_db();

$analytics = get_admin_analytics_data();
$txLabels  = array_map('ucfirst', array_keys($analytics['tx_by_type']));
$txValues  = array_values($analytics['tx_by_type']);

$acctLabels = array_map(
    static fn (string $k): string => ucwords(str_replace('_', ' ', $k)),
    array_keys($analytics['accounts_by_type'])
);
$acctValues = array_values($analytics['accounts_by_type']);

$pageTitle = 'Reports & Analytics';
$layoutMode = 'app';
$activePage = 'reports';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Simulated Transaction Volume by Type</h2>
            <span class="badge badge-info">INR (₹)</span>
        </div>
        <div class="card-body">
            <canvas id="txVolumeChart" height="220"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Active Accounts Breakdown</h2>
            <span class="badge badge-info">By Type &amp; Ownership</span>
        </div>
        <div class="card-body">
            <canvas id="accountsBreakdownChart" height="220"></canvas>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof Chart === 'undefined') return;

    const txCtx = document.getElementById('txVolumeChart');
    if (txCtx) {
        new Chart(txCtx, {
            type: 'bar',
            data: {
                labels: <?= json_encode($txLabels, JSON_THROW_ON_ERROR) ?>,
                datasets: [{
                    label: 'Total Volume (₹)',
                    data: <?= json_encode($txValues, JSON_THROW_ON_ERROR) ?>,
                    backgroundColor: ['#0F2942', '#B45309', '#1E5B94'],
                    borderRadius: 6
                }]
            },
            options: { responsive: true, plugins: { legend: { display: false } } }
        });
    }

    const acctCtx = document.getElementById('accountsBreakdownChart');
    if (acctCtx) {
        new Chart(acctCtx, {
            type: 'doughnut',
            data: {
                labels: <?= json_encode($acctLabels, JSON_THROW_ON_ERROR) ?>,
                datasets: [{
                    data: <?= json_encode($acctValues, JSON_THROW_ON_ERROR) ?>,
                    backgroundColor: ['#0F2942', '#1E5B94', '#15803D', '#B45309']
                }]
            },
            options: { responsive: true }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
