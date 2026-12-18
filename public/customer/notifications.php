<?php
/**
 * BankSphere — Customer Notifications Center
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/notification_service.php';

$user = require_role('customer');
$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token.');
    } elseif (isset($_POST['mark_all_read'])) {
        mark_all_notifications_read($pdo, (int) $user['user_id']);
        set_flash('success', 'All notifications marked as read.');
    } elseif (isset($_POST['notification_id'])) {
        mark_notification_read($pdo, (int) $user['user_id'], (int) $_POST['notification_id']);
        set_flash('info', 'Notification marked as read.');
    }
    redirect('customer/notifications.php');
}

$notifications = get_user_notifications($pdo, (int) $user['user_id'], 60);
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

$pageTitle = 'Notifications';
$layoutMode = 'app';
$activePage = 'notifications';

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">In-App Notifications</h2>
        <?php if ($navBadges['notifications'] > 0): ?>
            <form method="POST" action="<?= e(url('customer/notifications.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="mark_all_read" value="1">
                <button type="submit" class="btn btn-secondary btn-sm">Mark All as Read (<?= e((string) $navBadges['notifications']) ?>)</button>
            </form>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (empty($notifications)): ?>
            <div class="empty-state">
                <p>No notifications yet.</p>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Status</th>
                            <th>Title &amp; Message</th>
                            <th>Type</th>
                            <th>Time</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notifications as $n): ?>
                            <tr>
                                <td>
                                    <span class="badge <?= (int) $n['is_read'] ? 'badge-info' : 'badge-warning' ?>">
                                        <?= (int) $n['is_read'] ? 'Read' : 'Unread' ?>
                                    </span>
                                </td>
                                <td>
                                    <strong><?= e($n['title']) ?></strong>
                                    <br><span class="text-muted"><?= e($n['message']) ?></span>
                                </td>
                                <td><?= e(ucfirst($n['type'])) ?></td>
                                <td><?= e(format_datetime($n['created_at'])) ?></td>
                                <td>
                                    <?php if (!(int) $n['is_read']): ?>
                                        <form method="POST" action="<?= e(url('customer/notifications.php')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="notification_id" value="<?= e((string) $n['notification_id']) ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm">Mark Read</button>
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
