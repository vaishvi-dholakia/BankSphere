<?php
/**
 * BankSphere — Admin Suspicious Activity Monitoring Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';

$user = require_role('admin');
$pdo = get_db();

$allowedTabs = ['open', 'reviewed', 'dismissed', 'all'];
$statusTab = $_GET['status'] ?? 'open';
if (!in_array($statusTab, $allowedTabs, true)) {
    $statusTab = 'open';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['flag_id'], $_POST['new_status'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token.');
    } else {
        $res = review_suspicious_flag(
            (int) $user['user_id'],
            (int) $_POST['flag_id'],
            trim((string) $_POST['new_status']),
            trim((string) ($_POST['notes'] ?? ''))
        );
        if ($res['ok']) {
            set_flash('success', 'Activity flag updated.');
        } else {
            set_flash('error', $res['error'] ?? 'Could not update flag.');
        }
    }
    redirect('admin/monitoring.php?status=' . urlencode($statusTab));
}

$flags = get_suspicious_flags($statusTab);

$pageTitle = 'Activity Monitoring';
$layoutMode = 'app';
$activePage = 'monitoring';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="tabs-bar">
    <?php foreach (['open' => 'Open Alerts', 'reviewed' => 'Reviewed', 'dismissed' => 'Dismissed', 'all' => 'All Flags'] as $k => $label): ?>
        <a href="<?= e(url('admin/monitoring.php?status=' . $k)) ?>"
           class="tab-link <?= $statusTab === $k ? 'is-active' : '' ?>">
            <?= e($label) ?>
            <?php if ($k === 'open' && $navBadges['flags'] > 0): ?>
                <span class="nav-badge"><?= e((string) $navBadges['flags']) ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Rule-Based Suspicious Activity Flags</h2>
        <span class="badge badge-info"><?= e((string) count($flags)) ?> Shown</span>
    </div>
    <div class="card-body">
        <?php if (empty($flags)): ?>
            <div class="empty-state"><p>No suspicious-activity flags under this filter.</p></div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Flag #</th>
                            <th>Account &amp; Tx</th>
                            <th>Rule &amp; Severity</th>
                            <th>Status / Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($flags as $f): ?>
                            <tr>
                                <td class="numeric">#<?= e((string) $f['flag_id']) ?></td>
                                <td>
                                    <strong class="numeric"><?= e($f['account_number']) ?></strong>
                                    <br><small class="text-muted numeric"><?= e($f['reference_no']) ?> &bull; <?= e(format_currency($f['amount'])) ?></small>
                                </td>
                                <td>
                                    <?= e($f['rule_triggered']) ?>
                                    <br><span class="badge <?= $f['severity'] === 'high' ? 'badge-error' : 'badge-warning' ?>"><?= e(ucfirst($f['severity'])) ?></span>
                                </td>
                                <td>
                                    <?php if ($f['status'] === 'open'): ?>
                                        <form method="POST" action="<?= e(url('admin/monitoring.php?status=' . urlencode($statusTab))) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="flag_id" value="<?= e((string) $f['flag_id']) ?>">
                                            <input type="text" name="notes" class="form-control" style="margin-bottom: 0.45rem;" placeholder="Review note..." maxlength="255" required>
                                            <div style="display: flex; gap: 0.4rem;">
                                                <button type="submit" name="new_status" value="reviewed" class="btn btn-primary btn-sm">Mark Reviewed</button>
                                                <button type="submit" name="new_status" value="dismissed" class="btn btn-secondary btn-sm">Dismiss</button>
                                            </div>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge badge-success"><?= e(ucfirst($f['status'])) ?></span>
                                        <br><small class="text-muted"><?= e($f['notes'] ?: '—') ?></small>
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
