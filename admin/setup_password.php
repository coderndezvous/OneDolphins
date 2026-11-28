<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../config/database.php";

header("Cache-Control: no-store, private");
header("Referrer-Policy: no-referrer");
header("X-Content-Type-Options: nosniff");

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["setup_csrf"])) {
    $_SESSION["setup_csrf"] = bin2hex(random_bytes(32));
}

$error = "";
$success = false;

$token = $_SERVER["REQUEST_METHOD"] === "POST"
    ? ($_POST["token"] ?? "")
    : ($_GET["token"] ?? "");

if (!is_string($token) ||
    !preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400);
    exit("Invalid password setup link.");
}

$tokenHash = hash("sha256", $token);

// Check for an unexpired token.
$stmt = $pdo->prepare(
    "SELECT
        aps.user_id,
        u.email,
        u.first_name
     FROM admin_password_setups aps
     JOIN users u ON u.id = aps.user_id
     JOIN admin_roles ar ON ar.user_id = u.id
     WHERE aps.token_hash = :token_hash
       AND aps.expires_at > NOW()
       AND u.role = 'admin'
     LIMIT 1"
);

$stmt->execute([
    "token_hash" => $tokenHash
]);

$invitation = $stmt->fetch();

if (!$invitation) {
    http_response_code(400);
    exit("This setup link is invalid or expired.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrf = $_POST["csrf_token"] ?? "";

    if (!is_string($csrf) ||
        !hash_equals($_SESSION["setup_csrf"], $csrf)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    $password = $_POST["password"] ?? "";
    $confirmPassword = $_POST["confirm_password"] ?? "";

    if (!is_string($password) ||
        !is_string($confirmPassword)) {

        $error = "Invalid password input.";

    } elseif (
        strlen($password) < 12 ||
        strlen($password) > 1024
    ) {

        $error =
            "Password must contain at least 12 characters.";

    } elseif ($password !== $confirmPassword) {

        $error = "Passwords do not match.";

    } elseif (strlen($password) > 72) {

        // Required while using bcrypt-compatible
        // password hashing configurations.
        $error =
            "Password must not exceed 72 bytes.";

    } else {

        try {
            $pdo->beginTransaction();

            // Lock the token row to prevent reuse.
            $lock = $pdo->prepare(
                "SELECT
                    aps.user_id
                 FROM admin_password_setups aps
                 JOIN users u ON u.id = aps.user_id
                 JOIN admin_roles ar
                    ON ar.user_id = u.id
                 WHERE aps.token_hash = :token_hash
                   AND aps.expires_at > NOW()
                   AND u.role = 'admin'
                 FOR UPDATE"
            );

            $lock->execute([
                "token_hash" => $tokenHash
            ]);

            $lockedInvitation = $lock->fetch();

            if (!$lockedInvitation) {
                throw new RuntimeException(
                    "The setup link has expired or was already used."
                );
            }

            $hash = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            // Set the administrator's password.
            $update = $pdo->prepare(
                "UPDATE users
                 SET password_hash = :password_hash
                 WHERE id = :user_id
                   AND role = 'admin'"
            );

            $update->execute([
                "password_hash" => $hash,
                "user_id" => $lockedInvitation["user_id"]
            ]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException(
                    "Unable to set the administrator password."
                );
            }

            // Consume the one-time token.
            $delete = $pdo->prepare(
                "DELETE FROM admin_password_setups
                 WHERE user_id = :user_id
                   AND token_hash = :token_hash"
            );

            $delete->execute([
                "user_id" => $lockedInvitation["user_id"],
                "token_hash" => $tokenHash
            ]);

            if ($delete->rowCount() !== 1) {
                throw new RuntimeException(
                    "Unable to consume the setup token."
                );
            }

            $pdo->commit();

            unset($_SESSION["setup_csrf"]);

            $success = true;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $error = "Password setup failed or link expired.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Administrator Password Setup | OneDolphins</title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css">
    <link rel="stylesheet" href="/OneDolphins/assets/css/password-toggle.css?v=1">
    <script src="/OneDolphins/assets/js/password-toggle.js?v=1" defer></script>
</head>

<body class="login-page">

    <main class="login-container">

        <div class="login-box">

            <div class="login-heading">
                <h2>OneDolphins</h2>
                <h1>Administrator Password Setup</h1>
            </div>

            <?php if ($success): ?>

                <div class="alert-success">
                    Password created successfully.
                    You can now sign in.
                </div>

                <p>
                    <a href="/OneDolphins/admin/login.php">
                        Continue to Administrator Login
                    </a>
                </p>

            <?php else: ?>

                <p>
                    Welcome,
                    <?= e($invitation["first_name"]) ?>.
                    Choose your administrator password.
                </p>

                <?php if ($error !== ""): ?>
                    <div class="alert-error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="POST" class="admin-form">

                    <input type="hidden"
                           name="token"
                           value="<?= e($token) ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e($_SESSION["setup_csrf"]) ?>">

                    <div class="form-group">
                        <label for="password">
                            New Password
                        </label>

                        <div class="password-field">
                            <input type="password"
                               id="password"
                               name="password"
                               minlength="12"
                               maxlength="72"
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
                               minlength="12"
                               maxlength="72"
                               autocomplete="new-password"
                               required>
                            <button type="button" class="password-toggle" aria-controls="confirm_password" aria-label="Show confirm password" aria-pressed="false" hidden>
                                <svg class="password-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="password-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8M6.5 6.5C3.6 8.7 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.5-1.7"/></svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit"
                            class="admin-primary-btn">
                        Set Password
                    </button>

                </form>

            <?php endif; ?>

        </div>

    </main>

</body>
</html>