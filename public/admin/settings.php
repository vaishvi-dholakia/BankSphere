<?php
/**
 * BankSphere — Admin System Settings & Limits Configuration Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';

$user = require_role('admin');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
    } else {
        $res = update_system_settings((int) $user['user_id'], $_POST['settings'] ?? []);
        if ($res['ok']) {
            set_flash('success', 'System limits and monitoring thresholds updated.');
        } else {
            set_flash('error', $res['error'] ?? 'Could not update settings.');
        }
    }
    redirect('admin/settings.php');
}

$settings = get_all_system_settings();

$pageTitle = 'System Settings';
$layoutMode = 'app';
$activePage = 'settings';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Configurable Banking Limits &amp; Monitoring Rules</h2>
        <span class="badge badge-info">Admin Only</span>
    </div>
    <div class="card-body">
        <form method="POST" action="<?= e(url('admin/settings.php')) ?>">
            <?= csrf_field() ?>

            <div class="table-wrapper" style="margin-bottom: 1.25rem;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Setting Key</th>
                            <th>Description</th>
                            <th>Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($settings as $s): ?>
                            <tr>
                                <td><code><?= e($s['setting_key']) ?></code></td>
                                <td class="text-muted"><?= e($s['description'] ?? '') ?></td>
                                <td style="max-width: 200px;">
                                    <input type="number"
                                           step="<?= $s['setting_key'] === 'rapid_tx_count_threshold' ? '1' : '0.01' ?>"
                                           min="1"
                                           name="settings[<?= e($s['setting_key']) ?>]"
                                           class="form-control numeric"
                                           value="<?= e($s['setting_value']) ?>"
                                           required>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary">Save System Settings</button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
