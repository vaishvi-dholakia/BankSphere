<?php
/**
 * BankSphere — Audit Logging Service
 *
 * Records append-only accountability events in the `audit_logs` table.
 */

declare(strict_types=1);

/**
 * Resolves the client IP address for audit trail metadata.
 */
function get_client_ip(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    return substr((string) $ip, 0, 45);
}

/**
 * Inserts an immutable audit log record.
 *
 * Failures are logged via error_log() rather than breaking user-facing flows
 * unless called inside a strict financial transaction.
 */
function log_audit_event(
    PDO $pdo,
    int $actorUserId,
    string $action,
    string $targetType,
    string|int|null $targetId = null,
    ?string $details = null
): void {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (actor_user_id, action, target_type, target_id, details, ip_address)
             VALUES (:actor_user_id, :action, :target_type, :target_id, :details, :ip_address)'
        );
        $stmt->execute([
            ':actor_user_id' => $actorUserId,
            ':action'        => substr($action, 0, 100),
            ':target_type'   => substr($targetType, 0, 50),
            ':target_id'     => $targetId !== null ? substr((string) $targetId, 0, 50) : null,
            ':details'       => $details,
            ':ip_address'    => get_client_ip(),
        ]);
    } catch (Throwable $e) {
        error_log('BankSphere audit log failed: ' . $e->getMessage());
    }
}
