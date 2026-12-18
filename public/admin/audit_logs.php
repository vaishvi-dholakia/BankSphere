<?php
/**
 * BankSphere — Admin Immutable Audit Logs Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';

$user = require_role('admin');
$pdo = get_db();

$search = trim((string) ($_GET['q'] ?? ''));
$logs = get_audit_logs($search, 150);

$pageTitle = 'Audit Logs';
$layoutMode = 'app';
$activePage = 'audit_logs';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Append-Only Audit Trail</h2>
        <span class="badge badge-info"><?= e((string) count($logs)) ?> Entries</span>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(url('admin/audit_logs.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label class="form-label" for="auditQ">Search Action, Actor Email, or Details</label>
                <input type="text" id="auditQ" name="q" class="form-control" value="<?= e($search) ?>" placeholder="e.g. APPROVE, rahul@example.com">
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
            <a href="<?= e(url('admin/audit_logs.php')) ?>" class="btn btn-secondary">Reset</a>
        </form>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Actor</th>
                        <th>Action</th>
                        <th>Target</th>
                        <th>Details</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <tr>
                            <td><?= e(format_datetime($log['created_at'])) ?></td>
                            <td>
                                <?= e($log['actor_email']) ?>
                                <br><small class="text-muted"><?= e(ucfirst($log['actor_role'])) ?></small>
                            </td>
                            <td><code><?= e($log['action']) ?></code></td>
                            <td class="numeric"><?= e($log['target_type']) ?> <?= $log['target_id'] !== null ? '#' . e((string) $log['target_id']) : '' ?></td>
                            <td><?= e($log['details'] ?? '—') ?></td>
                            <td class="numeric"><?= e($log['ip_address'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
