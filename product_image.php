<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION["user_id"])) { http_response_code(404); exit; }
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/product_images.php";
$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
if (!$id) { http_response_code(404); exit; }
$stmt = $pdo->prepare("SELECT u.id, u.role, ar.role AS admin_role FROM users u
    LEFT JOIN admin_roles ar ON ar.user_id = u.id WHERE u.id = :id LIMIT 1");
$stmt->execute(["id" => (int)$_SESSION["user_id"]]);
$viewer = $stmt->fetch();
$stmt = $pdo->prepare("SELECT id, seller_id, category, image, status, archived_at FROM marketplace_products WHERE id = :id");
$stmt->execute(["id" => $id]);
$product = $stmt->fetch();
$allowed = $viewer && $product && (
    ($viewer["role"] === "admin" && $viewer["admin_role"] === "super_admin") ||
    ($viewer["role"] === "student" && (
        ((int)$viewer["id"] === (int)$product["seller_id"] && $product["category"] === "Preloved Items") ||
        ($product["status"] === "approved" && $product["archived_at"] === null)
    ))
);
if (!$allowed || !validProductImageName($product["image"])) { http_response_code(404); exit; }
$path = productImageDirectory() . "/" . $product["image"];
$stream = is_file($path) ? @fopen($path, "rb") : false;
if (!$stream) { http_response_code(404); exit; }
session_write_close();
header("Content-Type: " . (substr($product["image"], -4) === ".png" ? "image/png" : "image/jpeg"));
header("X-Content-Type-Options: nosniff");
header("Cache-Control: private, no-store");
fpassthru($stream);
fclose($stream);
