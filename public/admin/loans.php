<?php
/**
 * BankSphere — Admin Loans Oversight Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';
require_once __DIR__ . '/../../modules/loan_service.php';

$user = require_role('admin');
$pdo = get_db();

$statusTab = trim((string) ($_GET['status'] ?? 'all'));
$loans = get_loans_for_staff($statusTab);

$pageTitle = 'Loans Oversight';
$layoutMode = 'app';
$activePage = 'loans';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">All Simulated Loan Applications (<?= e((string) count($loans)) ?>)</h2>
    </div>
    <div class="card-body">
        <?php if (empty($loans)): ?>
            <div class="empty-state"><p>No loan applications recorded.</p></div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Decision Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($loans as $l): ?>
                            <tr>
                                <td class="numeric">#<?= e((string) $l['loan_id']) ?></td>
                                <td><?= e($l['customer_name']) ?> <small class="text-muted">(<?= e($l['account_number']) ?>)</small></td>
                                <td><?= e(ucfirst($l['loan_type'])) ?> (<?= e((string) $l['tenure_months']) ?>m)</td>
                                <td class="numeric"><?= e(format_currency($l['amount'])) ?></td>
                                <td><span class="badge badge-info"><?= e(ucfirst($l['status'])) ?></span></td>
                                <td><?= e($l['decision_reason'] ?: '—') ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
