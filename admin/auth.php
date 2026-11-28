<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/permissions.php";

if (!isset($_SESSION["user_id"])) {
    header("Location: /OneDolphins/admin/login.php");
    exit;
}

// Always load permissions from the database.
// Do not trust a role sent through a form or URL.

$stmt = $pdo->prepare(
    "SELECT
        u.id,
        u.first_name,
        u.last_name,
        u.role AS account_role,
        ar.role AS admin_role
     FROM users u
     LEFT JOIN admin_roles ar
        ON ar.user_id = u.id
     WHERE u.id = :id
     LIMIT 1"
);

$stmt->execute([
    "id" => $_SESSION["user_id"]
]);

$admin = $stmt->fetch();

if (!$admin) {
    $_SESSION = [];
    session_destroy();

    header("Location: /OneDolphins/admin/login.php");
    exit;
}

if (
    $admin["account_role"] !== "admin" ||
    !in_array($admin["admin_role"], ["super_admin", "event_admin", "announcement_admin"], true)
) {
    http_response_code(403);
    exit("Access denied. Administrator role required.");
}

$adminRole = $admin["admin_role"];
$_SESSION["user_role"] = "admin";
