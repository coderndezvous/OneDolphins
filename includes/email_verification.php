<?php
// Shared student registration verification helpers.
function evEmail(string $email): string {
    return strtolower(trim($email));
}
function evValidEmail(string $email, bool $allowExternal = false): bool {
    return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && ($allowExternal || str_ends_with($email, '@pcu.edu.ph'));
}
function evAdminValidEmail(string $email, string $type): bool {
    return match ($type) {
        'organization', 'administrators' => evValidEmail($email, true),
        'faculty', 'staff' => evValidEmail($email),
        default => false,
    };
}
function evAdminEmailError(string $type): string {
    return match ($type) {
        'organization', 'administrators' => 'Please enter a valid email address.',
        'faculty', 'staff' => 'Please enter a valid @pcu.edu.ph email address.',
        default => 'Select a valid account type first.',
    };
}
function evPost(string $name): string {
    return is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
}
function evCsrf(): string {
    return $_SESSION['ev_csrf'] ??= bin2hex(random_bytes(32));
}
function evCheckCsrf(): void {
    if (!hash_equals(evCsrf(), evPost('csrf_token'))) {
        http_response_code(403);
        exit('Invalid request. Refresh the page and try again.');
    }
}
function evContext(bool $admin = false): ?array {
    $c = $_SESSION[$admin ? 'ev_admin_context' : 'ev_context'] ?? null;
    if (!is_array($c) || !is_string($c['email'] ?? null) || !evValidEmail($c['email'], $admin)
        || !is_string($c['token'] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/', $c['token'])) {
        return null;
    }
    return $c;
}
function evCodeHash(string $code, string $token): string {
    // The random session secret is not stored in the database.
    return hash_hmac('sha256', $code, $token);
}
function evRow(PDO $pdo, string $email, bool $lock = false): ?array {
    $stmt = $pdo->prepare('SELECT *, expires_at > UTC_TIMESTAMP() AS is_fresh,
        (last_sent_at IS NOT NULL AND last_sent_at > UTC_TIMESTAMP() - INTERVAL 60 SECOND) AS cooling
        FROM student_email_verifications WHERE email = ?' . ($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$email]);
    return $stmt->fetch() ?: null;
}
function evOwns(?array $row, ?array $context): bool {
    return $row !== null && $context !== null && $row['email'] === $context['email']
        && hash_equals($row['challenge_hash'], hash('sha256', $context['token']));
}
function evVerified(?array $row, ?array $context): bool {
    return evOwns($row, $context) && (bool)$row['is_fresh']
        && $row['verified_at'] !== null && $row['consumed_at'] === null;
}
function evRate(PDO $pdo, string $scope, string $key, int $limit): bool {
    // Fixed UTC-hour window. The upsert obtains an exclusive row lock.
    $window = $pdo->query("SELECT DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:00:00')")->fetchColumn();
    $hash = hash('sha256', $key);
    $stmt = $pdo->prepare('INSERT INTO email_verification_rate_limits (scope,key_hash,window_start,requests)
        VALUES (?,?,?,1) ON DUPLICATE KEY UPDATE requests = LEAST(requests+1,65535)');
    $stmt->execute([$scope, $hash, $window]);
    $stmt = $pdo->prepare('SELECT requests FROM email_verification_rate_limits WHERE scope=? AND key_hash=? AND window_start=? FOR UPDATE');
    $stmt->execute([$scope, $hash, $window]);
    return (int)$stmt->fetchColumn() <= $limit;
}
function evSendMail(string $email, string $code): void {
    $privateFile = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'onedolphins-mail.php';
    if (!is_file($privateFile)) {
        throw new RuntimeException('Private SMTP config missing');
    }
    $config = require $privateFile;
    require_once __DIR__ . '/../vendor/autoload.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int)$config['port'];
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['username'], $config['from_name']);
    $mail->addAddress($email);
    $mail->isHTML(true);
    $mail->Subject = 'OneDolphins - Verify your email';
    $mail->Body = '<div style="font-family:Arial,sans-serif;max-width:540px;margin:auto;color:#172554">'
        . '<h2 style="background:#101581;color:#fff;padding:20px">OneDolphins</h2>'
        . '<h2>Verify your email address</h2><p>Enter this code to continue your OneDolphins registration:</p>'
        . '<p style="background:#eff6ff;padding:20px;font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center">'
        . $code . '</p><p>This code expires in 5 minutes. Do not share it with anyone.</p>'
        . '<p>If you did not request this code, ignore this email.</p></div>';
    $mail->AltBody = "OneDolphins verification code: $code. It expires in 5 minutes. Do not share it. If you did not request it, ignore this email.";
    $mail->send();
}
function evRequestCode(PDO $pdo, string $email, ?string $adminType = null): string {
    // Student callers omit the category and retain the original PCU-only rule.
    if ($adminType === null && !evValidEmail($email)) return 'Please enter a valid @pcu.edu.ph email address.';
    if ($adminType !== null && !evAdminValidEmail($email, $adminType)) return evAdminEmailError($adminType);
    $token = bin2hex(random_bytes(32));
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $challenge = hash('sha256', $token);
    $pdo->beginTransaction();
    try {
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        if (!evRate($pdo, 'ip', $ip, 20)) {
            $pdo->commit();
            return 'Too many requests. Please try again later.';
        }
        // Create the row if absent, then lock it before evaluating cooldown.
        $stmt = $pdo->prepare('INSERT INTO student_email_verifications (email,challenge_hash,expires_at)
            VALUES (?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE email=email');
        $stmt->execute([$email, $challenge]);
        $row = evRow($pdo, $email, true);
        if ((bool)$row['cooling']) {
            $pdo->commit();
            return 'Please wait 60 seconds between code requests.';
        }
        if (!evRate($pdo, 'email', $email, 5)) {
            $pdo->commit();
            return 'Too many code requests for this email. Please try again later.';
        }
        $stmt = $pdo->prepare('SELECT 1 FROM users WHERE email=? LIMIT 1');
        $stmt->execute([$email]);
        if ($stmt->fetchColumn()) {
            $pdo->commit();
            return 'This email is already registered. Please sign in.';
        }
        $stmt = $pdo->prepare('UPDATE student_email_verifications SET challenge_hash=?, code_hash=?, attempts=0,
            expires_at=UTC_TIMESTAMP()+INTERVAL 5 MINUTE, last_sent_at=UTC_TIMESTAMP(), verified_at=NULL, consumed_at=NULL WHERE email=?');
        $stmt->execute([$challenge, evCodeHash($code, $token), $email]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
    $_SESSION[$adminType === null ? 'ev_context' : 'ev_admin_context'] = ['email'=>$email, 'token'=>$token];
    try {
        evSendMail($email, $code);
    } catch (Throwable $e) {
        // Keep the cooldown/rate count. Never expose credentials or SMTP details.
        error_log('OneDolphins verification email delivery failed: ' . get_class($e));
        $stmt = $pdo->prepare('UPDATE student_email_verifications SET code_hash=NULL, expires_at=UTC_TIMESTAMP() WHERE email=? AND challenge_hash=?');
        $stmt->execute([$email, $challenge]);
        return 'Email could not be sent. Wait 60 seconds and try again.';
    }
    return '';
}
function evVerifyCode(PDO $pdo, ?array $context, string $code): string {
    if (!$context) return 'Request a verification code first.';
    $pdo->beginTransaction();
    try {
        $row = evRow($pdo, $context['email'], true);
        if (evVerified($row, $context)) {
            $pdo->commit();
            return '';
        }
        if (!evOwns($row, $context) || !$row['is_fresh'] || $row['code_hash'] === null || $row['consumed_at'] !== null) {
            $pdo->commit();
            return 'This code has expired or is no longer valid. Request a new code.';
        }
        if ((int)$row['attempts'] >= 5) {
            $pdo->commit();
            return 'Too many incorrect attempts. Request a new code.';
        }
        if (!preg_match('/\A[0-9]{6}\z/', $code) || !hash_equals($row['code_hash'], evCodeHash($code, $context['token']))) {
            $stmt = $pdo->prepare('UPDATE student_email_verifications SET attempts=attempts+1 WHERE email=?');
            $stmt->execute([$context['email']]);
            $pdo->commit();
            return (int)$row['attempts'] >= 4 ? 'Too many incorrect attempts. Request a new code.' : 'Incorrect verification code. Try again.';
        }
        $stmt = $pdo->prepare('UPDATE student_email_verifications SET code_hash=NULL, verified_at=UTC_TIMESTAMP(), expires_at=UTC_TIMESTAMP()+INTERVAL 15 MINUTE WHERE email=?');
        $stmt->execute([$context['email']]);
        $pdo->commit();
        return '';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
