<?php
/**
 * BankSphere — Customer My Accounts & Submitted Requests Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/account_service.php';
require_once __DIR__ . '/../../modules/customer_service.php';

$user = require_role('customer');
$pdo = get_db();

$profile = get_customer_profile_by_user_id((int) $user['user_id']);
if (!$profile) {
    set_flash('error', 'Customer profile not found.');
    redirect('customer/dashboard.php');
}
$customerId = (int) $profile['customer_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cancel_request_id'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token.');
    } else {
        $reqId = (int) $_POST['cancel_request_id'];
        $res = cancel_account_request((int) $user['user_id'], $customerId, $reqId);
        if ($res['ok']) {
            set_flash('info', 'Account request #' . $reqId . ' has been cancelled.');
        } else {
            set_flash('error', $res['error'] ?? 'Could not cancel request.');
        }
    }
    redirect('customer/accounts.php');
}

$accounts = get_customer_accounts($customerId);
$requests = get_customer_account_requests($customerId);

$pageTitle = 'My Accounts';
$layoutMode = 'app';
$activePage = 'accounts';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Held Bank Accounts (Individual &amp; Joint)</h2>
        <div style="display: flex; gap: 0.5rem;">
            <a href="<?= e(url('customer/banking.php')) ?>" class="btn btn-accent btn-sm">Deposit / Transfer</a>
            <a href="<?= e(url('customer/open_account.php')) ?>" class="btn btn-primary btn-sm">+ Open New Account</a>
        </div>
    </div>
    <div class="card-body">
        <?php if (empty($accounts)): ?>
            <div class="empty-state">
                <p>You do not hold any active or frozen accounts yet.</p>
                <a href="<?= e(url('customer/open_account.php')) ?>" class="btn btn-accent btn-sm">Apply for Your First Account</a>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Account Number</th>
                            <th>Type</th>
                            <th>Ownership &amp; Holders</th>
                            <th>Your Role</th>
                            <th>Simulated Balance</th>
                            <th>Status</th>
                            <th>Opened</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($accounts as $acct): ?>
                            <?php
                            $statusBadge = match ($acct['status']) {
                                'active' => 'badge-success',
                                'frozen' => 'badge-warning',
                                default  => 'badge-error',
                            };
                            $holderNames = array_map(
                                static fn (array $h): string => $h['full_name'] . ' (' . ucfirst($h['holder_role']) . ')',
                                $acct['holders'] ?? []
                            );
                            ?>
                            <tr>
                                <td class="numeric"><strong><?= e($acct['account_number']) ?></strong></td>
                                <td><?= e(ucfirst($acct['account_type'])) ?></td>
                                <td>
                                    <strong><?= e(ucfirst($acct['ownership_type'])) ?></strong>
                                    <?php if (!empty($holderNames)): ?>
                                        <br><small class="text-muted"><?= e(implode(', ', $holderNames)) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?= e(ucfirst($acct['holder_role'])) ?>
                                    <?php if (!(int) $acct['can_transact']): ?>
                                        <br><span class="badge badge-warning">View Only</span>
                                    <?php endif; ?>
                                </td>
                                <td class="numeric"><strong><?= e(format_currency($acct['balance'])) ?></strong></td>
                                <td><span class="badge <?= e($statusBadge) ?>"><?= e(ucfirst($acct['status'])) ?></span></td>
                                <td><?= e(format_datetime($acct['created_at'])) ?></td>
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
        <h2 class="card-title">My Account-Opening Requests</h2>
        <span class="badge badge-info"><?= e((string) count($requests)) ?> Total</span>
    </div>
    <div class="card-body">
        <?php if (empty($requests)): ?>
            <div class="empty-state">
                <p>No account-opening applications submitted yet.</p>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Req #</th>
                            <th>Account</th>
                            <th>Applicants</th>
                            <th>Purpose</th>
                            <th>Status</th>
                            <th>Review Note / Account No.</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $req): ?>
                            <?php
                            $reqBadge = match ($req['status']) {
                                'approved'  => 'badge-success',
                                'rejected'  => 'badge-error',
                                'cancelled' => 'badge-info',
                                default     => 'badge-warning',
                            };
                            $applicantLabels = array_map(
                                static fn (array $h): string => $h['full_name'] . ' (' . ucfirst($h['requested_holder_role']) . ')',
                                $req['holders'] ?? []
                            );
                            ?>
                            <tr>
                                <td class="numeric">#<?= e((string) $req['request_id']) ?></td>
                                <td>
                                    <?= e(ucfirst($req['account_type'])) ?>
                                    <br><small class="text-muted"><?= e(ucfirst($req['ownership_type'])) ?></small>
                                </td>
                                <td><?= e(implode(', ', $applicantLabels)) ?></td>
                                <td><?= e($req['purpose']) ?></td>
                                <td><span class="badge <?= e($reqBadge) ?>"><?= e(ucfirst($req['status'])) ?></span></td>
                                <td>
                                    <?php if (!empty($req['account_number'])): ?>
                                        <strong class="numeric"><?= e($req['account_number']) ?></strong><br>
                                    <?php endif; ?>
                                    <small class="text-muted"><?= e($req['decision_reason'] ?: 'Awaiting employee review') ?></small>
                                </td>
                                <td>
                                    <?php if ($req['status'] === 'pending' && (int) $req['submitted_by_customer_id'] === $customerId): ?>
                                        <form method="POST"
                                              action="<?= e(url('customer/accounts.php')) ?>"
                                              data-confirm="Cancel pending account request #<?= e((string) $req['request_id']) ?>?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="cancel_request_id" value="<?= e((string) $req['request_id']) ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm">Cancel</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">&mdash;</span>
                                    <?php endif; ?>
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
