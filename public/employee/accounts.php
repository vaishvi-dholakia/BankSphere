<?php
/**
 * BankSphere — Employee Account Lookup & Status Control Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/account_service.php';

$user = require_role('employee');
$pdo = get_db();

$search       = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$typeFilter   = trim((string) ($_GET['type'] ?? ''));
$inspectId    = isset($_GET['account_id']) ? (int) $_GET['account_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['account_id'], $_POST['new_status'])) {
    $postAccountId = (int) $_POST['account_id'];
    $newStatus     = trim((string) $_POST['new_status']);
    $reason        = trim((string) ($_POST['status_reason'] ?? ''));

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
    } else {
        $res = update_account_status_by_staff((int) $user['user_id'], $postAccountId, $newStatus, $reason);
        if ($res['ok']) {
            set_flash('success', 'Account status updated to ' . ucfirst($newStatus) . '.');
        } else {
            set_flash('error', $res['error'] ?? 'Could not update account status.');
        }
    }

    redirect('employee/accounts.php?account_id=' . $postAccountId);
}

$accounts = get_accounts_for_staff($search, $statusFilter, $typeFilter);
$accountDetail = $inspectId > 0 ? get_account_detail_for_staff($inspectId) : null;

$pageTitle = 'Manage Accounts';
$layoutMode = 'app';
$activePage = 'accounts';
$navBadges = get_employee_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($accountDetail !== null): ?>
    <div class="card" style="border-color: var(--accent-600);">
        <div class="card-header">
            <h2 class="card-title">
                Account <span class="numeric"><?= e($accountDetail['account_number']) ?></span>
                &mdash; <?= e(ucfirst($accountDetail['ownership_type'])) ?> <?= e(ucfirst($accountDetail['account_type'])) ?>
            </h2>
            <a href="<?= e(url('employee/accounts.php')) ?>" class="btn btn-secondary btn-sm">Close Detail</a>
        </div>
        <div class="card-body">
            <div class="grid-2">
                <div>
                    <h3 style="font-size: 0.95rem; margin-bottom: 0.5rem;">Account Holders</h3>
                    <div class="table-wrapper">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Holder</th>
                                    <th>Role</th>
                                    <th>KYC</th>
                                    <th>Permissions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($accountDetail['holders'] as $h): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($h['full_name']) ?></strong>
                                            <br><small class="text-muted"><?= e($h['email']) ?></small>
                                        </td>
                                        <td><?= e(ucfirst($h['holder_role'])) ?></td>
                                        <td><span class="badge badge-info"><?= e(ucfirst($h['kyc_status'])) ?></span></td>
                                        <td>
                                            <?= (int) $h['can_view'] ? 'View' : 'No View' ?> /
                                            <?= (int) $h['can_transact'] ? 'Transact' : 'Read-Only' ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div>
                    <h3 style="font-size: 0.95rem; margin-bottom: 0.5rem;">Status Control</h3>
                    <p class="text-muted">
                        Current Balance: <strong class="numeric"><?= e(format_currency($accountDetail['balance'])) ?></strong>
                        &bull; Current Status: <strong><?= e(ucfirst($accountDetail['status'])) ?></strong>
                    </p>

                    <?php if ($accountDetail['status'] !== 'closed'): ?>
                        <form method="POST"
                              action="<?= e(url('employee/accounts.php')) ?>"
                              data-confirm="Confirm updating status for account <?= e($accountDetail['account_number']) ?>?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="account_id" value="<?= e((string) $accountDetail['account_id']) ?>">

                            <div class="form-group">
                                <label class="form-label" for="newAccountStatus">New Status</label>
                                <select id="newAccountStatus" name="new_status" class="form-control" required>
                                    <?php if ($accountDetail['status'] !== 'active'): ?>
                                        <option value="active">Active (Resume Transactions)</option>
                                    <?php endif; ?>
                                    <?php if ($accountDetail['status'] !== 'frozen'): ?>
                                        <option value="frozen">Frozen (Block Debits/Transfers)</option>
                                    <?php endif; ?>
                                    <option value="closed">Closed (Requires ₹0.00 Balance)</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label class="form-label" for="statusReason">Reason (Logged in Audit Trail)</label>
                                <input type="text"
                                       id="statusReason"
                                       name="status_reason"
                                       class="form-control"
                                       maxlength="255"
                                       placeholder="e.g. Customer requested freeze or compliance check"
                                       required>
                            </div>

                            <button type="submit" class="btn btn-primary">Update Account Status</button>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <span>This account is permanently closed and cannot be reopened.</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Bank Accounts Directory</h2>
        <span class="badge badge-info"><?= e((string) count($accounts)) ?> Accounts</span>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(url('employee/accounts.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label class="form-label" for="acctSearch">Search Account / Holder</label>
                <input type="text"
                       id="acctSearch"
                       name="q"
                       class="form-control"
                       value="<?= e($search) ?>"
                       placeholder="BS10000001 or holder name">
            </div>
            <div class="form-group">
                <label class="form-label" for="acctStatus">Status</label>
                <select id="acctStatus" name="status" class="form-control">
                    <option value="">All Statuses</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="frozen" <?= $statusFilter === 'frozen' ? 'selected' : '' ?>>Frozen</option>
                    <option value="closed" <?= $statusFilter === 'closed' ? 'selected' : '' ?>>Closed</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label" for="acctType">Type</label>
                <select id="acctType" name="type" class="form-control">
                    <option value="">All Types</option>
                    <option value="savings" <?= $typeFilter === 'savings' ? 'selected' : '' ?>>Savings</option>
                    <option value="current" <?= $typeFilter === 'current' ? 'selected' : '' ?>>Current</option>
                </select>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <button type="submit" class="btn btn-primary">Filter</button>
                <a href="<?= e(url('employee/accounts.php')) ?>" class="btn btn-secondary">Reset</a>
            </div>
        </form>

        <?php if (empty($accounts)): ?>
            <div class="empty-state">
                <p>No accounts match the selected criteria.</p>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Account No.</th>
                            <th>Type</th>
                            <th>Ownership &amp; Holders</th>
                            <th>Balance</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($accounts as $acct): ?>
                            <?php
                            $badge = match ($acct['status']) {
                                'active' => 'badge-success',
                                'frozen' => 'badge-warning',
                                default  => 'badge-error',
                            };
                            ?>
                            <tr>
                                <td class="numeric"><strong><?= e($acct['account_number']) ?></strong></td>
                                <td><?= e(ucfirst($acct['account_type'])) ?></td>
                                <td>
                                    <strong><?= e(ucfirst($acct['ownership_type'])) ?></strong>
                                    <br><small class="text-muted"><?= e($acct['holders_summary']) ?></small>
                                </td>
                                <td class="numeric"><?= e(format_currency($acct['balance'])) ?></td>
                                <td><span class="badge <?= e($badge) ?>"><?= e(ucfirst($acct['status'])) ?></span></td>
                                <td>
                                    <a href="<?= e(url('employee/accounts.php?account_id=' . $acct['account_id'])) ?>"
                                       class="btn btn-secondary btn-sm">Manage</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
