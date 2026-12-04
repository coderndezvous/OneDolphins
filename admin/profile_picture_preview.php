<?php
require_once __DIR__ . '/auth.php';
requireAdminRole(['super_admin']);
require_once __DIR__ . '/../includes/profile_images.php';
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
$id = filter_var($_GET['student_id'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$token = $_GET['token'] ?? null;
if (!$id || !is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) { http_response_code(404); exit; }
$q = $pdo->prepare("SELECT r.photo_filename FROM profile_picture_requests r JOIN users u ON u.id=r.student_id AND u.role='student' WHERE r.student_id=? AND r.request_token=? AND r.status='pending'");
$q->execute([$id, $token]); $name = $q->fetchColumn();
if (!validStudentPhotoName($name)) { http_response_code(404); exit; }
$path = studentPhotoDirectory().'/'.$name;
if (!is_file($path) || !is_readable($path)) { http_response_code(404); exit; }
header('Content-Type: '.(str_ends_with($name,'.png') ? 'image/png' : 'image/jpeg'));
header('Content-Disposition: inline');
readfile($path);
