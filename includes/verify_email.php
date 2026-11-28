<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/email_verification.php';
header('Cache-Control: no-store');
if (isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
function ve(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
$error = '';
$notice = '';
$context = evContext();
$email = $context['email'] ?? '';
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        evCheckCsrf();
        $action = evPost('action');
        if ($action === 'change') {
            unset($_SESSION['ev_context']);
            header('Location: verify_email.php'); exit;
        }
        if ($action === 'send' || $action === 'resend') {
            $email = $action === 'resend' ? ($context['email'] ?? '') : evEmail(evPost('email'));
            $error = evRequestCode($pdo, $email);
            if ($error === '') {
                $_SESSION['ev_notice'] = 'Verification code sent. Check your inbox and spam folder.';
                header('Location: verify_email.php'); exit;
            }
        } elseif ($action === 'verify') {
            $error = evVerifyCode($pdo, $context, trim(evPost('code')));
            if ($error === '') { header('Location: register.php'); exit; }
        } else { $error = 'Invalid request.'; }
    }
    $context = evContext();
    if ($context && evVerified(evRow($pdo, $context['email']), $context)) {
        header('Location: register.php'); exit;
    }
} catch (Throwable $e) {
    error_log('OneDolphins verification request failed: ' . get_class($e));
    $error = 'Verification is temporarily unavailable. Please try again later.';
}
$context = evContext();
$notice = $_SESSION['ev_notice'] ?? '';
unset($_SESSION['ev_notice']);
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Verify Email | OneDolphins</title>
<link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=4">
<style>
.verify-box{max-width:460px}.verify-box .verify-code{letter-spacing:.35em;font-size:22px;text-align:center;font-weight:600}.verify-box .verify-actions{display:flex;gap:12px;flex-wrap:wrap;margin-top:18px;justify-content:center}.verify-box .verify-actions button{background:transparent;color:white;border:1px solid #dbeafe;border-radius:5px;padding:9px 13px;cursor:pointer;font:inherit;font-size:13px}.verify-box .verify-hint{font-size:13px;line-height:1.5;margin:12px 0;text-align:center;overflow-wrap:anywhere}.verify-box .verify-step{font-size:12px;text-transform:uppercase;letter-spacing:1px;margin-bottom:12px;color:#e0e7ff}
</style></head><body class="register-page"><main class="register-container"><div class="register-box verify-box">
<div class="register-heading"><h1>OneDolphins</h1><p class="verify-step">Step <?= $context ? '2 of 3' : '1 of 3' ?></p><h2><?= $context ? 'Verify your email' : 'Enter your PCU email' ?></h2><p><?= $context ? 'Enter the six-digit code sent to your email.' : 'Verify your university email before creating an account.' ?></p></div>
<?php if ($error !== ''): ?><div class="alert-error" role="alert"><?= ve($error) ?></div><?php endif; ?>
<?php if ($notice !== ''): ?><div class="alert-success" role="status"><?= ve($notice) ?></div><?php endif; ?>
<?php if (!$context): ?>
<form method="post" action="verify_email.php"><input type="hidden" name="csrf_token" value="<?= ve(evCsrf()) ?>"><input type="hidden" name="action" value="send">
<div class="form-group"><label for="email">PCU Email Address</label><input type="email" id="email" name="email" maxlength="190" autocomplete="email" placeholder="student@pcu.edu.ph" value="<?= ve($email) ?>" required></div>
<button type="submit" class="login-button">Send Verification Code</button></form>
<?php else: ?>
<p class="verify-hint"><strong><?= ve($context['email']) ?></strong></p>
<form method="post" action="verify_email.php"><input type="hidden" name="csrf_token" value="<?= ve(evCsrf()) ?>"><input type="hidden" name="action" value="verify">
<div class="form-group"><label for="code">Verification Code</label><input class="verify-code" type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required></div>
<button type="submit" class="login-button">Verify Email</button></form>
<p class="verify-hint">Codes expire after 5 minutes. Wait at least 60 seconds before requesting another code.</p>
<form method="post" action="verify_email.php" class="verify-actions"><input type="hidden" name="csrf_token" value="<?= ve(evCsrf()) ?>"><button name="action" value="resend" type="submit">Resend Code</button><button name="action" value="change" type="submit">Change Email</button></form>
<?php endif; ?>
<p class="register-link">Already registered? <a href="login.php">Sign In</a></p>
</div></main></body></html>
