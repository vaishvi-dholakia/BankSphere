<?php
/**
 * BankSphere — Customer Dashboard (Role-Guarded)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';

$user = require_role('customer');
$pdo = get_db();

$customerStmt = $pdo->prepare(
    'SELECT customer_id, full_name, kyc_status
     FROM customers
     WHERE user_id = :user_id
     LIMIT 1'
);
$customerStmt->execute([':user_id' => (int) $user['user_id']]);
$customer = $customerStmt->fetch();
$customerId = $customer ? (int) $customer['customer_id'] : 0;
$kycStatus = $customer ? (string) $customer['kyc_status'] : 'pending';

// Active held accounts for this customer (individual & joint)
$accountsStmt = $pdo->prepare(
    'SELECT a.account_id, a.account_number, a.account_type, a.ownership_type, a.balance, a.status,
            ah.holder_role, ah.can_transact
     FROM account_holders ah
     INNER JOIN accounts a ON a.account_id = ah.account_id
     WHERE ah.customer_id = :customer_id
       AND ah.holder_status = "active"
       AND ah.can_view = 1
     ORDER BY a.account_id ASC'
);
$accountsStmt->execute([':customer_id' => $customerId]);
$accounts = $accountsStmt->fetchAll();

$totalBalance = 0.0;
$activeAccountsCount = 0;
$accountIds = [];
foreach ($accounts as $acct) {
    $accountIds[] = (int) $acct['account_id'];
    if ($acct['status'] === 'active') {
        $activeAccountsCount++;
    }
    if ($acct['status'] !== 'closed') {
        $totalBalance += (float) $acct['balance'];
    }
}

// Pending account requests count
$pendingReqStmt = $pdo->prepare(
    'SELECT COUNT(*)
     FROM account_requests ar
     INNER JOIN account_request_holders arh ON arh.request_id = ar.request_id
     WHERE arh.customer_id = :customer_id AND ar.status = "pending"'
);
$pendingReqStmt->execute([':customer_id' => $customerId]);
$pendingRequestsCount = (int) $pendingReqStmt->fetchColumn();

// Unread notifications count
$unreadStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0'
);
$unreadStmt->execute([':user_id' => (int) $user['user_id']]);
$unreadCount = (int) $unreadStmt->fetchColumn();

// Recent 5 transactions across held accounts
$recentTransactions = [];
if (!empty($accountIds)) {
    $placeholders = implode(',', array_fill(0, count($accountIds), '?'));
    $txSql = "SELECT t.transaction_id, t.reference_no, t.transaction_type, t.amount, t.status, t.description, t.created_at,
                     sa.account_number AS source_account_number,
                     da.account_number AS dest_account_number
              FROM transactions t
              LEFT JOIN accounts sa ON sa.account_id = t.source_account_id
              LEFT JOIN accounts da ON da.account_id = t.destination_account_id
              WHERE t.source_account_id IN ($placeholders)
                 OR t.destination_account_id IN ($placeholders)
              ORDER BY t.created_at DESC, t.transaction_id DESC
              LIMIT 5";
    $txStmt = $pdo->prepare($txSql);
    $txStmt->execute(array_merge($accountIds, $accountIds));
    $recentTransactions = $txStmt->fetchAll();
}

$kycBadgeClass = match ($kycStatus) {
    'verified' => 'badge-success',
    'rejected' => 'badge-error',
    default    => 'badge-warning',
};

$pageTitle = 'Customer Dashboard';
$layoutMode = 'app';
$activePage = 'dashboard';
$navBadges = ['notifications' => $unreadCount];

require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($pendingRequestsCount > 0): ?>
    <div class="alert alert-info" role="status">
        <span>You currently have <strong><?= e((string) $pendingRequestsCount) ?></strong> pending account-opening request(s) awaiting bank employee review.</span>
    </div>
<?php endif; ?>

<div class="grid-3" style="margin-bottom: 1.25rem;">
    <div class="stat-tile">
        <div class="stat-label">Total Simulated Balance</div>
        <div class="stat-value numeric"><?= e(format_currency($totalBalance)) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">Active Accounts Held</div>
        <div class="stat-value numeric"><?= e((string) $activeAccountsCount) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">KYC Verification Status</div>
        <div class="stat-value" style="font-size: 1.1rem; margin-top: 0.25rem;">
            <span class="badge <?= e($kycBadgeClass) ?>"><?= e(ucfirst($kycStatus)) ?></span>
        </div>
    </div>
</div>

<?php if (!empty($accounts)): ?>
    <div class="account-cards-grid">
        <?php foreach ($accounts as $acct): ?>
            <div class="bank-card <?= $acct['account_type'] === 'current' ? 'bank-card--current' : '' ?>">
                <div class="bank-card-top">
                    <span class="bank-card-type">
                        <?= e(ucfirst($acct['account_type'])) ?> &bull; <?= e(ucfirst($acct['ownership_type'])) ?>
                    </span>
                    <span class="badge <?= $acct['status'] === 'active' ? 'badge-success' : 'badge-warning' ?>">
                        <?= e(ucfirst($acct['status'])) ?>
                    </span>
                </div>
                <div>
                    <div class="bank-card-number numeric"><?= e($acct['account_number']) ?></div>
                    <div class="bank-card-balance numeric"><?= e(format_currency($acct['balance'])) ?></div>
                </div>
                <div class="bank-card-actions">
                    <a href="<?= e(url('customer/banking.php?tab=deposit&account_id=' . $acct['account_id'])) ?>" class="bank-card-btn">Deposit</a>
                    <a href="<?= e(url('customer/banking.php?tab=transfer&account_id=' . $acct['account_id'])) ?>" class="bank-card-btn">Transfer</a>
                    <a href="<?= e(url('customer/statement.php?account_id=' . $acct['account_id'])) ?>" class="bank-card-btn">Statement</a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">My Bank Accounts</h2>
            <div style="display: flex; gap: 0.5rem;">
                <a href="<?= e(url('customer/banking.php')) ?>" class="btn btn-accent btn-sm">Deposit / Transfer</a>
                <a href="<?= e(url('customer/open_account.php')) ?>" class="btn btn-secondary btn-sm">+ Open Account</a>
            </div>
        </div>
        <div class="card-body">
            <?php if (empty($accounts)): ?>
                <div class="empty-state">
                    <p>You do not have any active BankSphere accounts yet.</p>
                    <a href="<?= e(url('customer/open_account.php')) ?>" class="btn btn-primary btn-sm">Apply for an Account</a>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Account No.</th>
                                <th>Type</th>
                                <th>Ownership</th>
                                <th>Balance</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($accounts as $acct): ?>
                                <tr>
                                    <td class="numeric"><strong><?= e($acct['account_number']) ?></strong></td>
                                    <td><?= e(ucfirst($acct['account_type'])) ?></td>
                                    <td><?= e(ucfirst($acct['ownership_type'])) ?> (<?= e(ucfirst($acct['holder_role'])) ?>)</td>
                                    <td class="numeric"><?= e(format_currency($acct['balance'])) ?></td>
                                    <td>
                                        <span class="badge <?= $acct['status'] === 'active' ? 'badge-success' : 'badge-warning' ?>">
                                            <?= e(ucfirst($acct['status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Recent Transactions</h2>
            <span class="badge badge-info">Last 5</span>
        </div>
        <div class="card-body">
            <?php if (empty($recentTransactions)): ?>
                <div class="empty-state">
                    <p>No simulated transactions recorded yet.</p>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Reference</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentTransactions as $tx): ?>
                                <tr>
                                    <td class="numeric"><?= e($tx['reference_no']) ?></td>
                                    <td><?= e(ucfirst($tx['transaction_type'])) ?></td>
                                    <td class="numeric"><?= e(format_currency($tx['amount'])) ?></td>
                                    <td><?= e(format_datetime($tx['created_at'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
