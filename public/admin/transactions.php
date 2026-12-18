<?php
/**
 * BankSphere — Admin System-Wide Transactions Oversight Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';

$user = require_role('admin');
$pdo = get_db();

$typeFilter = trim((string) ($_GET['type'] ?? ''));
$search     = trim((string) ($_GET['q'] ?? ''));

$transactions = get_all_transactions_for_admin($typeFilter, $search);

$pageTitle = 'Transactions Oversight';
$layoutMode = 'app';
$activePage = 'transactions';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">System-Wide Transactions (Immutable Ledger)</h2>
        <span class="badge badge-info"><?= e((string) count($transactions)) ?> Shown</span>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(url('admin/transactions.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label class="form-label" for="admTxQ">Reference / Account #</label>
                <input type="text" id="admTxQ" name="q" class="form-control" value="<?= e($search) ?>" placeholder="TXN... or BS1000...">
            </div>
            <div class="form-group">
                <label class="form-label" for="admTxType">Type</label>
                <select id="admTxType" name="type" class="form-control">
                    <option value="">All Types</option>
                    <option value="deposit" <?= $typeFilter === 'deposit' ? 'selected' : '' ?>>Deposit</option>
                    <option value="withdrawal" <?= $typeFilter === 'withdrawal' ? 'selected' : '' ?>>Withdrawal</option>
                    <option value="transfer" <?= $typeFilter === 'transfer' ? 'selected' : '' ?>>Transfer</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Type</th>
                        <th>Accounts</th>
                        <th>Initiator</th>
                        <th>Amount</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): ?>
                        <tr>
                            <td><?= e(format_datetime($tx['created_at'])) ?></td>
                            <td class="numeric"><strong><?= e($tx['reference_no']) ?></strong></td>
                            <td><?= e(ucfirst($tx['transaction_type'])) ?></td>
                            <td class="numeric">
                                <?= e($tx['source_account_number'] ?? '—') ?> &rarr; <?= e($tx['dest_account_number'] ?? '—') ?>
                            </td>
                            <td><?= e($tx['initiated_by_email']) ?></td>
                            <td class="numeric"><?= e(format_currency($tx['amount'])) ?></td>
                            <td><span class="badge badge-success"><?= e(ucfirst($tx['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
