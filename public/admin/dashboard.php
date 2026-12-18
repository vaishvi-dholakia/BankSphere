<?php
/**
 * BankSphere — Administrator Oversight Dashboard (Role-Guarded)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';

$user = require_role('admin');
$pdo = get_db();

$totalCustomers      = (int) $pdo->query('SELECT COUNT(*) FROM customers')->fetchColumn();
$totalStaff          = (int) $pdo->query('SELECT COUNT(*) FROM employees')->fetchColumn();
$totalSimDeposits    = (float) $pdo->query('SELECT COALESCE(SUM(balance), 0) FROM accounts WHERE status != "closed"')->fetchColumn();
$totalCompletedTx    = (int) $pdo->query('SELECT COUNT(*) FROM transactions WHERE status = "completed"')->fetchColumn();
$openFlagsCount      = (int) $pdo->query('SELECT COUNT(*) FROM suspicious_activity_flags WHERE status = "open"')->fetchColumn();

$openFlags = $pdo->query(
    'SELECT f.flag_id, f.rule_triggered, f.severity, f.created_at,
            a.account_number, t.reference_no, t.amount
     FROM suspicious_activity_flags f
     INNER JOIN accounts a ON a.account_id = f.account_id
     INNER JOIN transactions t ON t.transaction_id = f.transaction_id
     WHERE f.status = "open"
     ORDER BY f.created_at DESC
     LIMIT 5'
)->fetchAll();

$recentAudits = $pdo->query(
    'SELECT al.action, al.target_type, al.target_id, al.details, al.created_at,
            u.email AS actor_email
     FROM audit_logs al
     INNER JOIN users u ON u.user_id = al.actor_user_id
     ORDER BY al.created_at DESC, al.log_id DESC
     LIMIT 6'
)->fetchAll();

$pageTitle = 'Admin Dashboard';
$layoutMode = 'app';
$activePage = 'dashboard';
$navBadges = ['flags' => $openFlagsCount];

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-3" style="margin-bottom: 1.25rem;">
    <div class="stat-tile">
        <div class="stat-label">Simulated Deposits Held</div>
        <div class="stat-value numeric"><?= e(format_currency($totalSimDeposits)) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">Registered Customers / Staff</div>
        <div class="stat-value numeric"><?= e((string) $totalCustomers) ?> / <?= e((string) $totalStaff) ?></div>
    </div>
    <div class="stat-tile">
        <div class="stat-label">Open Activity Flags</div>
        <div class="stat-value numeric"><?= e((string) $openFlagsCount) ?></div>
    </div>
</div>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Open Suspicious-Activity Flags</h2>
            <span class="badge <?= $openFlagsCount > 0 ? 'badge-warning' : 'badge-success' ?>">
                <?= e((string) $openFlagsCount) ?> Open
            </span>
        </div>
        <div class="card-body">
            <?php if (empty($openFlags)): ?>
                <div class="empty-state">
                    <p>No open suspicious-activity alerts.</p>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Account</th>
                                <th>Amount</th>
                                <th>Rule</th>
                                <th>Severity</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($openFlags as $flag): ?>
                                <tr>
                                    <td class="numeric"><?= e($flag['account_number']) ?></td>
                                    <td class="numeric"><?= e(format_currency($flag['amount'])) ?></td>
                                    <td><?= e($flag['rule_triggered']) ?></td>
                                    <td>
                                        <span class="badge <?= $flag['severity'] === 'high' ? 'badge-error' : 'badge-warning' ?>">
                                            <?= e(ucfirst($flag['severity'])) ?>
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
            <h2 class="card-title">Recent Audit Logs</h2>
            <span class="badge badge-info"><?= e((string) $totalCompletedTx) ?> Completed Tx</span>
        </div>
        <div class="card-body">
            <?php if (empty($recentAudits)): ?>
                <div class="empty-state">
                    <p>No audit log entries recorded yet.</p>
                </div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Actor</th>
                                <th>Action</th>
                                <th>Time</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentAudits as $log): ?>
                                <tr>
                                    <td><?= e($log['actor_email']) ?></td>
                                    <td><code><?= e($log['action']) ?></code></td>
                                    <td><?= e(format_datetime($log['created_at'])) ?></td>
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
