<?php
/**
 * BankSphere — Employee Account-Opening Request Review Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/account_service.php';
require_once __DIR__ . '/../../modules/customer_service.php';

$user = require_role('employee');
$pdo = get_db();

$employeeId = (int) ($user['employee_id'] ?? 0);
if ($employeeId <= 0) {
    $empStmt = $pdo->prepare('SELECT employee_id FROM employees WHERE user_id = :user_id LIMIT 1');
    $empStmt->execute([':user_id' => (int) $user['user_id']]);
    $employeeId = (int) $empStmt->fetchColumn();
}

$allowedTabs = ['pending', 'approved', 'rejected', 'all'];
$statusTab = $_GET['status'] ?? 'pending';
if (!in_array($statusTab, $allowedTabs, true)) {
    $statusTab = 'pending';
}

$reviewId = isset($_GET['review_id']) ? (int) $_GET['review_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['notify_kyc_customer_id'])) {
    $kycCustId = (int) $_POST['notify_kyc_customer_id'];
    $retReqId  = (int) ($_POST['return_review_id'] ?? $reviewId);
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
    } else {
        $nRes = notify_customer_to_upload_kyc((int) $user['user_id'], $kycCustId);
        if ($nRes['ok']) {
            set_flash('info', 'Customer has been notified to upload their KYC document.');
        } else {
            set_flash('error', $nRes['error'] ?? 'Could not send notification.');
        }
    }
    redirect('employee/account_requests.php?status=' . urlencode($statusTab) . '&review_id=' . $retReqId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kyc_customer_id'], $_POST['kyc_decision'])) {
    $kycCustId   = (int) $_POST['kyc_customer_id'];
    $kycDecision = trim((string) $_POST['kyc_decision']);
    $kycReason   = trim((string) ($_POST['kyc_reason'] ?? ''));
    $retReqId    = (int) ($_POST['return_review_id'] ?? $reviewId);

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
    } elseif ($kycDecision === 'verified' && get_customer_kyc_document_path($kycCustId) === null) {
        set_flash('error', 'Cannot verify KYC because the customer has not uploaded a KYC document.');
    } elseif ($kycDecision === 'rejected' && $kycReason === '') {
        set_flash('error', 'Please enter the document discrepancy reason before rejecting KYC.');
    } else {
        $kycRes = update_customer_kyc_status((int) $user['user_id'], $kycCustId, $kycDecision, $kycReason);
        if ($kycRes['ok']) {
            set_flash('success', 'Customer KYC marked as ' . ucfirst($kycDecision) . '.');
        } else {
            set_flash('error', $kycRes['error'] ?? 'Could not update KYC.');
        }
    }
    redirect('employee/account_requests.php?status=' . urlencode($statusTab) . '&review_id=' . $retReqId);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_id'], $_POST['decision'])) {
    $postReqId = (int) $_POST['request_id'];
    $decision  = trim((string) $_POST['decision']);
    $reason    = trim((string) ($_POST['decision_reason'] ?? ''));

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
        redirect('employee/account_requests.php?status=' . urlencode($statusTab) . '&review_id=' . $postReqId);
    }

    if ($employeeId <= 0) {
        set_flash('error', 'Employee profile record missing for your user account.');
        redirect('employee/account_requests.php?status=' . urlencode($statusTab));
    }

    $res = review_account_request((int) $user['user_id'], $employeeId, $postReqId, $decision, $reason);
    if ($res['ok']) {
        if ($decision === 'approved') {
            set_flash('success', 'Request #' . $postReqId . ' approved! Account ' . $res['account_number'] . ' has been created.');
        } else {
            set_flash('info', 'Request #' . $postReqId . ' has been rejected.');
        }
        redirect('employee/account_requests.php?status=' . urlencode($decision));
    }

    set_flash('error', $res['error'] ?? 'Could not process account request.');
    redirect('employee/account_requests.php?status=' . urlencode($statusTab) . '&review_id=' . $postReqId);
}

$requests = get_account_requests_for_staff($statusTab);
$selectedDetail = $reviewId > 0 ? get_account_request_detail($reviewId) : null;

$pageTitle = 'Account Requests';
$layoutMode = 'app';
$activePage = 'account_requests';
$navBadges = get_employee_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="tabs-bar" role="tablist" aria-label="Account Request Status Filters">
    <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All Requests'] as $key => $label): ?>
        <a href="<?= e(url('employee/account_requests.php?status=' . $key)) ?>"
           class="tab-link <?= $statusTab === $key ? 'is-active' : '' ?>">
            <?= e($label) ?>
            <?php if ($key === 'pending' && $navBadges['requests'] > 0): ?>
                <span class="nav-badge"><?= e((string) $navBadges['requests']) ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<?php if ($selectedDetail !== null): ?>
    <div class="card" style="border-color: var(--accent-600);">
        <div class="card-header">
            <h2 class="card-title">
                Review Application #<?= e((string) $selectedDetail['request_id']) ?>
                &mdash; <?= e(ucfirst($selectedDetail['ownership_type'])) ?> <?= e(ucfirst($selectedDetail['account_type'])) ?>
            </h2>
            <a href="<?= e(url('employee/account_requests.php?status=' . urlencode($statusTab))) ?>" class="btn btn-secondary btn-sm">Close Panel</a>
        </div>
        <div class="card-body">
            <div class="grid-2">
                <div>
                    <h3 style="font-size: 0.98rem; margin-bottom: 0.25rem; display: flex; align-items: center; gap: 0.5rem;">
                        <span class="badge badge-info">Step 1</span>
                        <span>KYC Verification</span>
                    </h3>
                    <p class="text-muted" style="font-size: 0.84rem; margin-bottom: 0.75rem;">
                        Inspect the applicant's uploaded ID proof and verify or reject their KYC.
                    </p>
                    <?php foreach ($selectedDetail['applicants'] as $app): ?>
                        <?php
                        $kycBadge = match ($app['kyc_status']) {
                            'verified' => 'badge-success',
                            'rejected' => 'badge-error',
                            default    => 'badge-warning',
                        };
                        ?>
                        <div class="card" style="margin-bottom: 0.75rem;">
                            <div class="card-body" style="padding: 0.9rem;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.4rem;">
                                    <strong><?= e($app['full_name']) ?> (<?= e(ucfirst($app['requested_holder_role'])) ?>)</strong>
                                    <span class="badge <?= e($kycBadge) ?>">KYC: <?= e(ucfirst($app['kyc_status'])) ?></span>
                                </div>
                                <div class="text-muted" style="font-size: 0.84rem;">
                                    Email: <?= e($app['email']) ?> &bull; Phone: <?= e($app['phone']) ?><br>
                                    DOB: <span class="numeric"><?= e($app['dob']) ?></span> &bull; Existing Active Accounts: <strong class="numeric"><?= e((string) $app['existing_accounts_count']) ?></strong><br>
                                    Address: <?= e($app['address']) ?>
                                </div>
                                <?php $appKycDoc = get_customer_kyc_document_path((int) $app['customer_id']); ?>
                                <div style="margin-top: 0.65rem;">
                                    <?php if ($appKycDoc === null): ?>
                                        <span class="text-muted" style="font-size: 0.82rem; display: block; margin-bottom: 0.4rem;">
                                            No KYC document uploaded yet.
                                        </span>
                                        <?php if ($app['kyc_status'] !== 'verified'): ?>
                                            <form method="POST" action="<?= e(url('employee/account_requests.php?status=' . urlencode($statusTab))) ?>" style="display: inline;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="notify_kyc_customer_id" value="<?= e((string) $app['customer_id']) ?>">
                                                <input type="hidden" name="return_review_id" value="<?= e((string) $selectedDetail['request_id']) ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm">Notify Customer to Upload KYC</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap; margin-bottom: 0.45rem;">
                                            <a href="<?= e(url('kyc_doc.php?customer_id=' . $app['customer_id'])) ?>" target="_blank" class="btn btn-secondary btn-sm">View KYC Doc</a>
                                            <?php if ($app['kyc_status'] !== 'verified'): ?>
                                                <form method="POST" action="<?= e(url('employee/account_requests.php?status=' . urlencode($statusTab))) ?>" style="display: inline;">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="kyc_customer_id" value="<?= e((string) $app['customer_id']) ?>">
                                                    <input type="hidden" name="return_review_id" value="<?= e((string) $selectedDetail['request_id']) ?>">
                                                    <button type="submit" name="kyc_decision" value="verified" class="btn btn-success btn-sm">Verify KYC</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                        <?php if ($app['kyc_status'] !== 'verified'): ?>
                                            <form method="POST" action="<?= e(url('employee/account_requests.php?status=' . urlencode($statusTab))) ?>" style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="kyc_customer_id" value="<?= e((string) $app['customer_id']) ?>">
                                                <input type="hidden" name="return_review_id" value="<?= e((string) $selectedDetail['request_id']) ?>">
                                                <input type="text" name="kyc_reason" class="form-control" style="flex: 1; min-width: 170px; padding: 0.35rem 0.6rem; font-size: 0.82rem;" placeholder="Discrepancy reason..." maxlength="255" required>
                                                <button type="submit" name="kyc_decision" value="rejected" class="btn btn-danger btn-sm">Reject KYC</button>
                                            </form>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div>
                    <h3 style="font-size: 0.98rem; margin-bottom: 0.25rem; display: flex; align-items: center; gap: 0.5rem;">
                        <span class="badge badge-warning">Step 2</span>
                        <span>Account-Opening Decision</span>
                    </h3>
                    <p class="text-muted" style="font-size: 0.84rem; margin-bottom: 0.75rem;">
                        Once KYC is verified, approve to generate the account number or reject the application.
                    </p>
                    <p class="text-muted" style="font-size: 0.9rem;">
                        <strong>Purpose:</strong> <?= e($selectedDetail['purpose'] ?: '—') ?><br>
                        <strong>Submitted:</strong> <?= e(format_datetime($selectedDetail['created_at'])) ?>
                    </p>

                    <?php if ($selectedDetail['status'] === 'pending'): ?>
                        <form method="POST" action="<?= e(url('employee/account_requests.php?status=' . urlencode($statusTab))) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="request_id" value="<?= e((string) $selectedDetail['request_id']) ?>">

                            <div class="form-group">
                                <label class="form-label" for="decisionReason">Decision Reason (Required)</label>
                                <textarea id="decisionReason"
                                          name="decision_reason"
                                          rows="3"
                                          maxlength="255"
                                          class="form-control"
                                          placeholder="Document KYC verification or rejection reason..."
                                          required></textarea>
                            </div>

                            <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
                                <button type="submit" name="decision" value="approved" class="btn btn-success">
                                    Approve &amp; Generate Account
                                </button>
                                <button type="submit" name="decision" value="rejected" class="btn btn-danger">
                                    Reject Application
                                </button>
                            </div>
                        </form>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <span>
                                Status: <strong><?= e(ucfirst($selectedDetail['status'])) ?></strong>
                                <?php if (!empty($selectedDetail['account_number'])): ?>
                                    &bull; Account: <strong class="numeric"><?= e($selectedDetail['account_number']) ?></strong>
                                <?php endif; ?>
                                <br>Reason: <?= e($selectedDetail['decision_reason'] ?: '—') ?>
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Account-Opening Applications</h2>
        <span class="badge badge-info"><?= e((string) count($requests)) ?> Shown</span>
    </div>
    <div class="card-body">
        <?php if (empty($requests)): ?>
            <div class="empty-state">
                <p>No account requests found under this filter.</p>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Req #</th>
                            <th>Primary Applicant</th>
                            <th>Type / Ownership</th>
                            <th>Purpose</th>
                            <th>Status</th>
                            <th>Submitted</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($requests as $req): ?>
                            <?php
                            $badge = match ($req['status']) {
                                'approved'  => 'badge-success',
                                'rejected'  => 'badge-error',
                                'cancelled' => 'badge-info',
                                default     => 'badge-warning',
                            };
                            ?>
                            <tr>
                                <td class="numeric">#<?= e((string) $req['request_id']) ?></td>
                                <td>
                                    <strong><?= e($req['primary_name']) ?></strong>
                                    <br><small class="text-muted"><?= e($req['primary_email']) ?></small>
                                </td>
                                <td>
                                    <?= e(ucfirst($req['account_type'])) ?>
                                    <br><small class="text-muted"><?= e(ucfirst($req['ownership_type'])) ?></small>
                                </td>
                                <td><?= e($req['purpose'] ?: '—') ?></td>
                                <td>
                                    <span class="badge <?= e($badge) ?>"><?= e(ucfirst($req['status'])) ?></span>
                                    <?php if (!empty($req['account_number'])): ?>
                                        <br><small class="numeric"><?= e($req['account_number']) ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?= e(format_datetime($req['created_at'])) ?></td>
                                <td>
                                    <a href="<?= e(url('employee/account_requests.php?status=' . urlencode($statusTab) . '&review_id=' . $req['request_id'])) ?>"
                                       class="btn btn-primary btn-sm">
                                        <?= $req['status'] === 'pending' ? 'Review' : 'Inspect' ?>
                                    </a>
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
