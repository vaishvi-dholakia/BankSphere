<?php
/**
 * BankSphere — Admin Accounts Oversight Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/account_service.php';
require_once __DIR__ . '/../../modules/admin_service.php';

$user = require_role('admin');
$pdo = get_db();

$search = trim((string) ($_GET['q'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$type   = trim((string) ($_GET['type'] ?? ''));

$accounts = get_accounts_for_staff($search, $status, $type);

$pageTitle = 'Accounts Oversight';
$layoutMode = 'app';
$activePage = 'accounts';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">System-Wide Bank Accounts (<?= e((string) count($accounts)) ?>)</h2>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(url('admin/accounts.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label class="form-label" for="admAcctQ">Search</label>
                <input type="text" id="admAcctQ" name="q" class="form-control" value="<?= e($search) ?>" placeholder="Account # or holder">
            </div>
            <div class="form-group">
                <label class="form-label" for="admAcctSt">Status</label>
                <select id="admAcctSt" name="status" class="form-control">
                    <option value="">All</option>
                    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="frozen" <?= $status === 'frozen' ? 'selected' : '' ?>>Frozen</option>
                    <option value="closed" <?= $status === 'closed' ? 'selected' : '' ?>>Closed</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Account No.</th>
                        <th>Type</th>
                        <th>Holders</th>
                        <th>Balance</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($accounts as $a): ?>
                        <tr>
                            <td class="numeric"><strong><?= e($a['account_number']) ?></strong></td>
                            <td><?= e(ucfirst($a['account_type'])) ?> (<?= e(ucfirst($a['ownership_type'])) ?>)</td>
                            <td><?= e($a['holders_summary']) ?></td>
                            <td class="numeric"><?= e(format_currency($a['balance'])) ?></td>
                            <td>
                                <span class="badge <?= $a['status'] === 'active' ? 'badge-success' : ($a['status'] === 'frozen' ? 'badge-warning' : 'badge-error') ?>">
                                    <?= e(ucfirst($a['status'])) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
