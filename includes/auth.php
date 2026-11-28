<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (!isset($_SESSION['user_id'])) {
    header('Location: /OneDolphins/login.php');
    exit;
}
require_once __DIR__ . '/../config/database.php';
$studentAuthStmt = $pdo->prepare('SELECT role FROM users WHERE id = :id LIMIT 1');
$studentAuthStmt->execute(['id' => $_SESSION['user_id']]);
$authenticatedStudentRole = $studentAuthStmt->fetchColumn();
if ($authenticatedStudentRole === false) {
    $_SESSION = [];
    session_destroy();
    header('Location: /OneDolphins/login.php');
    exit;
}
$_SESSION['user_role'] = $authenticatedStudentRole;
if ($authenticatedStudentRole !== 'student') {
    http_response_code(403);
    exit('Access denied. Student account required.');
}
