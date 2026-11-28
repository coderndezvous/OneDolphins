<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/email_verification.php';
header('Cache-Control: no-store');
if (isset($_SESSION['user_id']) || isset($_SESSION['org_user_id'])) { header('Location: login.php'); exit; }
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$types = ['faculty'=>'Faculty','staff'=>'Staff','organization'=>'Organization','administrators'=>'Administrators'];
$offices = ['Registrar','Accounting','Treasury'];
$fields = ['first_name'=>100,'last_name'=>100,'organization_name'=>100,'department'=>150,'personnel_number'=>50,'office'=>30,'admin_position'=>150];
$required = ['faculty'=>['first_name','last_name','department','personnel_number'], 'staff'=>['first_name','last_name','personnel_number','office'], 'organization'=>['organization_name','department'], 'administrators'=>['first_name','last_name','admin_position']];
$type = ''; $values = array_fill_keys(array_keys($fields), ''); $errors = []; $agreed = false;
$context = evContext(true); $email = $context['email'] ?? ''; $verified = false;
try { $verified = $context !== null && evVerified(evRow($pdo, $email), $context); }
catch (Throwable $ex) { error_log('Admin verification lookup failed: '.get_class($ex)); http_response_code(503); exit('Registration temporarily unavailable.'); }
$submitted = !empty($_SESSION['admin_application_submitted']); unset($_SESSION['admin_application_submitted']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    evCheckCsrf();
    $type = evPost('account_type'); $email = evEmail(evPost('email'));
    $verified = $verified && $context !== null && $email === $context['email'] && evAdminValidEmail($email, $type);
    $password = evPost('password'); $agreed = evPost('agree') === '1';
    if (!isset($types[$type])) $errors[] = 'Select a valid account type.';
    foreach ($required[$type] ?? [] as $field) {
        $values[$field] = trim(evPost($field));
        if ($values[$field] === '' || strlen($values[$field]) > $fields[$field]) $errors[] = 'Complete all required fields within their length limits.';
    }
    if ($type === 'staff' && !in_array($values['office'], $offices, true)) $errors[] = 'Choose a valid office.';
    if (!evAdminValidEmail($email, $type)) $errors[] = evAdminEmailError($type);
    elseif (!$verified) $errors[] = 'Verify your email first.';
    if (strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) $errors[] = 'Use a password between 8 and 72 bytes.';
    if ($password !== evPost('confirm_password')) $errors[] = 'Passwords do not match.';
    if (!$agreed) $errors[] = 'Confirm that you are authorized to apply for this account.';
    if (!$errors) {
        try {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $pdo->beginTransaction();
            $row = evRow($pdo, $email, true);
            if (!evVerified($row, $context)) { $verified = false; throw new DomainException('Your verification expired. Verify your email again.'); }
            $stmt = $pdo->prepare('SELECT id FROM users WHERE email=?'); $stmt->execute([$email]);
            if ($stmt->fetchColumn()) throw new DomainException('This email is already registered.');
            $stmt = $pdo->prepare('SELECT id,status FROM admin_registration_requests WHERE email=? FOR UPDATE'); $stmt->execute([$email]); $existing = $stmt->fetch();
            if ($existing && $existing['status'] !== 'declined') throw new DomainException('An application already exists for this email. Contact the Super Admin if needed.');
            $data = [$type]; foreach ($values as $value) $data[] = $value === '' ? null : $value;
            $data[] = $hash; $data[] = $row['verified_at'];
            if ($existing) {
                $stmt = $pdo->prepare("UPDATE admin_registration_requests SET account_type=?,first_name=?,last_name=?,organization_name=?,department=?,personnel_number=?,office=?,admin_position=?,password_hash=?,email_verified_at=?,status='pending',approved_role=NULL,user_id=NULL,reviewed_by=NULL,reviewed_at=NULL,decline_reason=NULL WHERE id=? AND status='declined'");
                $data[] = $existing['id']; $stmt->execute($data);
            } else {
                $stmt = $pdo->prepare('INSERT INTO admin_registration_requests (account_type,first_name,last_name,organization_name,department,personnel_number,office,admin_position,password_hash,email_verified_at,email) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $data[] = $email; $stmt->execute($data);
            }
            $stmt = $pdo->prepare('UPDATE student_email_verifications SET consumed_at=UTC_TIMESTAMP(),code_hash=NULL WHERE email=? AND challenge_hash=? AND verified_at IS NOT NULL AND consumed_at IS NULL AND expires_at > UTC_TIMESTAMP()');
            $stmt->execute([$email,hash('sha256',$context['token'])]);
            if ($stmt->rowCount() !== 1) { $verified = false; throw new DomainException('Your verification expired. Verify your email again.'); }
            $pdo->commit(); unset($_SESSION['ev_admin_context'],$_SESSION['ev_csrf']);
            $_SESSION['admin_application_submitted'] = true;
            header('Location: register.php'); exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($ex instanceof DomainException) $errors[] = $ex->getMessage();
            elseif ($ex instanceof PDOException && $ex->getCode() === '23000') $errors[] = 'An account or application already exists for this email.';
            else { error_log('Admin application failed: '.get_class($ex)); $errors[] = 'Application could not be saved. Please try again.'; }
        }
    }
}
function groupAttrs(string $field, array $required, string $type): string {
    $active = []; foreach ($required as $key=>$list) if (in_array($field,$list,true)) $active[] = $key;
    return 'data-account-types="'.e(implode(' ',$active)).'"'.(in_array($type,$active,true)?'':' hidden');
}
function inputAttrs(string $field, array $required, string $type): string {
    return in_array($field,$required[$type]??[],true)?'required':'disabled';
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin Registration | OneDolphins</title>
<link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=4">
<link rel="stylesheet" href="/OneDolphins/assets/css/password-toggle.css?v=1">
<link rel="stylesheet" href="/OneDolphins/assets/css/registration-verification.css?v=1">
<script src="/OneDolphins/assets/js/password-toggle.js?v=1" defer></script>
<script src="/OneDolphins/assets/js/admin-registration.js?v=2" defer></script>
<style>[data-account-types][hidden]{display:none!important}</style>
</head><body class="register-page"><main class="register-container"><div class="register-box" style="background:rgba(12,24,91,.88)">
<div class="register-heading"><h1>OneDolphins</h1><h2>Administrator Registration</h2><p>Apply for a university account. Email verification and Super Admin approval are required.</p></div>
<?php if ($submitted): ?><div class="alert-success" role="status">Application submitted successfully. Your account will be available after Super Admin approval. Contact your administrator for the result.</div><p class="register-link"><a href="login.php">Return to Administrator Login</a></p>
<?php else: ?>
<?php if ($errors): ?><div class="alert-error" role="alert"><?php foreach (array_unique($errors) as $error): ?><p><?= e($error) ?></p><?php endforeach; ?></div><?php endif; ?>
<form method="POST" action="register.php" id="registration-form" data-verified-email="<?= e($verified?$email:'') ?>">
<input type="hidden" name="csrf_token" value="<?= e(evCsrf()) ?>">
<div class="form-group"><label for="account_type">Account Type</label><select id="account_type" name="account_type" required><option value="">Select account type</option><?php foreach ($types as $key=>$label): ?><option value="<?= e($key) ?>" <?= $type===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="form-row">
<?php foreach (['first_name'=>'First Name','last_name'=>'Last Name'] as $field=>$label): ?>
<div class="form-group" <?= groupAttrs($field,$required,$type) ?>><label for="<?= e($field) ?>"><?= e($label) ?></label><input id="<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($values[$field]) ?>" maxlength="100" <?= inputAttrs($field,$required,$type) ?>></div>
<?php endforeach; ?></div>
<?php foreach (['organization_name'=>'Organization Name','department'=>'Department','personnel_number'=>'Faculty ID Number','admin_position'=>'Admin Position'] as $field=>$label): ?>
<div class="form-group" <?= groupAttrs($field,$required,$type) ?>><label for="<?= e($field) ?>" <?= $field==='personnel_number'?'id="personnel-label"':'' ?>><?= e($field==='personnel_number' && $type==='staff'?'Staff ID Number':$label) ?></label><input id="<?= e($field) ?>" name="<?= e($field) ?>" value="<?= e($values[$field]) ?>" maxlength="<?= $fields[$field] ?>" <?= inputAttrs($field,$required,$type) ?>></div>
<?php endforeach; ?>
<div class="form-group" <?= groupAttrs('office',$required,$type) ?>><label for="office">Office</label><select id="office" name="office" <?= inputAttrs('office',$required,$type) ?>><option value="">Select Office</option><?php foreach ($offices as $office): ?><option value="<?= e($office) ?>" <?= $values['office']===$office?'selected':'' ?>><?= e($office) ?></option><?php endforeach; ?></select></div>
<div class="form-group"><label for="email" id="admin-email-label">Email Address</label><input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="190" autocomplete="email" placeholder="Enter your email address" required><p id="email-status" class="registration-email-status" role="status"><?= $verified?'✓ Email verified':'Verify your email before submitting your application.' ?></p></div>
<div class="form-row">
<?php foreach (['password'=>'Password','confirm_password'=>'Confirm Password'] as $field=>$label): ?>
<div class="form-group"><label for="<?= e($field) ?>"><?= e($label) ?></label><div class="password-field"><input type="password" id="<?= e($field) ?>" name="<?= e($field) ?>" minlength="8" maxlength="72" autocomplete="new-password" required><button type="button" class="password-toggle" aria-controls="<?= e($field) ?>" aria-label="Show <?= e(strtolower($label)) ?>" aria-pressed="false" hidden><svg class="password-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg><svg class="password-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8M6.5 6.5C3.6 8.7 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.5-1.7"/></svg></button></div></div>
<?php endforeach; ?></div>
<label class="terms-checkbox"><input type="checkbox" name="agree" value="1" <?= $agreed?'checked':'' ?> required> I confirm that I am authorized to apply for this university account.</label>
<div id="verification-panel" class="registration-verification-panel" hidden><h3>Verify your email</h3><p id="verification-recipient"></p><div id="verification-message" class="registration-verification-message" role="status" aria-live="polite"></div><button type="button" class="login-button" id="send-code">Send Verification Code</button><div id="code-panel" hidden><div class="form-group"><label for="verification-code">Verification Code</label><input type="text" id="verification-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="------" disabled></div><button type="button" class="login-button" id="verify-code">Verify Email</button><p class="verification-hint">Code expires in 5 minutes. Wait 60 seconds before requesting another code.</p></div><button type="button" class="verification-back" id="close-verification">Back to registration</button></div>
<button type="<?= $verified?'submit':'button' ?>" class="login-button" id="registration-action" <?= $verified?'':'disabled' ?>><?= $verified?'Submit Application':'Verify Email' ?></button><noscript><p>Enable JavaScript to register.</p></noscript>
</form><p class="register-link">Already registered? <a href="login.php">Admin Login</a></p><?php endif; ?>
</div></main></body></html>
