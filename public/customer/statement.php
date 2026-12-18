<?php
/**
 * BankSphere — Printable & Downloadable (CSV) Account Statement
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
$selectedAccount = null;
$requestedAccountId = isset($_GET['account_id']) ? (int) $_GET['account_id'] : 0;

if (!empty($heldAccounts)) {
    foreach ($heldAccounts as $acct) {
        if ((int) $acct['account_id'] === $requestedAccountId) {
            $selectedAccount = $acct;
            break;
        }
    }
    if ($selectedAccount === null) {
        $selectedAccount = $heldAccounts[0];
    }
}

$fromDate = trim((string) ($_GET['from_date'] ?? ''));
$toDate   = trim((string) ($_GET['to_date'] ?? ''));

$transactions = [];
$totalCredits = 0.0;
$totalDebits  = 0.0;

if ($selectedAccount !== null) {
    $selectedId = (int) $selectedAccount['account_id'];
    $transactions = get_customer_transactions($customerId, [
        'account_id' => $selectedId,
        'from_date'  => $fromDate,
        'to_date'    => $toDate,
    ], 500);

    foreach ($transactions as $tx) {
        if ($tx['status'] !== 'completed') {
            continue;
        }
        $amt = (float) $tx['amount'];
        if ((int) $tx['destination_account_id'] === $selectedId) {
            $totalCredits += $amt;
        }
        if ((int) $tx['source_account_id'] === $selectedId) {
            $totalDebits += $amt;
        }
    }

    // CSV Download Export
    if (isset($_GET['export']) && $_GET['export'] === 'csv') {
        $filename = 'BankSphere_Statement_' . $selectedAccount['account_number'] . '_' . date('Ymd') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Date', 'Reference No', 'Type', 'Direction', 'Counterparty Account', 'Initiated By', 'Description', 'Amount (INR)', 'Status']);

        foreach ($transactions as $tx) {
            $isCredit = (int) $tx['destination_account_id'] === $selectedId;
            $direction = $isCredit ? 'Credit' : 'Debit';
            $counterparty = $isCredit ? ($tx['source_account_number'] ?? 'Cash/Deposit') : ($tx['dest_account_number'] ?? 'Cash/Withdrawal');
            fputcsv($out, [
                $tx['created_at'],
                $tx['reference_no'],
                ucfirst((string) $tx['transaction_type']),
                $direction,
                $counterparty,
                $tx['initiated_by_name'],
                $tx['description'] ?? '',
                number_format((float) $tx['amount'], 2, '.', ''),
                ucfirst((string) $tx['status']),
            ]);
        }
        fclose($out);
        exit;
    }
}

$pageTitle = 'Account Statement';
$layoutMode = 'app';
$activePage = 'transactions';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Account Statement &mdash; Educational Simulation</h2>
        <div style="display: flex; gap: 0.5rem; flex-wrap: wrap;">
            <?php if ($selectedAccount !== null): ?>
                <button type="button" class="btn btn-primary btn-sm" onclick="window.print()">Print Statement</button>
                <a href="<?= e(url('customer/statement.php?' . http_build_query([
                    'account_id' => $selectedAccount['account_id'],
                    'from_date'  => $fromDate,
                    'to_date'    => $toDate,
                    'export'     => 'csv',
                ]))) ?>" class="btn btn-secondary btn-sm">Download CSV</a>
            <?php endif; ?>
            <a href="<?= e(url('customer/transactions.php')) ?>" class="btn btn-secondary btn-sm">Back to Transactions</a>
        </div>
    </div>
    <div class="card-body">
        <?php if ($selectedAccount === null): ?>
            <div class="empty-state">
                <p>You do not have any accounts available for statement generation.</p>
            </div>
        <?php else: ?>
            <form method="GET" action="<?= e(url('customer/statement.php')) ?>" class="filter-bar">
                <div class="form-group">
                    <label class="form-label" for="stmtAccount">Account</label>
                    <select id="stmtAccount" name="account_id" class="form-control">
                        <?php foreach ($heldAccounts as $acct): ?>
                            <option value="<?= e((string) $acct['account_id']) ?>"
                                    <?= (int) $selectedAccount['account_id'] === (int) $acct['account_id'] ? 'selected' : '' ?>>
                                <?= e($acct['account_number']) ?> (<?= e(ucfirst($acct['account_type'])) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="stmtFrom">From Date</label>
                    <input type="date" id="stmtFrom" name="from_date" class="form-control" value="<?= e($fromDate) ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="stmtTo">To Date</label>
                    <input type="date" id="stmtTo" name="to_date" class="form-control" value="<?= e($toDate) ?>">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary">Generate Statement</button>
                </div>
            </form>

            <div class="grid-3" style="margin-bottom: 1.25rem;">
                <div class="stat-tile">
                    <div class="stat-label">Account &amp; Current Balance</div>
                    <div class="stat-value numeric"><?= e(format_currency($selectedAccount['balance'])) ?></div>
                    <small class="text-muted numeric"><?= e($selectedAccount['account_number']) ?> &bull; <?= e(ucfirst($selectedAccount['ownership_type'])) ?></small>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">Period Credits</div>
                    <div class="stat-value numeric" style="color: var(--success-text);">+<?= e(format_currency($totalCredits)) ?></div>
                </div>
                <div class="stat-tile">
                    <div class="stat-label">Period Debits</div>
                    <div class="stat-value numeric" style="color: var(--error-text);">-<?= e(format_currency($totalDebits)) ?></div>
                </div>
            </div>

            <?php if (empty($transactions)): ?>
                <div class="empty-state">
                    <p>No transactions recorded for this account in the selected period.</p>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Reference</th>
                                <th>Description</th>
                                <th>Initiated By</th>
                                <th>Debit</th>
                                <th>Credit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($transactions as $tx): ?>
                                <?php
                                $isCredit = (int) $tx['destination_account_id'] === (int) $selectedAccount['account_id'];
                                ?>
                                <tr>
                                    <td><?= e(format_datetime($tx['created_at'])) ?></td>
                                    <td class="numeric"><?= e($tx['reference_no']) ?></td>
                                    <td><?= e($tx['description'] ?: ucfirst($tx['transaction_type'])) ?></td>
                                    <td><?= e($tx['initiated_by_name']) ?></td>
                                    <td class="numeric"><?= !$isCredit ? e(format_currency($tx['amount'])) : '—' ?></td>
                                    <td class="numeric"><?= $isCredit ? e(format_currency($tx['amount'])) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
