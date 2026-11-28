<?php
session_start();
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: register.php');
    exit;
}
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/email_verification.php';
function verificationResponse(bool $ok, string $message, array $extra = [], int $status = 200): void {
    http_response_code($status);
    echo json_encode(['ok' => $ok, 'message' => $message] + $extra, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if (isset($_SESSION['user_id'])) {
    verificationResponse(false, 'Log out before registering a new account.', [], 403);
}
if (!hash_equals(evCsrf(), evPost('csrf_token'))) {
    verificationResponse(false, 'Your session has changed. Refresh the page and try again.', [], 403);
}
$email = evEmail(evPost('email'));
// The server independently checks the requested account category on every call.
$type = evPost('account_type');
if (!evAdminValidEmail($email, $type)) {
    verificationResponse(false, evAdminEmailError($type));
}
try {
    $action = evPost('action');
    $context = evContext(true);
    if ($action === 'send') {
        if ($context && $context['email'] === $email && evVerified(evRow($pdo, $email), $context)) {
            verificationResponse(true, 'Email verified. You can now submit your application.', ['verified' => true]);
        }
        $error = evRequestCode($pdo, $email, $type);
        if ($error !== '') verificationResponse(false, $error);
        verificationResponse(true, 'Verification code sent. Check your inbox and spam folder.', ['sent' => true]);
    }
    if ($action === 'verify') {
        if (!$context || $context['email'] !== $email) {
            verificationResponse(false, 'Request a verification code for this email first.');
        }
        $error = evVerifyCode($pdo, $context, trim(evPost('code')));
        if ($error !== '') verificationResponse(false, $error);
        verificationResponse(true, 'Email verified. You can now submit your application.', ['verified' => true]);
    }
    verificationResponse(false, 'Invalid request.', [], 400);
} catch (Throwable $e) {
    error_log('OneDolphins inline email verification failed: ' . get_class($e));
    verificationResponse(false, 'Verification is temporarily unavailable. Please try again later.', [], 503);
}
