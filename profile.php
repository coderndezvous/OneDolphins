<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/profile_picture_requests.php";

header("Cache-Control: no-store, private");

$activePage = "profile";
$userId = (int) $_SESSION["user_id"];

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["profile_csrf"])) {
    $_SESSION["profile_csrf"] = bin2hex(random_bytes(32));
}

$errors = [];
$notice = "";

// Load the currently authenticated student.
function loadStudent(PDO $pdo, int $id) {
    $stmt = $pdo->prepare(
        "SELECT
            id,
            first_name,
            last_name,
            student_number,
            program,
            year_level,
            email,
            role,
            password_hash,
            profile_picture
         FROM users
         WHERE id = :id
           AND role = 'student'
         LIMIT 1"
    );

    $stmt->execute(["id" => $id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

$user = loadStudent($pdo, $userId);

if (!$user) {
    http_response_code(403);
    exit("Access denied. Student account required.");
}

// Handle submissions.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["profile_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "update_picture") {
        try {
            submitProfilePictureRequest($pdo, $userId);
            $_SESSION['profile_notice'] = 'Your new profile picture has been sent to the administrators for verification. Your current photo will remain until it is approved.';
            $_SESSION['profile_picture_submitted'] = true;
            header('Location: profile.php');
            exit;
        } catch (DomainException $ex) {
            $errors[] = $ex->getMessage();
        } catch (Throwable $ex) {
            error_log($ex->getMessage());
            $errors[] = 'Unable to submit your profile picture. Please try again.';
        }

    } elseif ($action === "change_password") {

        $currentPassword =
            $_POST["current_password"] ?? "";

        $newPassword =
            $_POST["new_password"] ?? "";

        $confirmPassword =
            $_POST["confirm_password"] ?? "";

        if (
            !is_string($currentPassword) ||
            !is_string($newPassword) ||
            !is_string($confirmPassword)
        ) {
            $errors[] = "Invalid password input.";

        } elseif (!password_verify(
            $currentPassword,
            $user["password_hash"]
        )) {
            $errors[] = "Current password is incorrect.";

        } elseif (
            strlen($newPassword) < 12 ||
            strlen($newPassword) > 72
        ) {
            $errors[] =
                "New password must be 12–72 bytes long.";

        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = "New passwords do not match.";

        } elseif (password_verify(
            $newPassword,
            $user["password_hash"]
        )) {
            $errors[] =
                "Choose a password different from your current one.";

        } else {

            try {
                $hash = password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET password_hash = :password_hash
                     WHERE id = :id
                       AND role = 'student'
                       AND password_hash = :old_hash"
                );

                $stmt->execute([
                    "password_hash" => $hash,
                    "id" => $userId,
                    "old_hash" => $user["password_hash"]
                ]);

                if ($stmt->rowCount() !== 1) {
                    $errors[] =
                        "Password changed elsewhere. Please retry.";
                } else {
                    session_regenerate_id(true);
                    $_SESSION["profile_notice"] = "Password changed successfully.";
                    header("Location: profile.php");
                    exit;
                }

            } catch (Throwable $ex) {
                error_log($ex->getMessage());
                $errors[] = "Unable to change your password.";
            }
        }

    } else {
        http_response_code(400);
        $errors[] = "Invalid form action.";
    }

    // Reload data after failed submissions.
    $user = loadStudent($pdo, $userId);
}

// Show genuine success messages only after successful writes.
$notice = $_SESSION['profile_notice'] ?? '';
unset($_SESSION['profile_notice']);
$showApprovalPopup = !empty($_SESSION['profile_picture_submitted']);
unset($_SESSION['profile_picture_submitted']);
$pictureRequest = latestProfilePictureRequest($pdo, $userId);
$picturePending = ($pictureRequest['status'] ?? '') === 'pending';
$hasPhoto = validStudentPhotoName($user['profile_picture']) && is_file(studentPhotoDirectory() . '/' . $user['profile_picture']);
$yearLabels = [
    1 => "1st Year",
    2 => "2nd Year",
    3 => "3rd Year",
    4 => "4th Year"
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | OneDolphins</title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css">
    <link rel="stylesheet" href="/OneDolphins/assets/css/password-toggle.css?v=1">
    <link rel="stylesheet" href="/OneDolphins/assets/css/student-profile.css?v=2">
    <script src="/OneDolphins/assets/js/password-toggle.js?v=1" defer></script>
    <link rel="stylesheet" href="/OneDolphins/assets/css/profile-picture-approval.css?v=2">
    <script src="/OneDolphins/assets/js/profile-picture-approval.js?v=2" defer></script>
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main student-profile-page">

        <section class="profile-hero">
            <div class="profile-hero-identity">
                <div class="profile-avatar">
                    <?php if ($hasPhoto): ?>
                        <img src="/OneDolphins/profile_image.php?v=<?= e($user['profile_picture']) ?>" alt="Your profile picture">
                    <?php else: ?>
                    <?= e(strtoupper(
                        substr($user["first_name"], 0, 1) .
                        substr($user["last_name"], 0, 1)
                    )) ?>
                    <?php endif; ?>
                </div>

                <div class="profile-hero-info">
                    <h1>
                        <?= e(
                            $user["first_name"] . " " .
                            $user["last_name"]
                        ) ?>
                    </h1>

                    <p>
                        <?= e($user["program"]) ?>
                        ·
                        <?= e(
                            $yearLabels[(int)$user["year_level"]]
                            ?? "Year not set"
                        ) ?>
                    </p>

                    <span class="profile-role">
                        Student Account
                    </span>
                </div>
            </div>

            <details class="profile-hero-editor"<?= !empty($errors) && ($_POST['action'] ?? '') === 'update_picture' ? ' open' : '' ?>>
                <summary class="profile-edit-trigger">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m16 3 5 5M4 20l4.5-1 12-12a2 2 0 0 0-5-5l-12 12L4 20Z"/></svg>
                    <span class="profile-edit-label">Edit Profile</span>
                    <span class="profile-close-label">Close Editor</span>
                </summary>
                <div class="profile-hero-editor-panel">
                    <h2>Change profile picture</h2>
                    <p class="profile-editor-description">Administrator approval required. Submit a new photo for verification; your current photo will remain visible until approved. Your official student details remain read-only.</p>
                <?php if ($picturePending): ?>
                    <p class="od-picture-status od-picture-pending">Your photo is awaiting verification. You can submit another after this request is reviewed.</p>
                <?php else: ?>
                <form method="POST" enctype="multipart/form-data" class="admin-form profile-photo-form profile-hero-photo-form">
                    <input type="hidden" name="action" value="update_picture">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['profile_csrf']) ?>">
                    <div class="profile-photo-controls">
                        <div class="form-group">
                            <label for="profile_picture">Choose a profile picture</label>
                            <input type="file" id="profile_picture" name="profile_picture" accept="image/png,image/jpeg" required>
                        </div>
                        <p class="profile-note">JPG or PNG, up to 2 MB and 2048 × 2048 pixels.</p>
                        <button type="submit" class="admin-primary-btn">Submit for Verification</button>
                    </div>
                </form>
                <?php endif; ?>
                </div>
            </details>
        </section>

        <?php if ($picturePending): ?>
            <div class="od-picture-status od-picture-pending" role="status"><strong>Profile picture awaiting verification</strong><br>Your current photo stays visible until the request is approved.</div>
        <?php elseif (($pictureRequest['status'] ?? '') === 'declined'): ?>
            <div class="od-picture-status od-picture-declined" role="status"><strong>Profile picture declined</strong><br><?= e($pictureRequest['decline_reason']) ?>. You may submit a different photo.</div>
        <?php endif; ?>
        <?php if ($showApprovalPopup): ?>
            <dialog id="od-picture-submitted" class="od-picture-dialog" aria-labelledby="od-picture-dialog-title">
                <div class="od-picture-dialog-icon" aria-hidden="true">&#10003;</div>
                <h2 id="od-picture-dialog-title">Submitted for verification</h2>
                <p>Your new profile picture has been sent to the administrators for verification. Your current photo will remain until it is approved.</p>
                <form method="dialog"><button class="admin-primary-btn" autofocus>Okay</button></form>
            </dialog>
        <?php endif; ?>
        <?php if ($notice !== ""): ?>
            <div class="alert-success">
                <?= e($notice) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="admin-section">
            <div class="admin-section-heading profile-heading">
                <h2>Account Information</h2>
                <span class="profile-readonly">Read-only</span>
            </div>
            <div class="profile-details-grid">
                <?php foreach ([
                    'First Name' => $user['first_name'],
                    'Last Name' => $user['last_name'],
                    'Student Number' => $user['student_number'],
                    'Email Address' => $user['email'],
                    'Year Level' => $yearLabels[(int)$user['year_level']] ?? 'Year not set',
                    'Program' => $user['program']
                ] as $label => $value): ?>
                    <div class="profile-detail">
                        <span><?= e($label) ?></span>
                        <strong><?= e($value === null || $value === '' ? 'Not set' : $value) ?></strong>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="profile-note">Your official student information is read-only. Contact the appropriate university office if any details need correction.</p>
        </section>

        <!-- PASSWORD CHANGE -->

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>Change Password</h2>
            </div>

            <p class="profile-note">
                Use a unique password containing
                at least 12 characters.
            </p>

            <form method="POST" class="admin-form">

                <input type="hidden"
                       name="action"
                       value="change_password">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["profile_csrf"]) ?>">

                <div class="form-group">
                    <label for="current_password">
                        Current Password
                    </label>

                    <div class="password-field">
<input type="password"
                           id="current_password"
                           name="current_password"
                           autocomplete="current-password"
                           required>
<button type="button" class="password-toggle" aria-controls="current_password" aria-label="Show current password" aria-pressed="false" hidden>
                                <svg class="password-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="password-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8M6.5 6.5C3.6 8.7 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.5-1.7"/></svg>
                            </button>
</div>
                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label for="new_password">
                            New Password
                        </label>

                        <div class="password-field">
<input type="password"
                               id="new_password"
                               name="new_password"
                               minlength="12"
                               maxlength="72"
                               autocomplete="new-password"
                               required>
<button type="button" class="password-toggle" aria-controls="new_password" aria-label="Show new password" aria-pressed="false" hidden>
                                <svg class="password-eye" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg class="password-eye-off" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.9 5.2A11 11 0 0 1 12 5c6.4 0 10 7 10 7a16 16 0 0 1-3 3.8M6.5 6.5C3.6 8.7 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5.5-1.7"/></svg>
                            </button>
</div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">
                            Confirm New Password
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

                </div>

                <button type="submit"
                        class="admin-primary-btn">
                    Change Password
                </button>

            </form>

        </section>

    </main>

</div>

</body>
</html>