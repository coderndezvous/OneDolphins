<?php

function writeAudit(
    PDO $pdo,
    ?int $adminId,
    string $action,
    string $entityType,
    ?int $entityId,
    array $details = []
): void {

    $stmt = $pdo->prepare(
        "INSERT INTO audit_logs
            (admin_id, action, entity_type, entity_id, details)
         VALUES
            (:admin_id, :action, :entity_type,
             :entity_id, :details)"
    );

    $stmt->execute([
        "admin_id" => $adminId,
        "action" => $action,
        "entity_type" => $entityType,
        "entity_id" => $entityId,
        "details" => json_encode(
            $details,
            JSON_THROW_ON_ERROR
        )
    ]);
}
