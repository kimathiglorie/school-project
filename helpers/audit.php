<?php
/**
 * KINORU DIMIS — Audit Trail Helpers
 * Logs all data-change events to audit_logs and activity_logs.
 */

declare(strict_types=1);

/**
 * Log a data-change audit event (INSERT / UPDATE / DELETE / VIEW).
 */
function auditLog(
    string  $action,
    string  $tableName,
    int     $recordId,
    ?array  $oldValue = null,
    ?array  $newValue = null
): void {
    try {
        getDB()->prepare("
            INSERT INTO audit_logs
                (user_id, action, table_name, record_id, old_value, new_value, ip_address, user_agent)
            VALUES
                (:uid, :action, :tbl, :rec, :old, :new, :ip, :ua)
        ")->execute([
            ':uid'    => currentUserId() ?: null,
            ':action' => strtoupper($action),
            ':tbl'    => $tableName,
            ':rec'    => $recordId,
            ':old'    => $oldValue !== null ? json_encode($oldValue, JSON_UNESCAPED_UNICODE) : null,
            ':new'    => $newValue !== null ? json_encode($newValue, JSON_UNESCAPED_UNICODE) : null,
            ':ip'     => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            ':ua'     => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
        ]);
    } catch (PDOException) {
        // Never let audit failure break the main operation
    }
}

/**
 * Log a human-readable workflow activity event.
 */
function activityLog(
    string  $activity,
    string  $module,
    ?string $referenceTable = null,
    ?int    $referenceId    = null
): void {
    try {
        getDB()->prepare("
            INSERT INTO activity_logs
                (user_id, activity, module, reference_table, reference_id, ip_address)
            VALUES
                (:uid, :activity, :module, :ref_tbl, :ref_id, :ip)
        ")->execute([
            ':uid'      => currentUserId() ?: null,
            ':activity' => mb_substr($activity, 0, 200),
            ':module'   => $module,
            ':ref_tbl'  => $referenceTable,
            ':ref_id'   => $referenceId,
            ':ip'       => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
        ]);
    } catch (PDOException) {
        // Fail silently
    }
}

/**
 * Fetch audit log entries for a specific record.
 */
function getAuditHistory(string $tableName, int $recordId, int $limit = 50): array {
    $stmt = getDB()->prepare("
        SELECT al.*, CONCAT(s.first_name,' ',s.last_name) AS staff_name, u.username
        FROM audit_logs al
        LEFT JOIN users u ON u.id = al.user_id
        LEFT JOIN staff s ON s.id = u.staff_id
        WHERE al.table_name = :tbl AND al.record_id = :rec
        ORDER BY al.created_at DESC
        LIMIT :lim
    ");
    $stmt->bindValue(':tbl', $tableName);
    $stmt->bindValue(':rec', $recordId, PDO::PARAM_INT);
    $stmt->bindValue(':lim', $limit,    PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}
