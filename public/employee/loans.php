<?php
/**
 * BankSphere — Employee Loan Applications Review Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/loan_service.php';
require_once __DIR__ . '/../../modules/notification_service.php';

$user = require_role('employee');
$pdo = get_db();

$employeeId = (int) ($user['employee_id'] ?? 0);
if ($employeeId <= 0) {
    $empStmt = $pdo->prepare('SELECT employee_id FROM employees WHERE user_id = :uid LIMIT 1');
    $empStmt->execute([':uid' => (int) $user['user_id']]);
    $employeeId = (int) $empStmt->fetchColumn();
}

$allowedTabs = ['pending', 'approved', 'rejected', 'all'];
$statusTab = $_GET['status'] ?? 'pending';
if (!in_array($statusTab, $allowedTabs, true)) {
    $statusTab = 'pending';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['loan_id'], $_POST['decision'])) {
    $loanId   = (int) $_POST['loan_id'];
    $decision = trim((string) $_POST['decision']);
    $reason   = trim((string) ($_POST['decision_reason'] ?? ''));

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
    } else {
        $res = review_loan_application((int) $user['user_id'], $employeeId, $loanId, $decision, $reason);
        if ($res['ok']) {
            set_flash('success', 'Loan #' . $loanId . ' marked as ' . ucfirst($decision) . '.');
            redirect('employee/loans.php?status=' . urlencode($decision));
        }
        set_flash('error', $res['error'] ?? 'Could not review loan.');
    }
    redirect('employee/loans.php?status=' . urlencode($statusTab));
}

$loans = get_loans_for_staff($statusTab);

$pageTitle = 'Loan Applications';
$layoutMode = 'app';
$activePage = 'loans';
$navBadges = get_employee_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="tabs-bar">
    <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'all' => 'All'] as $k => $label): ?>
        <a href="<?= e(url('employee/loans.php?status=' . $k)) ?>"
           class="tab-link <?= $statusTab === $k ? 'is-active' : '' ?>">
            <?= e($label) ?>
            <?php if ($k === 'pending' && $navBadges['loans'] > 0): ?>
                <span class="nav-badge"><?= e((string) $navBadges['loans']) ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Simulated Loan Applications</h2>
        <span class="badge badge-info"><?= e((string) count($loans)) ?> Shown</span>
    </div>
    <div class="card-body">
        <?php if (empty($loans)): ?>
            <div class="empty-state"><p>No loan applications found under this filter.</p></div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Loan #</th>
                            <th>Customer &amp; Account</th>
                            <th>Type &amp; Amount</th>
                            <th>Purpose &amp; Doc</th>
                            <th>Status / Decision</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($loans as $l): ?>
                            <?php
                            $badge = match ($l['status']) {
                                'approved' => 'badge-success',
                                'rejected' => 'badge-error',
                                default    => 'badge-warning',
                            };
                            ?>
                            <tr>
                                <td class="numeric">#<?= e((string) $l['loan_id']) ?></td>
                                <td>
                                    <strong><?= e($l['customer_name']) ?></strong>
                                    <br><small class="text-muted numeric"><?= e($l['account_number']) ?> (Bal: <?= e(format_currency($l['account_balance'])) ?>)</small>
                                </td>
                                <td>
                                    <?= e(ucfirst($l['loan_type'])) ?> (<?= e((string) $l['tenure_months']) ?>m)
                                    <br><strong class="numeric"><?= e(format_currency($l['amount'])) ?></strong>
                                </td>
                                <td>
                                    <?= e($l['purpose']) ?>
                                    <?php if (!empty($l['document_path'])): ?>
                                        <br><a href="<?= e(url('loan_doc.php?loan_id=' . $l['loan_id'])) ?>" target="_blank">View Document</a>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($l['status'] === 'pending'): ?>
                                        <form method="POST" action="<?= e(url('employee/loans.php?status=' . urlencode($statusTab))) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="loan_id" value="<?= e((string) $l['loan_id']) ?>">
                                            <input type="text"
                                                   name="decision_reason"
                                                   class="form-control"
                                                   style="margin-bottom: 0.45rem;"
                                                   placeholder="Required decision reason..."
                                                   maxlength="255"
                                                   required>
                                            <div style="display: flex; gap: 0.4rem;">
                                                <button type="submit" name="decision" value="approved" class="btn btn-success btn-sm">Approve</button>
                                                <button type="submit" name="decision" value="rejected" class="btn btn-danger btn-sm">Reject</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge <?= e($badge) ?>"><?= e(ucfirst($l['status'])) ?></span>
                                        <br><small class="text-muted"><?= e($l['decision_reason'] ?: '—') ?></small>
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
