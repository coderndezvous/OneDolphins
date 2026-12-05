<?php
session_start();

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/email_verification.php";
header("Cache-Control: no-store");


if (isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}


$context = evContext();
$verified = false;
try {
    $verified = $context !== null && evVerified(evRow($pdo, $context['email']), $context);
} catch (Throwable $e) {
    error_log('OneDolphins registration verification unavailable: ' . get_class($e));
    http_response_code(503);
    exit('Registration is temporarily unavailable. Please try again later.');
}

$errors = [];

$firstName = "";
$lastName = "";
$studentNumber = "";
$yearLevel = "";
$program = "";
$email = $context["email"] ?? "";
$agreed = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    evCheckCsrf();
    $firstName = trim(evPost('first_name'));
    $lastName = trim(evPost('last_name'));
    $studentNumber = trim(evPost('student_number'));
    $yearLevel = evPost('year_level');
    $program = trim(evPost('program'));
    // The submitted address must exactly match the verified session address.
    $email = evEmail(evPost('email'));
    $verified = $verified && $context !== null && $email === $context['email'];
    if (!$verified) {
        $errors[] = 'Verify your PCU email before creating an account.';
    }
    $password = evPost('password');
    $confirmPassword = evPost('confirm_password');
    $agreed = isset($_POST["agree"]);

    if ($firstName === "" || $lastName === "" ||
        $studentNumber === "" || $program === "" ||
        $email === "" || $password === "") {
        $errors[] = "Please complete all required fields.";
    }

    if (strlen($firstName) > 100 || strlen($lastName) > 100 || strlen($studentNumber) > 30 || strlen($program) > 150) {
        $errors[] = "One or more registration fields are too long.";
    }
    if (strlen($password) > 72 || str_contains($password, "\0")) {
        $errors[] = "Please use a password of at most 72 bytes without null characters.";
    }

    if (!in_array($yearLevel, ["1", "2", "3", "4"], true)) {
        $errors[] = "Please select a valid year level.";
    }

    if (!evValidEmail($email)) {
        $errors[] = "Please use a valid PCU email address.";
    }

    if (strlen($password) < 8) {
        $errors[] = "Password must have at least 8 characters.";
    }

    if ($password !== $confirmPassword) {
        $errors[] = "Passwords do not match.";
    }

    if (!$agreed) {
        $errors[] = "Please agree to the terms and privacy policy.";
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();
            if (!evVerified(evRow($pdo, $email, true), $context)) {
                $verified = false;
                throw new DomainException('verification_expired');
            }

            $passwordHash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $sql = "INSERT INTO users
                    (first_name, last_name, student_number,
                     year_level, program, email, password_hash)
                    VALUES
                    (:first_name, :last_name, :student_number,
                     :year_level, :program, :email, :password_hash)";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ":first_name" => $firstName,
                ":last_name" => $lastName,
                ":student_number" => $studentNumber,
                ":year_level" => (int) $yearLevel,
                ":program" => $program,
                ":email" => $email,
                ":password_hash" => $passwordHash
            ]);

            $consume = $pdo->prepare('UPDATE student_email_verifications SET consumed_at=UTC_TIMESTAMP(), code_hash=NULL WHERE email=? AND challenge_hash=? AND consumed_at IS NULL AND verified_at IS NOT NULL AND expires_at > UTC_TIMESTAMP()');
            $consume->execute([$email, hash('sha256', $context['token'])]);
            if ($consume->rowCount() !== 1) {
                $verified = false;
                throw new DomainException('verification_expired');
            }
            $pdo->commit();
            unset($_SESSION['ev_context'], $_SESSION['ev_csrf'], $_SESSION['ev_notice']);
            header("Location: login.php?registered=1");
            exit;

        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e instanceof DomainException && $e->getMessage() === 'verification_expired') {
                $errors[] = 'Your verification expired. Please verify your email again.';
            } elseif ($e instanceof PDOException && $e->getCode() === "23000") {
                $errors[] = "Email or student number is already registered.";
            } else {
                error_log("OneDolphins registration failed: " . get_class($e));
                $errors[] = "Registration failed. Please try again.";
            }
        }
    }
}

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Register | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=4">
    <link rel="stylesheet" href="/OneDolphins/assets/css/password-toggle.css?v=1">
    <script src="/OneDolphins/assets/js/password-toggle.js?v=1" defer></script>
    <link rel="stylesheet" href="/OneDolphins/assets/css/registration-verification.css?v=1">
    <link rel="stylesheet" href="/OneDolphins/assets/css/google-student-auth.css?v=1">
    <script src="/OneDolphins/assets/js/registration-verification.js?v=1" defer></script>
</head>
<body class="register-page">

    <main class="register-container">

        <div class="register-box">
            <div class="register-heading">
                <h1>OneDolphins</h1>
                <h2>Create your account</h2>
                <p>
                    Fill in your details and verify your PCU email to continue.
                </p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert-error">
                    <?php foreach ($errors as $error): ?>
                        <p><?= e($error) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?php if (!isset($_SESSION['org_user_id'])): ?>
                <?php require __DIR__ . '/includes/google_student_button.php'; ?>
                <div class="od-google-divider"><span>or create an account manually</span></div>
            <?php endif; ?>

            <form action="register.php" method="POST" id="registration-form" data-verified-email="<?= e($verified ? $email : '') ?>">
                <input type="hidden" name="csrf_token" value="<?= e(evCsrf()) ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="first_name">First Name</label>
                        <input type="text" id="first_name"
                               name="first_name"
                               value="<?= e($firstName) ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label for="last_name">Last Name</label>
                        <input type="text" id="last_name"
                               name="last_name"
                               value="<?= e($lastName) ?>"
                               required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="student_number">
                            Student Number
                        </label>
                        <input type="text" id="student_number"
                               name="student_number"
                               value="<?= e($studentNumber) ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label for="year_level">Year Level</label>
                        <select id="year_level"
                                name="year_level" required>
                            <option value="">Select Year</option>
                            <?php
                                $yearLevels = [
                                    1 => "1st Year",
                                    2 => "2nd Year",
                                    3 => "3rd Year",
                                    4 => "4th Year"
                                ];
                            ?>

                            <?php foreach ($yearLevels as $value => $label): ?>
                                <option value="<?= $value ?>"
                                    <?= $yearLevel == $value ? "selected" : "" ?>>
                                    <?= $label ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="program">Program</label>
                    <input type="text" id="program"
                           name="program"
                           placeholder="ex. BS Information Technology"
                           value="<?= e($program) ?>"
                           required>
                </div>

                <div class="form-group">
                    <label for="email">PCU Email</label>
                    <input type="email" id="email"
                           name="email"
                           value="<?= e($email) ?>"
                           maxlength="190" autocomplete="email"
                           placeholder="student@pcu.edu.ph" required>
                    <p id="email-status" class="registration-email-status" role="status"><?= $verified ? '✓ Email verified' : 'Verify your university email before creating your account.' ?></p>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-field">
                            <input type="password" id="password"
                               name="password" minlength="8"
                               autocomplete="new-password"
                               required>
                            <button type="button" class="password-toggle" aria-controls="password" aria-label="Show password" aria-pressed="false" hidden>
                                <svg class="password-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="password-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8M6.5 6.5C3.6 8.7 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.5-1.7"/></svg>
                            </button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">
                            Confirm Password
                        </label>
                        <div class="password-field">
                            <input type="password"
                               id="confirm_password"
                               name="confirm_password"
                               minlength="8"
                               autocomplete="new-password"
                               required>
                            <button type="button" class="password-toggle" aria-controls="confirm_password" aria-label="Show confirm password" aria-pressed="false" hidden>
                                <svg class="password-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="password-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8M6.5 6.5C3.6 8.7 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.5-1.7"/></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <label class="terms-checkbox">
                    <input type="checkbox" name="agree" <?= $agreed ? 'checked' : '' ?> required>
                    I agree to the Terms & Conditions
                    and Privacy Policy
                </label>

                <div id="verification-panel" class="registration-verification-panel" hidden>
                    <h3>Verify your PCU email</h3>
                    <p id="verification-recipient"></p>
                    <div id="verification-message" class="registration-verification-message" role="status" aria-live="polite"></div>
                    <button type="button" class="login-button" id="send-code">Send Verification Code</button>
                    <div id="code-panel" hidden>
                        <div class="form-group">
                            <label for="verification-code">Verification Code</label>
                            <input type="text" id="verification-code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="------" disabled>
                        </div>
                        <button type="button" class="login-button" id="verify-code">Verify Email</button>
                        <p class="verification-hint">Code expires in 5 minutes. Wait 60 seconds before requesting another code.</p>
                    </div>
                    <button type="button" class="verification-back" id="close-verification">Back to registration</button>
                </div>
                <button type="<?= $verified ? 'submit' : 'button' ?>" class="login-button" id="registration-action" <?= $verified ? '' : 'disabled' ?>><?= $verified ? 'Create Account' : 'Verify Email' ?></button>
                <noscript><p class="verification-hint">Please enable JavaScript to verify your email and create an account.</p></noscript>
            </form>

            <p class="register-link">
                Already registered?
                <a href="login.php">Sign In</a>
            </p>
        </div>

    </main>

</body>
</html>
