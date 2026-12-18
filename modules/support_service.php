<?php
/**
 * BankSphere — Customer Support Tickets & Multi-Turn Conversation Service
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit_service.php';
require_once __DIR__ . '/notification_service.php';

/**
 * Creates a new support ticket and its initial message atomically.
 *
 * @param array{subject: string, category: string, message: string} $input
 * @return array{ok: bool, errors: array<string, string>, ticket_id: ?int}
 */
function create_support_ticket(int $actorUserId, int $customerId, array $input): array
{
    $subject  = trim((string) ($input['subject'] ?? ''));
    $category = trim((string) ($input['category'] ?? 'other'));
    $message  = trim((string) ($input['message'] ?? ''));
    $errors   = [];

    if ($subject === '' || mb_strlen($subject) < 5 || mb_strlen($subject) > 150) {
        $errors['subject'] = 'Subject must be between 5 and 150 characters.';
    }
    if (!in_array($category, ['account', 'transaction', 'loan', 'technical', 'other'], true)) {
        $errors['category'] = 'Please select a valid category.';
    }
    if ($message === '' || mb_strlen($message) < 10) {
        $errors['message'] = 'Please describe your issue in at least 10 characters.';
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'ticket_id' => null];
    }

    $pdo = get_db();
    try {
        $pdo->beginTransaction();

        $tStmt = $pdo->prepare(
            'INSERT INTO support_tickets (customer_id, subject, category, status)
             VALUES (:cid, :subject, :category, "open")'
        );
        $tStmt->execute([
            ':cid'      => $customerId,
            ':subject'  => $subject,
            ':category' => $category,
        ]);
        $ticketId = (int) $pdo->lastInsertId();

        $mStmt = $pdo->prepare(
            'INSERT INTO support_ticket_messages (ticket_id, sender_user_id, message)
             VALUES (:tid, :uid, :msg)'
        );
        $mStmt->execute([
            ':tid' => $ticketId,
            ':uid' => $actorUserId,
            ':msg' => $message,
        ]);

        log_audit_event($pdo, $actorUserId, 'CREATE_SUPPORT_TICKET', 'support_ticket', $ticketId, 'Opened ticket: ' . $subject);

        $pdo->commit();
        return ['ok' => true, 'errors' => [], 'ticket_id' => $ticketId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere create support ticket failed: ' . $e->getMessage());
        return ['ok' => false, 'errors' => ['general' => 'Unable to submit support ticket right now.'], 'ticket_id' => null];
    }
}

/**
 * Lists support tickets owned by a customer.
 *
 * @return array<int, array<string, mixed>>
 */
function get_customer_tickets(int $customerId): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT st.*, e.full_name AS assigned_employee_name
         FROM support_tickets st
         LEFT JOIN employees e ON e.employee_id = st.assigned_employee_id
         WHERE st.customer_id = :cid
         ORDER BY st.updated_at DESC, st.ticket_id DESC'
    );
    $stmt->execute([':cid' => $customerId]);
    return $stmt->fetchAll();
}

/**
 * Lists support tickets for Employee resolution.
 *
 * @return array<int, array<string, mixed>>
 */
function get_tickets_for_staff(string $statusFilter = ''): array
{
    $pdo = get_db();
    $sql = 'SELECT st.*, c.full_name AS customer_name, u.email AS customer_email,
                   e.full_name AS assigned_employee_name
            FROM support_tickets st
            INNER JOIN customers c ON c.customer_id = st.customer_id
            INNER JOIN users u ON u.user_id = c.user_id
            LEFT JOIN employees e ON e.employee_id = st.assigned_employee_id
            WHERE 1=1';
    $params = [];

    if (in_array($statusFilter, ['open', 'in_progress', 'resolved', 'closed'], true)) {
        $sql .= ' AND st.status = :status';
        $params[':status'] = $statusFilter;
    }

    $sql .= ' ORDER BY FIELD(st.status, "open", "in_progress", "resolved", "closed"), st.updated_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Loads a ticket header and all conversation messages.
 */
function get_ticket_detail(int $ticketId): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT st.*, c.user_id AS customer_user_id, c.full_name AS customer_name, u.email AS customer_email
         FROM support_tickets st
         INNER JOIN customers c ON c.customer_id = st.customer_id
         INNER JOIN users u ON u.user_id = c.user_id
         WHERE st.ticket_id = :tid
         LIMIT 1'
    );
    $stmt->execute([':tid' => $ticketId]);
    $ticket = $stmt->fetch();
    if (!$ticket) {
        return null;
    }

    $msgStmt = $pdo->prepare(
        'SELECT m.*, u.role AS sender_role,
                COALESCE(c.full_name, e.full_name, u.email) AS sender_name
         FROM support_ticket_messages m
         INNER JOIN users u ON u.user_id = m.sender_user_id
         LEFT JOIN customers c ON c.user_id = u.user_id
         LEFT JOIN employees e ON e.user_id = u.user_id
         WHERE m.ticket_id = :tid
         ORDER BY m.created_at ASC, m.message_id ASC'
    );
    $msgStmt->execute([':tid' => $ticketId]);
    $ticket['messages'] = $msgStmt->fetchAll();

    return $ticket;
}

/**
 * Posts a reply on a support ticket (customer or employee) and optionally updates status.
 *
 * @return array{ok: bool, error: ?string}
 */
function post_ticket_reply(
    int $actorUserId,
    int $ticketId,
    string $message,
    ?string $newStatus = null,
    ?int $employeeId = null
): array {
    $msg = trim($message);
    if ($msg === '' || mb_strlen($msg) < 2) {
        return ['ok' => false, 'error' => 'Reply message cannot be empty.'];
    }

    $pdo = get_db();
    try {
        $pdo->beginTransaction();

        $tStmt = $pdo->prepare(
            'SELECT st.ticket_id, st.subject, st.status, c.user_id AS customer_user_id
             FROM support_tickets st
             INNER JOIN customers c ON c.customer_id = st.customer_id
             WHERE st.ticket_id = :tid
             FOR UPDATE'
        );
        $tStmt->execute([':tid' => $ticketId]);
        $ticket = $tStmt->fetch();

        if (!$ticket) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Support ticket not found.'];
        }

        $mStmt = $pdo->prepare(
            'INSERT INTO support_ticket_messages (ticket_id, sender_user_id, message)
             VALUES (:tid, :uid, :msg)'
        );
        $mStmt->execute([
            ':tid' => $ticketId,
            ':uid' => $actorUserId,
            ':msg' => $msg,
        ]);

        if ($employeeId !== null) {
            $targetStatus = in_array($newStatus, ['open', 'in_progress', 'resolved', 'closed'], true)
                ? $newStatus
                : ($ticket['status'] === 'open' ? 'in_progress' : $ticket['status']);

            $upd = $pdo->prepare(
                'UPDATE support_tickets
                 SET status = :status, assigned_employee_id = :eid
                 WHERE ticket_id = :tid'
            );
            $upd->execute([
                ':status' => $targetStatus,
                ':eid'    => $employeeId,
                ':tid'    => $ticketId,
            ]);

            create_notification(
                $pdo,
                (int) $ticket['customer_user_id'],
                'Support Ticket Updated',
                sprintf('Bank staff replied to ticket #%d ("%s"). Status: %s.', $ticketId, $ticket['subject'], ucwords(str_replace('_', ' ', $targetStatus))),
                'support',
                'support_ticket',
                $ticketId
            );

            log_audit_event($pdo, $actorUserId, 'REPLY_SUPPORT_TICKET', 'support_ticket', $ticketId, 'Staff replied; status=' . $targetStatus);
        } else {
            $upd = $pdo->prepare('UPDATE support_tickets SET updated_at = NOW() WHERE ticket_id = :tid');
            $upd->execute([':tid' => $ticketId]);
        }

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere ticket reply failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to post reply right now.'];
    }
}
