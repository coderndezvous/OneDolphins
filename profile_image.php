<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/profile_images.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
$stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE id = :id AND role = 'student' LIMIT 1");
$stmt->execute(['id' => (int) $_SESSION['user_id']]);
$name = $stmt->fetchColumn();
if (!validStudentPhotoName($name)) { http_response_code(404); exit; }
$path = studentPhotoDirectory() . '/' . $name;
if (!is_file($path) || !is_readable($path)) { http_response_code(404); exit; }
header('Content-Type: ' . (str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg'));
header('Content-Disposition: inline');
readfile($path);
