<?php
/**
 * BankSphere — Employee Support Tickets Resolution Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/notification_service.php';
require_once __DIR__ . '/../../modules/support_service.php';

$user = require_role('employee');
$pdo = get_db();

$employeeId = (int) ($user['employee_id'] ?? 0);
if ($employeeId <= 0) {
    $empStmt = $pdo->prepare('SELECT employee_id FROM employees WHERE user_id = :uid LIMIT 1');
    $empStmt->execute([':uid' => (int) $user['user_id']]);
    $employeeId = (int) $empStmt->fetchColumn();
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$ticketId     = isset($_GET['ticket_id']) ? (int) $_GET['ticket_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ticket_id'])) {
    $postTicketId = (int) $_POST['ticket_id'];
    $replyMsg     = (string) ($_POST['reply_message'] ?? '');
    $newStatus    = trim((string) ($_POST['new_status'] ?? 'in_progress'));

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
    } else {
        $res = post_ticket_reply((int) $user['user_id'], $postTicketId, $replyMsg, $newStatus, $employeeId);
        if ($res['ok']) {
            set_flash('success', 'Reply sent on ticket #' . $postTicketId . '.');
        } else {
            set_flash('error', $res['error'] ?? 'Could not post reply.');
        }
    }
    redirect('employee/support.php?ticket_id=' . $postTicketId);
}

$tickets = get_tickets_for_staff($statusFilter);
$selectedTicket = $ticketId > 0 ? get_ticket_detail($ticketId) : null;

$pageTitle = 'Support Requests';
$layoutMode = 'app';
$activePage = 'support';
$navBadges = get_employee_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($selectedTicket !== null): ?>
    <div class="card" style="border-color: var(--accent-600);">
        <div class="card-header">
            <h2 class="card-title">Ticket #<?= e((string) $selectedTicket['ticket_id']) ?> &mdash; <?= e($selectedTicket['subject']) ?></h2>
            <a href="<?= e(url('employee/support.php')) ?>" class="btn btn-secondary btn-sm">Close Thread</a>
        </div>
        <div class="card-body">
            <p class="text-muted">
                Customer: <strong><?= e($selectedTicket['customer_name']) ?></strong> (<?= e($selectedTicket['customer_email']) ?>)
                &bull; Status: <strong><?= e(ucwords(str_replace('_', ' ', $selectedTicket['status']))) ?></strong>
            </p>

            <?php foreach ($selectedTicket['messages'] as $m): ?>
                <div class="card" style="margin-bottom: 0.75rem;">
                    <div class="card-body" style="padding: 0.85rem;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.35rem;">
                            <strong><?= e($m['sender_name']) ?> (<?= e(ucfirst($m['sender_role'])) ?>)</strong>
                            <small class="text-muted"><?= e(format_datetime($m['created_at'])) ?></small>
                        </div>
                        <p style="margin: 0;"><?= nl2br(e($m['message'])) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>

            <form method="POST" action="<?= e(url('employee/support.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="ticket_id" value="<?= e((string) $selectedTicket['ticket_id']) ?>">
                <div class="form-group">
                    <label class="form-label" for="empReply">Official Staff Response</label>
                    <textarea id="empReply" name="reply_message" rows="3" class="form-control" required></textarea>
                </div>
                <div class="form-group" style="max-width: 240px;">
                    <label class="form-label" for="empTicketStatus">Update Status</label>
                    <select id="empTicketStatus" name="new_status" class="form-control">
                        <option value="in_progress" <?= $selectedTicket['status'] === 'in_progress' ? 'selected' : '' ?>>In Progress</option>
                        <option value="resolved" <?= $selectedTicket['status'] === 'resolved' ? 'selected' : '' ?>>Resolved</option>
                        <option value="closed" <?= $selectedTicket['status'] === 'closed' ? 'selected' : '' ?>>Closed</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary">Send Response &amp; Update</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<div class="tabs-bar">
    <?php foreach (['' => 'All', 'open' => 'Open', 'in_progress' => 'In Progress', 'resolved' => 'Resolved', 'closed' => 'Closed'] as $k => $label): ?>
        <a href="<?= e(url('employee/support.php' . ($k !== '' ? '?status=' . $k : ''))) ?>"
           class="tab-link <?= $statusFilter === $k ? 'is-active' : '' ?>">
            <?= e($label) ?>
        </a>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Customer Support Queue</h2>
        <span class="badge badge-info"><?= e((string) count($tickets)) ?> Tickets</span>
    </div>
    <div class="card-body">
        <?php if (empty($tickets)): ?>
            <div class="empty-state"><p>No support tickets found under this filter.</p></div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Customer</th>
                            <th>Subject</th>
                            <th>Status</th>
                            <th>Updated</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tickets as $t): ?>
                            <?php
                            $badge = match ($t['status']) {
                                'resolved', 'closed' => 'badge-success',
                                'in_progress'        => 'badge-info',
                                default              => 'badge-warning',
                            };
                            ?>
                            <tr>
                                <td class="numeric">#<?= e((string) $t['ticket_id']) ?></td>
                                <td><?= e($t['customer_name']) ?></td>
                                <td>
                                    <strong><?= e($t['subject']) ?></strong>
                                    <br><small class="text-muted"><?= e(ucfirst($t['category'])) ?></small>
                                </td>
                                <td><span class="badge <?= e($badge) ?>"><?= e(ucwords(str_replace('_', ' ', $t['status']))) ?></span></td>
                                <td><?= e(format_datetime($t['updated_at'])) ?></td>
                                <td>
                                    <a href="<?= e(url('employee/support.php?ticket_id=' . $t['ticket_id'])) ?>" class="btn btn-primary btn-sm">Respond</a>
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
