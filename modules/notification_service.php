<?php
/**
 * BankSphere — Notification & Sidebar Badge Helpers
 */

declare(strict_types=1);

/**
 * Inserts an in-app notification for a single user.
 */
function create_notification(
    PDO $pdo,
    int $userId,
    string $title,
    string $message,
    string $type = 'account',
    ?string $entityType = null,
    ?int $entityId = null
): void {
    $allowedTypes = ['transaction', 'account', 'loan', 'support', 'security', 'system'];
    if (!in_array($type, $allowedTypes, true)) {
        $type = 'system';
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, title, message, type, related_entity_type, related_entity_id)
         VALUES (:user_id, :title, :message, :type, :entity_type, :entity_id)'
    );
    $stmt->execute([
        ':user_id'     => $userId,
        ':title'       => mb_substr($title, 0, 120),
        ':message'     => mb_substr($message, 0, 500),
        ':type'        => $type,
        ':entity_type' => $entityType !== null ? mb_substr($entityType, 0, 50) : null,
        ':entity_id'   => $entityId,
    ]);
}

/**
 * Returns unread notification badge counts for a customer sidebar.
 *
 * @return array{notifications: int}
 */
function get_customer_nav_badges(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND is_read = 0');
    $stmt->execute([':user_id' => $userId]);
    return ['notifications' => (int) $stmt->fetchColumn()];
}

/**
 * Returns pending queue badge counts for an employee sidebar.
 *
 * @return array{requests: int, loans: int, support: int}
 */
function get_employee_nav_badges(PDO $pdo): array
{
    $requests = (int) $pdo->query('SELECT COUNT(*) FROM account_requests WHERE status = "pending"')->fetchColumn();
    $loans    = (int) $pdo->query('SELECT COUNT(*) FROM loan_applications WHERE status = "pending"')->fetchColumn();
    $support  = (int) $pdo->query('SELECT COUNT(*) FROM support_tickets WHERE status IN ("open", "in_progress")')->fetchColumn();

    return [
        'requests' => $requests,
        'loans'    => $loans,
        'support'  => $support,
    ];
}

/**
 * Fetches recent notifications for a user.
 *
 * @return array<int, array<string, mixed>>
 */
function get_user_notifications(PDO $pdo, int $userId, int $limit = 50): array
{
    $stmt = $pdo->prepare(
        'SELECT notification_id, title, message, type, is_read, created_at
         FROM notifications
         WHERE user_id = :user_id
         ORDER BY is_read ASC, created_at DESC, notification_id DESC
         LIMIT ' . max(1, min(200, $limit))
    );
    $stmt->execute([':user_id' => $userId]);
    return $stmt->fetchAll();
}

/**
 * Marks a single notification as read for its owner.
 */
function mark_notification_read(PDO $pdo, int $userId, int $notificationId): void
{
    $stmt = $pdo->prepare(
        'UPDATE notifications SET is_read = 1 WHERE notification_id = :nid AND user_id = :uid'
    );
    $stmt->execute([':nid' => $notificationId, ':uid' => $userId]);
}

/**
 * Marks all unread notifications as read for a user.
 */
function mark_all_notifications_read(PDO $pdo, int $userId): void
{
    $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :uid AND is_read = 0');
    $stmt->execute([':uid' => $userId]);
}
