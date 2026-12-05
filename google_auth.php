<?php
if (session_status() === PHP_SESSION_NONE) session_start();
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/portal_access.php';

function odGoogleFail(string $message): never {
    unset($_SESSION['od_google_attempt'], $_SESSION['od_google_pending']);
    $_SESSION['od_google_flash'] = $message;
    header('Location: /OneDolphins/login.php', true, 303);
    exit;
}
function odGoogleConfig(): array {
    // Keep credentials outside the Apache document root.
    $path = dirname(__DIR__, 2) . '/onedolphins-google.php';
    $cfg = is_readable($path) ? require $path : null;
    if (!is_array($cfg) || empty($cfg['client_id']) || empty($cfg['client_secret']) ||
        empty($cfg['redirect_uri']) || str_starts_with($cfg['client_id'], 'YOUR_') ||
        str_starts_with($cfg['client_secret'], 'YOUR_')) {
        odGoogleFail('Google sign-in has not been configured yet. Please use your regular login or contact the administrator.');
    }
    return $cfg;
}
function odGoogleClient(array $cfg): Google\Client {
    $autoload = __DIR__ . '/vendor/autoload.php';
    if (!is_file($autoload)) odGoogleFail('Google sign-in dependencies are not installed.');
    require_once $autoload;
    if (!class_exists(Google\Client::class)) odGoogleFail('Google sign-in dependencies are not installed.');
    $client = new Google\Client();
    $client->setClientId($cfg['client_id']);
    $client->setClientSecret($cfg['client_secret']);
    $client->setRedirectUri($cfg['redirect_uri']);
    return $client;
}
function odGoogleB64(string $bytes): string {
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}
function odGooglePost(string $key): string {
    return is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
}
function odGoogleE($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function odGoogleEmailAllowed(string $email): bool {
    return strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && str_ends_with($email, '@pcu.edu.ph');
}
function odGoogleClaimsValid(array $claims, array $cfg, array $attempt): bool {
    return isset($claims['sub'], $claims['email'], $claims['nonce'], $claims['exp'], $claims['aud'], $claims['iss'])
        && is_string($claims['sub']) && preg_match('/\A[!-~]{1,255}\z/D', $claims['sub']) === 1
        && is_string($claims['email']) && odGoogleEmailAllowed(strtolower($claims['email']))
        && ($claims['email_verified'] ?? false) === true
        && strtolower((string)($claims['hd'] ?? '')) === 'pcu.edu.ph'
        && is_string($claims['nonce']) && hash_equals($attempt['nonce'], $claims['nonce'])
        && $claims['aud'] === $cfg['client_id'] && in_array($claims['iss'], ['accounts.google.com','https://accounts.google.com'],true)
        && (int)$claims['exp'] > time();
}
function odGoogleFindBySub(PDO $pdo, string $sub): array|false {
    $stmt = $pdo->prepare('SELECT u.id,u.first_name,u.role,u.email FROM student_google_identities g JOIN users u ON u.id=g.user_id WHERE g.google_sub=? LIMIT 1');
    $stmt->execute([$sub]); return $stmt->fetch();
}
function odGoogleFindByEmail(PDO $pdo, string $email, bool $lock=false): array|false {
    $stmt = $pdo->prepare('SELECT id,first_name,role,email,password_hash FROM users WHERE email=? LIMIT 1'.($lock ? ' FOR UPDATE' : ''));
    $stmt->execute([$email]); return $stmt->fetch();
}
function odGoogleEnter(array $user): never {
    if ($user['role'] !== 'student') odGoogleFail('Google sign-in is available only for student accounts.');
    odEnterPortal($user, 'student', []);
    exit;
}
if (isset($_SESSION['user_id']) || isset($_SESSION['org_user_id'])) {
    // Do not switch or elevate an existing identity, including an officer session.
    header('Location: /OneDolphins/login.php', true, 303); exit;
}
$action = defined('OD_GOOGLE_CALLBACK') ? 'callback' : ($_GET['action'] ?? 'start');
if (!is_string($action) || !in_array($action, ['start','callback','complete','cancel'],true)) {
    http_response_code(404); exit;
}
if ($action === 'cancel') odGoogleFail('Google sign-in cancelled.');
if ($action === 'start') {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); exit; }
    $cfg = odGoogleConfig();
    odGoogleClient($cfg);
    unset($_SESSION['od_google_pending']);
    $attempt = ['state'=>odGoogleB64(random_bytes(32)), 'nonce'=>odGoogleB64(random_bytes(32)),
        'verifier'=>odGoogleB64(random_bytes(32)), 'expires'=>time()+600];
    $_SESSION['od_google_attempt'] = $attempt;
    $params = [
        'client_id'=>$cfg['client_id'], 'redirect_uri'=>$cfg['redirect_uri'], 'response_type'=>'code',
        'scope'=>'openid email profile', 'state'=>$attempt['state'], 'nonce'=>$attempt['nonce'],
        'code_challenge'=>odGoogleB64(hash('sha256',$attempt['verifier'],true)), 'code_challenge_method'=>'S256',
        'hd'=>'pcu.edu.ph', 'prompt'=>'select_account', 'access_type'=>'online'
    ];
    header('Location: https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query($params,'','&',PHP_QUERY_RFC3986));
    exit;
}
if ($action === 'callback') {
    $attempt = $_SESSION['od_google_attempt'] ?? null;
    unset($_SESSION['od_google_attempt']);
    $state = $_GET['state'] ?? null;
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' || !is_array($attempt) || ($attempt['expires']??0)<time()
        || !is_string($state) || !hash_equals($attempt['state'],$state)) {
        odGoogleFail('Your Google sign-in session expired. Please try again.');
    }
    if (isset($_GET['error'])) odGoogleFail('Google sign-in was cancelled or denied.');
    $code = $_GET['code'] ?? null;
    if (!is_string($code) || $code === '' || strlen($code)>4096) odGoogleFail('Google did not return a valid sign-in response.');
    $cfg = odGoogleConfig();
    try {
        $client = odGoogleClient($cfg);
        $token = $client->fetchAccessTokenWithAuthCode($code, $attempt['verifier']);
        if (!is_array($token) || isset($token['error']) || !is_string($token['id_token']??null)) {
            odGoogleFail('Google could not complete sign-in. Please try again.');
        }
        $claims = $client->verifyIdToken($token['id_token']);
        unset($token);
        if (!is_array($claims) || !odGoogleClaimsValid($claims,$cfg,$attempt)) {
            odGoogleFail('Please use a verified PCU Google Workspace account (@pcu.edu.ph).');
        }
        $email = strtolower($claims['email']);
        $sub = $claims['sub'];
        $linked = odGoogleFindBySub($pdo,$sub);
        if ($linked) {
            if ($linked['role'] !== 'student' || strtolower($linked['email']) !== $email) {
                odGoogleFail('This Google identity no longer matches your student account. Contact the administrator.');
            }
            odGoogleEnter($linked);
        }
        $existing = odGoogleFindByEmail($pdo,$email);
        if ($existing && $existing['role'] !== 'student') odGoogleFail('This email is not eligible for student Google sign-in.');
        session_regenerate_id(true);
        $_SESSION['od_google_pending'] = [
            'sub'=>$sub, 'email'=>$email, 'mode'=>$existing?'link':'create',
            'user_id'=>$existing?(int)$existing['id']:0,
            'first_name'=>substr((string)($claims['given_name']??''),0,100),
            'last_name'=>substr((string)($claims['family_name']??''),0,100),
            'csrf'=>odGoogleB64(random_bytes(32)), 'expires'=>time()+600, 'tries'=>0
        ];
        header('Location: /OneDolphins/google_auth.php?action=complete',true,303); exit;
    } catch (Throwable $e) {
        error_log('OneDolphins Google callback failed: '.get_class($e));
        odGoogleFail('Google sign-in is unavailable. Check the Google configuration and database setup or use your password.');
    }
}

$pending = $_SESSION['od_google_pending'] ?? null;
if (!is_array($pending) || ($pending['expires']??0)<time()) odGoogleFail('Your Google sign-in session expired. Please try again.');
$errors = [];
$first = $pending['first_name']; $last = $pending['last_name']; $number = ''; $program = ''; $year = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf) || !hash_equals($pending['csrf'],$csrf)) odGoogleFail('Invalid sign-in request. Please try again.');
    if ($pending['mode'] === 'create') {
        $first=odGooglePost('first_name'); $last=odGooglePost('last_name'); $number=odGooglePost('student_number');
        $program=odGooglePost('program'); $year=odGooglePost('year_level');
        if ($first==='' || $last==='' || $number==='' || $program==='' ||
            strlen($first)>100 || strlen($last)>100 || strlen($number)>30 || strlen($program)>150 ||
            !in_array($year,['1','2','3','4'],true) || !isset($_POST['agree'])) {
            $errors[]='Please complete all student details and accept the terms.';
        }
    }
    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $existing = odGoogleFindByEmail($pdo,$pending['email'],true);
            if ($pending['mode'] === 'link') {
                $password = $_POST['password'] ?? '';
                if (!$existing || (int)$existing['id'] !== $pending['user_id'] || $existing['role']!=='student'
                    || !is_string($password) || strlen($password)>4096 || !password_verify($password,$existing['password_hash'])) {
                    $pdo->rollBack();
                    $_SESSION['od_google_pending']['tries']++;
                    if ($_SESSION['od_google_pending']['tries']>=5) odGoogleFail('Too many incorrect password attempts. Start Google sign-in again.');
                    $errors[]='Incorrect OneDolphins password. Confirm your existing account to link Google.';
                } else {
                    $user=$existing;
                }
            } else {
                if ($existing) {
                    $pdo->rollBack(); odGoogleFail('An account already exists for this email. Start Google sign-in again to link it.');
                }
                // Google-only students have no reusable local password; the random secret is never displayed.
                $hash=password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT);
                $insert=$pdo->prepare("INSERT INTO users (first_name,last_name,student_number,year_level,program,email,password_hash,role) VALUES (?,?,?,?,?,?,?,'student')");
                $insert->execute([$first,$last,$number,(int)$year,$program,$pending['email'],$hash]);
                $user=['id'=>(int)$pdo->lastInsertId(),'first_name'=>$first,'role'=>'student','email'=>$pending['email']];
            }
            if (!$errors) {
                $insert=$pdo->prepare('INSERT INTO student_google_identities (user_id,google_sub) VALUES (?,?)');
                $insert->execute([$user['id'],$pending['sub']]);
                $pdo->commit();
                odGoogleEnter($user);
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof PDOException && $e->getCode()==='23000') {
                $errors[]='That student number or Google account is already registered. Use your existing account or contact the administrator.';
            } else {
                error_log('OneDolphins Google onboarding failed: '.get_class($e));
                $errors[]='Could not save your account. Check that the Google identity database table is installed.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Continue with Google | OneDolphins</title>
<link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=4">
<link rel="stylesheet" href="/OneDolphins/assets/css/google-student-auth.css?v=1"></head>
<body class="register-page">
<main class="od-google-flow">
    <h1><?= $pending['mode']==='link'?'Link your Google account':'Complete your student profile' ?></h1>
    <p><?= $pending['mode']==='link'?'Confirm your existing OneDolphins password once. Next time, use Google to log in.':'Your PCU Google account is verified. Complete these academic details once; no password or email verification code is needed.' ?></p>
    <div class="od-google-account">Verified PCU account: <strong><?= odGoogleE($pending['email']) ?></strong></div>
    <?php foreach($errors as $error): ?><div class="od-google-error" role="alert"><?= odGoogleE($error) ?></div><?php endforeach; ?>
    <form method="post" action="/OneDolphins/google_auth.php?action=complete">
        <input type="hidden" name="csrf_token" value="<?= odGoogleE($pending['csrf']) ?>">
        <?php if ($pending['mode']==='link'): ?>
            <div class="form-group"><label for="password">Existing OneDolphins password</label><input id="password" type="password" name="password" autocomplete="current-password" required></div>
        <?php else: ?>
            <div class="form-group"><label for="first_name">First name</label><input id="first_name" name="first_name" value="<?= odGoogleE($first) ?>" maxlength="100" required></div>
            <div class="form-group"><label for="last_name">Last name</label><input id="last_name" name="last_name" value="<?= odGoogleE($last) ?>" maxlength="100" required></div>
            <div class="form-group"><label for="student_number">Student number</label><input id="student_number" name="student_number" value="<?= odGoogleE($number) ?>" maxlength="30" required></div>
            <div class="form-group"><label for="program">Program</label><input id="program" name="program" value="<?= odGoogleE($program) ?>" maxlength="150" required></div>
            <div class="form-group"><label for="year_level">Year level</label><select id="year_level" name="year_level" required><option value="">Select year</option><?php for($i=1;$i<=4;$i++): ?><option value="<?= $i ?>" <?= (string)$i===$year?'selected':'' ?>>Year <?= $i ?></option><?php endfor; ?></select></div>
            <label class="terms-checkbox"><input type="checkbox" name="agree" required> I agree to the Terms &amp; Conditions and Privacy Policy.</label>
        <?php endif; ?>
        <button class="login-button" type="submit"><?= $pending['mode']==='link'?'Link account and sign in':'Create account and sign in' ?></button>
    </form>
    <a class="od-google-cancel" href="/OneDolphins/google_auth.php?action=cancel">Cancel and return to login</a>
</main>
</body>
</html>
