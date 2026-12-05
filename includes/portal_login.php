<?php
// Shared login: students use the student entry point; staff and organizations use admin/login.php.
if (!isset($loginPortal) || !in_array($loginPortal, ['student', 'admin'], true)) {
    http_response_code(404); exit('Not found.');
}
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/portal_access.php';
header('Cache-Control: no-store, private');
$isAdminLogin = $loginPortal === 'admin';
$loginUrl = $isAdminLogin ? '/OneDolphins/admin/login.php' : '/OneDolphins/login.php';
$adminRoles = ['super_admin', 'event_admin', 'announcement_admin'];
$otherSession = false;
$otherHome = '';
$otherRole = '';
$error = !$isAdminLogin ? (string)($_SESSION['od_google_flash'] ?? '') : '';
if (!$isAdminLogin) unset($_SESSION['od_google_flash']);
$username = '';
$chooserUser = null;
$choices = [];
$chooseRequested = $isAdminLogin && isset($_GET['choose']);

// Old releases allowed two simultaneous identities. Keep only the normal signed-in identity.
if (isset($_SESSION['user_id'], $_SESSION['org_user_id'])) {
    unset($_SESSION['org_user_id'], $_SESSION['org_id'], $_SESSION['org_csrf'], $_SESSION['org_ticket_preview'], $_SESSION['org_notice']);
}
if (isset($_SESSION['user_id'])) {
    $current = odLoadPortalUser($pdo, (int)$_SESSION['user_id']);
    if (!$current || !in_array($current['role'], ['student','admin'], true) ||
        ($current['role'] === 'admin' && !in_array($current['admin_role'], $adminRoles, true))) {
        $_SESSION = []; session_regenerate_id(true);
    } else {
        $_SESSION['user_role'] = $current['role'];
        $otherHome = $current['role'] === 'admin' ? '/OneDolphins/admin/index.php' : '/OneDolphins/dashboard.php';
        if ($current['role'] === $loginPortal) { header('Location: '.$otherHome); exit; }
        $otherSession = true;
        $otherRole = $current['role'] === 'admin' ? 'administrator' : 'student';
    }
} elseif (isset($_SESSION['org_user_id'])) {
    $current = odLoadPortalUser($pdo,(int)$_SESSION['org_user_id']);
    $activeChoices = $current ? odLoadPortalOptions($pdo,$current) : [];
    // A revoked/archived organization cannot be restored from stale session data.
    $currentKey = 'org:'.(int)($_SESSION['org_id']??0);
    $hasOrg = false;
    foreach ($activeChoices as $key=>$label) if (str_starts_with($key,'org:')) $hasOrg=true;
    if (!$current || !$hasOrg) {
        $_SESSION=[]; session_regenerate_id(true);
    } elseif (!$isAdminLogin) {
        if (!isset($activeChoices[$currentKey])) { header('Location: /OneDolphins/admin/login.php'); exit; }
        $otherSession=true; $otherRole='organization officer'; $otherHome='/OneDolphins/organization/index.php';
    } elseif (isset($activeChoices[$currentKey]) && !$chooseRequested && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: /OneDolphins/organization/index.php'); exit;
    } else {
        $chooserUser=$current; $choices=$activeChoices;
    }
}

// A successful password check can create a short-lived, unprivileged workspace chooser.
if (!$otherSession && !$chooserUser && !isset($_SESSION['user_id']) && !isset($_SESSION['org_user_id'])) {
    if ($isAdminLogin && isset($_SESSION['portal_pending_id']) && (int)($_SESSION['portal_pending_until']??0) >= time()) {
        $chooserUser=odLoadPortalUser($pdo,(int)$_SESSION['portal_pending_id']);
        $choices=$chooserUser ? odLoadPortalOptions($pdo,$chooserUser) : [];
        if (!$choices) { $chooserUser=null; unset($_SESSION['portal_pending_id'],$_SESSION['portal_pending_until']); }
    } else {
        unset($_SESSION['portal_pending_id'],$_SESSION['portal_pending_until']);
    }
}
if (empty($_SESSION['portal_login_csrf'])) $_SESSION['portal_login_csrf']=bin2hex(random_bytes(32));
if ($otherSession && $otherRole==='organization officer' && empty($_SESSION['org_csrf'])) $_SESSION['org_csrf']=bin2hex(random_bytes(32));

if ($_SERVER['REQUEST_METHOD']==='POST' && !$otherSession) {
    $token=$_POST['csrf_token']??'';
    $action=$_POST['action']??'login';
    if (!is_string($token) || !hash_equals($_SESSION['portal_login_csrf'],$token)) {
        http_response_code(403); $error='Your login form expired. Please try again.';
    } elseif ($isAdminLogin && $chooserUser && $action==='cancel') {
        $_SESSION=[]; session_regenerate_id(true); header('Location: '.$loginUrl,true,303); exit;
    } elseif ($isAdminLogin && $chooserUser && $action==='choose') {
        $context=$_POST['context']??'';
        if (is_string($context) && isset($choices[$context])) odEnterPortal($chooserUser,$context,$choices);
        $error='Choose an available workspace.';
    } elseif (!$chooserUser && $action==='login') {
        $rawUsername=$_POST['username']??''; $password=$_POST['password']??'';
        if (!is_string($rawUsername)||!is_string($password)) $error='Invalid login credentials.';
        else {
            $username=trim($rawUsername);
            if ($username===''||strlen($username)>190||$password===''||strlen($password)>4096||($isAdminLogin&&!filter_var($username,FILTER_VALIDATE_EMAIL))) {
                $error='Please enter valid login credentials.';
            } else {
                if ($isAdminLogin) {
                    $stmt=$pdo->prepare("SELECT u.id,u.first_name,u.role,u.password_hash,ar.role AS admin_role FROM users u LEFT JOIN admin_roles ar ON ar.user_id=u.id WHERE u.email=:email AND u.role IN ('student','admin') LIMIT 1");
                    $stmt->execute(['email'=>$username]);
                } else {
                    $field=filter_var($username,FILTER_VALIDATE_EMAIL)?'email':'student_number';
                    $stmt=$pdo->prepare("SELECT id,first_name,role,password_hash FROM users WHERE role='student' AND $field=:identifier LIMIT 1");
                    $stmt->execute(['identifier'=>$username]);
                }
                $user=$stmt->fetch();
                if ($user && password_verify($password,$user['password_hash'])) {
                    if (!$isAdminLogin && $user['role']==='student') odEnterPortal($user,'student',[]);
                    if ($isAdminLogin) {
                        $choices=odLoadPortalOptions($pdo,$user);
                        if (count($choices)===1) odEnterPortal($user,array_key_first($choices),$choices);
                        if (count($choices)>1) {
                            $_SESSION=[]; session_regenerate_id(true);
                            $_SESSION['portal_pending_id']=(int)$user['id'];
                            $_SESSION['portal_pending_until']=time()+300;
                            header('Location: '.$loginUrl,true,303); exit;
                        }
                    }
                }
                $error='Invalid login credentials or no authorized portal access.';
            }
        }
    } else { $error='Please use the current sign-in form.'; }
}
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isAdminLogin ? 'Administrator Login' : 'Student Login' ?> | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=4">
    <link rel="stylesheet" href="/OneDolphins/assets/css/password-toggle.css?v=1">
    <script src="/OneDolphins/assets/js/password-toggle.js?v=1" defer></script>
    <?php if (!$isAdminLogin): ?><link rel="stylesheet" href="/OneDolphins/assets/css/google-student-auth.css?v=1"><?php endif; ?>
</head>
<body class="login-page">
<main class="login-container">
    <div class="login-brand">
        <img src="/OneDolphins/assets/images/PCULogo.png" alt="PCU Logo">
    </div>
    <div class="login-box"<?= $isAdminLogin ? ' style="background:rgba(12, 24, 91, 0.88)"' : '' ?>>
        <div class="login-heading">
            <h2>OneDolphins</h2>
            <h1><?= $isAdminLogin ? 'ADMINISTRATOR LOGIN' : 'STUDENT LOGIN' ?></h1>
            <p><?= $isAdminLogin ? 'For authorized administrators, organization presidents and officers.' : 'Use your PCU student account to continue.' ?></p>
        </div>
        <?php if ($otherSession): ?>
            <p>You are currently signed in as <?= $otherRole === 'student' ? 'a' : 'an' ?> <?= e($otherRole) ?>. Log out before switching portals.</p>
            <form action="/OneDolphins/logout.php" method="POST" style="margin-top:18px">
                <?php if ($otherRole==='organization officer'): ?><input type="hidden" name="csrf_token" value="<?= e($_SESSION['org_csrf']) ?>"><?php endif; ?>
                <button type="submit" class="login-button">LOG OUT</button>
            </form>
            <p class="back-home"><a href="<?= e($otherHome) ?>">Return to your portal</a></p>
        <?php elseif ($chooserUser): ?>
            <p>Choose an authorized workspace to continue. You do not need to enter your password again.</p>
            <?php if ($error !== ''): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" action="<?= e($loginUrl) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['portal_login_csrf']) ?>">
                <div class="form-group"><label for="context">Workspace</label>
                <select id="context" name="context" required><?php foreach ($choices as $key=>$label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select></div>
                <button class="login-button" type="submit" name="action" value="choose">OPEN PORTAL</button>
                <button class="login-button" type="submit" name="action" value="cancel" formnovalidate>Cancel / Sign out</button>
            </form>
        <?php else: ?>
            <?php if (!$isAdminLogin && isset($_GET['registered'])): ?>
                <div class="alert-success">Account created successfully. You can now log in.</div>
            <?php endif; ?>
            <?php if ($error !== ''): ?>
                <div class="alert-error" role="alert"><?= e($error) ?></div>
            <?php endif; ?>
            <?php if (!$isAdminLogin): ?>
                <?php require __DIR__ . '/google_student_button.php'; ?>
                <div class="od-google-divider"><span>or sign in with your password</span></div>
            <?php endif; ?>
            <form action="<?= e($loginUrl) ?>" method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['portal_login_csrf']) ?>">
                <div class="form-group">
                    <label for="username"><?= $isAdminLogin ? 'Administrator or Organization Email' : 'Student Email or ID Number' ?></label>
                    <input type="<?= $isAdminLogin ? 'email' : 'text' ?>" id="username" name="username"
                           placeholder="<?= $isAdminLogin ? 'Administrator or Organization Email' : 'Email or Student Number' ?>"
                           value="<?= e($username) ?>" maxlength="190" autocomplete="username" required>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" placeholder="Password" autocomplete="current-password" required>
                        <button type="button" class="password-toggle" aria-controls="password" aria-label="Show password" aria-pressed="false" hidden>
                            <svg class="password-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg class="password-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8M6.5 6.5C3.6 8.7 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.5-1.7"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="login-button"><?= $isAdminLogin ? 'ADMIN LOGIN' : 'LOGIN' ?></button>
            </form>
            <?php if (!$isAdminLogin): ?>
                <p class="register-link">Don't have an account? <a href="/OneDolphins/register.php">Sign Up</a></p>
            <?php else: ?>
                <p class="register-link">Don't have an account? <a href="/OneDolphins/admin/register.php">Sign Up</a></p>
            <?php endif; ?>
        <?php endif; ?>
        <p class="back-home">
            <a href="<?= $isAdminLogin ? '/OneDolphins/login.php' : '/OneDolphins/admin/login.php' ?>"><?= $isAdminLogin ? 'Student Login' : 'Administrator Login' ?></a>
        </p>
        <p class="back-home"><a href="/OneDolphins/index.php">Back to Home</a></p>
    </div>
</main>
</body>
</html>
