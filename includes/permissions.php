<?php

function requireAdminRole(array $allowedRoles): void
{
    global $adminRole;

    if (!in_array($adminRole, $allowedRoles, true)) {
        http_response_code(403);
        exit("Access denied. Insufficient permissions.");
    }
}

function canManageEvent(
    PDO $pdo,
    int $adminId,
    string $adminRole,
    int $eventId
): bool {
    if ($adminRole === "super_admin") {
        return true;
    }

    if ($adminRole !== "event_admin") {
        return false;
    }

    $stmt = $pdo->prepare(
        "SELECT 1
         FROM event_admin_assignments
         WHERE event_id = :event_id
           AND admin_id = :admin_id
         LIMIT 1"
    );

    $stmt->execute([
        "event_id" => $eventId,
        "admin_id" => $adminId
    ]);

    return (bool)$stmt->fetchColumn();
}
