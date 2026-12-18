<?php
/**
 * BankSphere — Customer Transaction History (Filterable & Searchable)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/account_service.php';
require_once __DIR__ . '/../../modules/customer_service.php';
require_once __DIR__ . '/../../modules/transaction_service.php';

$user = require_role('customer');
$pdo = get_db();

$profile = get_customer_profile_by_user_id((int) $user['user_id']);
if (!$profile) {
    set_flash('error', 'Customer profile not found.');
    redirect('customer/dashboard.php');
}
$customerId = (int) $profile['customer_id'];

$heldAccounts = get_customer_accounts($customerId);
$heldAccountIds = array_map(static fn (array $a): int => (int) $a['account_id'], $heldAccounts);

$filters = [
    'account_id' => isset($_GET['account_id']) ? (int) $_GET['account_id'] : 0,
    'type'       => trim((string) ($_GET['type'] ?? '')),
    'from_date'  => trim((string) ($_GET['from_date'] ?? '')),
    'to_date'    => trim((string) ($_GET['to_date'] ?? '')),
    'q'          => trim((string) ($_GET['q'] ?? '')),
];

$transactions = get_customer_transactions($customerId, $filters, 150);

$statementParams = http_build_query(array_filter([
    'account_id' => $filters['account_id'] > 0 ? $filters['account_id'] : ($heldAccountIds[0] ?? 0),
    'from_date'  => $filters['from_date'],
    'to_date'    => $filters['to_date'],
]));

$pageTitle = 'Transactions';
$layoutMode = 'app';
$activePage = 'transactions';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Transaction History</h2>
        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            <?php if (!empty($heldAccounts)): ?>
                <a href="<?= e(url('customer/statement.php?' . $statementParams)) ?>" class="btn btn-secondary btn-sm">
                    Printable / CSV Statement
                </a>
            <?php endif; ?>
            <a href="<?= e(url('customer/banking.php')) ?>" class="btn btn-primary btn-sm">New Transaction</a>
        </div>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(url('customer/transactions.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label class="form-label" for="txAccount">Account</label>
                <select id="txAccount" name="account_id" class="form-control">
                    <option value="0">All Held Accounts</option>
                    <?php foreach ($heldAccounts as $acct): ?>
                        <option value="<?= e((string) $acct['account_id']) ?>"
                                <?= $filters['account_id'] === (int) $acct['account_id'] ? 'selected' : '' ?>>
                            <?= e($acct['account_number']) ?> (<?= e(ucfirst($acct['account_type'])) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="txType">Type</label>
                <select id="txType" name="type" class="form-control">
                    <option value="">All Types</option>
                    <option value="deposit" <?= $filters['type'] === 'deposit' ? 'selected' : '' ?>>Deposit</option>
                    <option value="withdrawal" <?= $filters['type'] === 'withdrawal' ? 'selected' : '' ?>>Withdrawal</option>
                    <option value="transfer" <?= $filters['type'] === 'transfer' ? 'selected' : '' ?>>Transfer</option>
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="txFrom">From Date</label>
                <input type="date" id="txFrom" name="from_date" class="form-control" value="<?= e($filters['from_date']) ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="txTo">To Date</label>
                <input type="date" id="txTo" name="to_date" class="form-control" value="<?= e($filters['to_date']) ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="txSearch">Reference / Remark</label>
                <input type="text"
                       id="txSearch"
                       name="q"
                       class="form-control"
                       value="<?= e($filters['q']) ?>"
                       placeholder="TXN... or keyword">
            </div>

            <div style="display: flex; gap: 0.5rem;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= e(url('customer/transactions.php')) ?>" class="btn btn-secondary">Reset</a>
            </div>
        </form>

        <?php if (empty($transactions)): ?>
            <div class="empty-state">
                <p>No transactions found matching your filters.</p>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date &amp; Time</th>
                            <th>Reference</th>
                            <th>Type</th>
                            <th>Accounts</th>
                            <th>Initiated By</th>
                            <th>Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transactions as $tx): ?>
                            <?php
                            $srcId = $tx['source_account_id'] !== null ? (int) $tx['source_account_id'] : 0;
                            $dstId = $tx['destination_account_id'] !== null ? (int) $tx['destination_account_id'] : 0;

                            if ($filters['account_id'] > 0) {
                                $isCredit = $dstId === $filters['account_id'];
                                $isDebit  = $srcId === $filters['account_id'];
                            } else {
                                $isCredit = in_array($dstId, $heldAccountIds, true) && !in_array($srcId, $heldAccountIds, true);
                                $isDebit  = in_array($srcId, $heldAccountIds, true) && !in_array($dstId, $heldAccountIds, true);
                            }

                            $amtPrefix = $isCredit ? '+' : ($isDebit ? '-' : '');
                            $amtClass  = $isCredit ? 'badge-success' : ($isDebit ? 'badge-warning' : 'badge-info');
                            ?>
                            <tr>
                                <td><?= e(format_datetime($tx['created_at'])) ?></td>
                                <td class="numeric">
                                    <strong><?= e($tx['reference_no']) ?></strong>
                                    <?php if (!empty($tx['description'])): ?>
                                        <br><small class="text-muted"><?= e($tx['description']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(ucfirst($tx['transaction_type'])) ?></td>
                                <td class="numeric">
                                    <?php if ($tx['transaction_type'] === 'deposit'): ?>
                                        &rarr; <?= e($tx['dest_account_number'] ?? '—') ?>
                                    <?php elseif ($tx['transaction_type'] === 'withdrawal'): ?>
                                        <?= e($tx['source_account_number'] ?? '—') ?> &rarr;
                                    <?php else: ?>
                                        <?= e($tx['source_account_number'] ?? '—') ?> &rarr; <?= e($tx['dest_account_number'] ?? '—') ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($tx['initiated_by_name']) ?></td>
                                <td class="numeric">
                                    <span class="badge <?= e($amtClass) ?>">
                                        <?= e($amtPrefix . format_currency($tx['amount'])) ?>
                                    </span>
                                </td>
                                <td><span class="badge badge-success"><?= e(ucfirst($tx['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
