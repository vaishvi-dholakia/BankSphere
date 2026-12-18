<?php
/**
 * BankSphere — Employee Operations Dashboard (Role-Guarded)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';

$user = require_role('employee');
$pdo = get_db();

$pendingRequestsCount = (int) $pdo->query('SELECT COUNT(*) FROM account_requests WHERE status = "pending"')->fetchColumn();
$pendingLoansCount    = (int) $pdo->query('SELECT COUNT(*) FROM loan_applications WHERE status = "pending"')->fetchColumn();
$openTicketsCount     = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets WHERE status IN ("open", "in_progress")')->fetchColumn();
$activeAccountsCount  = (int) $pdo->query('SELECT COUNT(*) FROM accounts WHERE status = "active"')->fetchColumn();

$pendingRequests = $pdo->query(
    'SELECT ar.request_id, ar.account_type, ar.ownership_type, ar.purpose, ar.created_at,
            c.full_name AS customer_name, c.kyc_status
     FROM account_requests ar
     INNER JOIN customers c ON c.customer_id = ar.submitted_by_customer_id
     WHERE ar.status = "pending"
     ORDER BY ar.created_at ASC
     LIMIT 5'
)->fetchAll();

$openTickets = $pdo->query(
    'SELECT st.ticket_id, st.subject, st.category, st.status, st.created_at,
            c.full_name AS customer_name
     FROM support_tickets st
     INNER JOIN customers c ON c.customer_id = st.customer_id
     WHERE st.status IN ("open", "in_progress")
     ORDER BY st.created_at DESC
     LIMIT 5'
)->fetchAll();

$pageTitle = 'Employee Dashboard';
$layoutMode = 'app';
$activePage = 'dashboard';
$navBadges = [
    'requests' => $pendingRequestsCount,
    'loans'    => $pendingLoansCount,
    'support'  => $openTicketsCount,
];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-3" style="margin-bottom: 1.25rem;">
    <div class="stat-tile">
        <div class="stat-label">Pending Account Requests</div>
        <div class="stat-value numeric"><?= e((string) $pendingRequestsCount) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">Pending Loan Applications</div>
        <div class="stat-value numeric"><?= e((string) $pendingLoansCount) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">Open Support Tickets</div>
        <div class="stat-value numeric"><?= e((string) $openTicketsCount) ?></div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Pending Account-Opening Queue</h2>
            <a href="<?= e(url('employee/account_requests.php?status=pending')) ?>" class="btn btn-primary btn-sm">
                Review Queue (<?= e((string) $pendingRequestsCount) ?>)
            </a>
        </div>
        <div class="card-body">
            <?php if (empty($pendingRequests)): ?>
                <div class="empty-state">
                    <p>No pending account-opening requests.</p>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Type</th>
                                <th>Ownership</th>
                                <th>KYC</th>
                                <th>Submitted</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pendingRequests as $req): ?>
                                <tr>
                                    <td><?= e($req['customer_name']) ?></td>
                                    <td><?= e(ucfirst($req['account_type'])) ?></td>
                                    <td><?= e(ucfirst($req['ownership_type'])) ?></td>
                                    <td><span class="badge badge-info"><?= e(ucfirst($req['kyc_status'])) ?></span></td>
                                    <td><?= e(format_datetime($req['created_at'])) ?></td>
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
            <h2 class="card-title">Active Support Queue</h2>
            <span class="badge badge-info"><?= e((string) $activeAccountsCount) ?> Active Accounts</span>
        </div>
        <div class="card-body">
            <?php if (empty($openTickets)): ?>
                <div class="empty-state">
                    <p>No open customer support tickets.</p>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Subject</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($openTickets as $ticket): ?>
                                <tr>
                                    <td><?= e($ticket['customer_name']) ?></td>
                                    <td><?= e($ticket['subject']) ?></td>
                                    <td><span class="badge badge-warning"><?= e(ucwords(str_replace('_', ' ', $ticket['status']))) ?></span></td>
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
