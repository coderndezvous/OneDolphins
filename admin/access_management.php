<?php
require_once __DIR__ . "/auth.php";
requireAdminRole(["super_admin"]);

require_once __DIR__ . "/../includes/audit.php";

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["access_csrf"])) {
    $_SESSION["access_csrf"] = bin2hex(random_bytes(32));
}

$error = "";
$notice = $_GET["notice"] ?? "";

$setupLink = $_SESSION["new_admin_setup_link"] ?? null;
unset($_SESSION["new_admin_setup_link"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["access_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    
$action = $_POST["action"] ?? "";

try {
    $pdo->beginTransaction();

    if ($action === "create_admin") {

        $firstName = trim(
            (string)($_POST["first_name"] ?? "")
        );

        $lastName = trim(
            (string)($_POST["last_name"] ?? "")
        );

        $email = strtolower(trim(
            (string)($_POST["email"] ?? "")
        ));

        $newRole = $_POST["role"] ?? "";

        if (
            $firstName === "" ||
            $lastName === "" ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            throw new RuntimeException(
                "Enter a valid name and email address."
            );
        }

        if (
            mb_strlen($firstName) > 100 ||
            mb_strlen($lastName) > 100 ||
            strlen($email) > 190
        ) {
            throw new RuntimeException(
                "Administrator information is too long."
            );
        }

        if (!in_array(
            $newRole,
            [
                "super_admin",
                "event_admin",
                "announcement_admin"
            ],
            true
        )) {
            throw new RuntimeException(
                "Invalid administrator role."
            );
        }

        $check = $pdo->prepare(
            "SELECT id FROM users
             WHERE email = :email
             LIMIT 1"
        );

        $check->execute([
            "email" => $email
        ]);

        if ($check->fetch()) {
            throw new RuntimeException(
                "An account with this email already exists."
            );
        }

        // Generate an unknown initial password.
        $randomPassword = bin2hex(random_bytes(32));

        $passwordHash = password_hash(
            $randomPassword,
            PASSWORD_DEFAULT
        );

        // Create the administrator account.
        $insert = $pdo->prepare(
            "INSERT INTO users
                (
                    first_name,
                    last_name,
                    student_number,
                    year_level,
                    program,
                    email,
                    password_hash,
                    role
                )
             VALUES
                (
                    :first_name,
                    :last_name,
                    NULL,
                    NULL,
                    NULL,
                    :email,
                    :password_hash,
                    'admin'
                )"
        );

        $insert->execute([
            "first_name" => $firstName,
            "last_name" => $lastName,
            "email" => $email,
            "password_hash" => $passwordHash
        ]);

        $newUserId = (int)$pdo->lastInsertId();

        // Assign the selected administrator role.
        $roleStmt = $pdo->prepare(
            "INSERT INTO admin_roles (user_id, role)
             VALUES (:user_id, :role)"
        );

        $roleStmt->execute([
            "user_id" => $newUserId,
            "role" => $newRole
        ]);

        // Create a one-time password setup token.
        $setupToken = bin2hex(random_bytes(32));

        $setupTokenHash = hash(
            "sha256",
            $setupToken
        );

        $setupStmt = $pdo->prepare(
            "INSERT INTO admin_password_setups
                (user_id, token_hash, expires_at)
             VALUES
                (
                    :user_id,
                    :token_hash,
                    DATE_ADD(NOW(), INTERVAL 1 HOUR)
                )"
        );

        $setupStmt->execute([
            "user_id" => $newUserId,
            "token_hash" => $setupTokenHash
        ]);

        // Log the administrator creation.
        writeAudit(
            $pdo,
            (int)$admin["id"],
            "admin.account_create",
            "user",
            $newUserId,
            [
                "email" => $email,
                "role" => $newRole
            ]
        );

    } elseif ($action === "change_role") {

    
            $userId = filter_var(
                $_POST["user_id"] ?? null,
                FILTER_VALIDATE_INT
            );

            $newRole = $_POST["role"] ?? "";

            if (!$userId || $userId < 1 ||
                !in_array(
                    $newRole,
                    [
                        "super_admin",
                        "event_admin",
                        "announcement_admin",
                        "revoke"
                    ],
                    true
                )) {
                throw new RuntimeException(
                    "Invalid role change request."
                );
            }

            if ($userId === (int)$admin["id"]) {
                throw new RuntimeException(
                    "You cannot change your own administrator role."
                );
            }

            // Lock the target account during the change.
            $stmt = $pdo->prepare(
                "SELECT u.id, u.role AS account_role,
                        ar.role AS admin_role
                 FROM users u
                 LEFT JOIN admin_roles ar
                    ON ar.user_id = u.id
                 WHERE u.id = :id
                 FOR UPDATE"
            );

            $stmt->execute(["id" => $userId]);
            $target = $stmt->fetch();

            if (!$target ||
                $target["account_role"] !== "admin" || $target["admin_role"] === null) {
                throw new RuntimeException(
                    "Administrator account not found."
                );
            }

            $oldRole = $target["admin_role"];

            if ($newRole === "revoke") {

            
                // Invalidate any unused administrator setup link.
                $clearSetup = $pdo->prepare(
                    "DELETE FROM admin_password_setups
                    WHERE user_id = :user_id"
                );

                $clearSetup->execute([
                    "user_id" => $userId
                ]);


                // Revert account to student access.
                // Foreign keys clear event assignments.
                $stmt = $pdo->prepare(
                    "DELETE FROM admin_roles
                     WHERE user_id = :id"
                );
                $stmt->execute(["id" => $userId]);

                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET role = 'student'
                     WHERE id = :id"
                );
                $stmt->execute(["id" => $userId]);

            } else {

                if ($oldRole !== $newRole) {
                    $stmt = $pdo->prepare(
                        "DELETE FROM event_admin_assignments
                        WHERE admin_id = :id"
                    );

                    $stmt->execute([
                        "id" => $userId
                    ]);
                }

                $stmt = $pdo->prepare(
                    "INSERT INTO admin_roles (user_id, role)
                     VALUES (:id, :role)
                     ON DUPLICATE KEY UPDATE
                        role = VALUES(role)"
                );

                $stmt->execute([
                    "id" => $userId,
                    "role" => $newRole
                ]);
            }

            writeAudit(
                $pdo,
                (int)$admin["id"],
                "admin.role_change",
                "user",
                $userId,
                [
                    "old_role" => $oldRole,
                    "new_role" => $newRole
                ]
            );

        } elseif (
            $action === "assign_event" ||
            $action === "remove_event"
        ) {

            $userId = filter_var(
                $_POST["user_id"] ?? null,
                FILTER_VALIDATE_INT
            );

            $eventId = filter_var(
                $_POST["event_id"] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$userId || $userId < 1 ||
                !$eventId || $eventId < 1) {
                throw new RuntimeException(
                    "Invalid event assignment."
                );
            }

            // Confirm the target is currently an Event Admin.
            $stmt = $pdo->prepare(
                "SELECT u.id
                 FROM users u
                 JOIN admin_roles ar
                    ON ar.user_id = u.id
                 WHERE u.id = :id
                   AND u.role = 'admin'
                   AND ar.role = 'event_admin'
                 FOR UPDATE"
            );

            $stmt->execute(["id" => $userId]);

            if (!$stmt->fetch()) {
                throw new RuntimeException(
                    "Selected user is not an Event Admin."
                );
            }

            $stmt = $pdo->prepare(
                "SELECT id FROM events WHERE id = :id"
            );
            $stmt->execute(["id" => $eventId]);

            if (!$stmt->fetch()) {
                throw new RuntimeException(
                    "Selected event does not exist."
                );
            }

            if ($action === "assign_event") {

                $stmt = $pdo->prepare(
                    "INSERT IGNORE INTO event_admin_assignments
                        (event_id, admin_id)
                     VALUES (:event_id, :admin_id)"
                );

                $auditAction = "admin.event_assign";

            } else {

                $stmt = $pdo->prepare(
                    "DELETE FROM event_admin_assignments
                     WHERE event_id = :event_id
                       AND admin_id = :admin_id"
                );

                $auditAction = "admin.event_unassign";
            }

            $stmt->execute([
                "event_id" => $eventId,
                "admin_id" => $userId
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    "No assignment was changed."
                );
            }

            writeAudit(
                $pdo,
                (int)$admin["id"],
                $auditAction,
                "event",
                $eventId,
                [
                    "event_id" => $eventId,
                    "assigned_admin_id" => $userId
                ]
            );

        } else {
            throw new RuntimeException(
                "Unknown management action."
            );
        }

        
            $pdo->commit();

            if ($action === "create_admin") {

                $_SESSION["new_admin_setup_link"] =
                    "http://localhost/OneDolphins/" .
                    "admin/setup_password.php?token=" .
                    urlencode($setupToken);

                header(
                    "Location: access_management.php?notice=created"
                );

            } else {

                header(
                    "Location: access_management.php?notice=saved"
                );
            }

            exit;


    } catch (Throwable $ex) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        if ($ex instanceof RuntimeException) {
            $error = $ex->getMessage();
        } else {
            error_log($ex->getMessage());
            $error = "Unable to update permissions.";
        }
    }
}

// Load current administrator accounts.
$admins = $pdo->query(
    "SELECT
        u.id,
        u.first_name,
        u.last_name,
        u.email,
        ar.role AS admin_role
     FROM users u
     LEFT JOIN admin_roles ar
        ON ar.user_id = u.id
     WHERE u.role = 'admin' AND ar.user_id IS NOT NULL
     ORDER BY u.last_name, u.first_name"
)->fetchAll();

// Only Event Admins can receive assignments.
$eventAdmins = $pdo->query(
    "SELECT u.id, u.first_name, u.last_name
     FROM users u
     JOIN admin_roles ar ON ar.user_id = u.id
     WHERE u.role = 'admin'
       AND ar.role = 'event_admin'
     ORDER BY u.last_name"
)->fetchAll();

$events = $pdo->query(
    "SELECT id, title, event_date
     FROM events
     ORDER BY event_date DESC"
)->fetchAll();

$assignments = $pdo->query(
    "SELECT
        a.event_id,
        a.admin_id,
        e.title,
        u.first_name,
        u.last_name
     FROM event_admin_assignments a
     JOIN events e ON e.id = a.event_id
     JOIN users u ON u.id = a.admin_id
     JOIN admin_roles ar ON ar.user_id = a.admin_id
     WHERE ar.role = 'event_admin'
       AND u.role = 'admin'
     ORDER BY e.title, u.last_name"
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Access Management | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "access_management.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <main class="dashboard-main">

        <section class="admin-welcome">
            <h1>Access Management</h1>
            <p>
                Manage administrator permissions
                and assigned events.
            </p>
        </section>

        <?php if ($notice === "saved"): ?>
            <div class="alert-success">
                Permissions updated successfully.
            </div>
        <?php endif; ?>

        
        <?php if ($notice === "created" && $setupLink): ?>

            <div class="alert-success">

                <strong>
                    Administrator account created successfully.
                </strong>

                <p>
                    Copy this password setup link and share it
                    privately with the intended administrator.
                    It expires in one hour and can be used once.
                </p>

                <input
                    type="text"
                    readonly
                    aria-label="One-time password setup link"
                    value="<?= e($setupLink) ?>"
                    style="width:100%;padding:12px;margin-top:12px;">

            </div>

        <?php endif; ?>

        <?php if ($error !== ""): ?>
            <div class="alert-error">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        
<!-- CREATE ADMINISTRATOR -->

<section class="admin-section">

    <div class="admin-section-heading">
        <h2>Create Administrator Account</h2>
    </div>

    <p>
        Create a new administrator and generate a
        one-time password setup link.
    </p>

    <form method="POST" class="admin-form">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION["access_csrf"]) ?>">

        <input type="hidden"
               name="action"
               value="create_admin">

        <div class="form-row">

            <div class="form-group">
                <label for="new_first_name">
                    First Name *
                </label>

                <input type="text"
                       id="new_first_name"
                       name="first_name"
                       maxlength="100"
                       autocomplete="off"
                       required>
            </div>

            <div class="form-group">
                <label for="new_last_name">
                    Last Name *
                </label>

                <input type="text"
                       id="new_last_name"
                       name="last_name"
                       maxlength="100"
                       autocomplete="off"
                       required>
            </div>

        </div>

        <div class="form-row">

            <div class="form-group">
                <label for="new_admin_email">
                    Email Address *
                </label>

                <input type="email"
                       id="new_admin_email"
                       name="email"
                       maxlength="190"
                       autocomplete="off"
                       required>
            </div>

            <div class="form-group">
                <label for="new_admin_role">
                    Administrator Role *
                </label>

                <select id="new_admin_role"
                        name="role"
                        required>

                    <option value="">
                        Select Role
                    </option>

                    <option value="event_admin">
                        Event Admin
                    </option>

                    <option value="announcement_admin">
                        Announcement Admin
                    </option>

                    <option value="super_admin">
                        Super Admin
                    </option>

                </select>
            </div>

        </div>

        <button type="submit"
                class="admin-primary-btn">
            Create Administrator
        </button>

    </form>

</section>

        <section class="admin-section">
            <h2>Administrator Roles</h2>

            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>Administrator</th>
                            <th>Email</th>
                            <th>Current Role</th>
                            <th>Change Role</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($admins as $user): ?>
                        <tr>
                            <td>
                                <?= e(
                                    $user["first_name"] . " " .
                                    $user["last_name"]
                                ) ?>
                            </td>

                            <td><?= e($user["email"]) ?></td>

                            <td>
                                <?= e(
                                    $user["admin_role"] ??
                                    "No permission assigned"
                                ) ?>
                            </td>

                            <td>
                                <?php if (
                                    (int)$user["id"] ===
                                    (int)$admin["id"]
                                ): ?>

                                    Your account (protected)

                                <?php else: ?>

                                    <form method="POST"
                                          class="access-inline-form"
                                          onsubmit="return confirm('Change this administrator account?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= e($_SESSION["access_csrf"]) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="change_role">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$user["id"] ?>">

                                        <select name="role" required>
                                            <option value="super_admin">
                                                Super Admin
                                            </option>
                                            <option value="event_admin">
                                                Event Admin
                                            </option>
                                            <option value="announcement_admin">
                                                Announcement Admin
                                            </option>
                                            <option value="revoke">
                                                Revoke Admin Access
                                            </option>
                                        </select>

                                        <button type="submit"
                                                class="admin-primary-btn">
                                            Save
                                        </button>
                                    </form>

                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <!-- EVENT ASSIGNMENTS -->
        <section class="admin-section">
            <h2>Assign Event to Event Admin</h2>

            <form method="POST" class="admin-form">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["access_csrf"]) ?>">

                <input type="hidden"
                       name="action"
                       value="assign_event">

                <div class="form-row">

                    <div class="form-group">
                        <label for="user_id">
                            Event Administrator
                        </label>

                        <select id="user_id"
                                name="user_id" required>
                            <option value="">
                                Select Administrator
                            </option>

                            <?php foreach ($eventAdmins as $user): ?>
                                <option value="<?= (int)$user["id"] ?>">
                                    <?= e(
                                        $user["first_name"] . " " .
                                        $user["last_name"]
                                    ) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="event_id">
                            Event
                        </label>

                        <select id="event_id"
                                name="event_id" required>
                            <option value="">
                                Select Event
                            </option>

                            <?php foreach ($events as $event): ?>
                                <option value="<?= (int)$event["id"] ?>">
                                    <?= e($event["title"]) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                </div>

                <button type="submit"
                        class="admin-primary-btn">
                    Assign Event
                </button>
            </form>
        </section>

        <!-- EXISTING ASSIGNMENTS -->
        <section class="admin-section">
            <h2>Current Event Assignments</h2>

            <div class="admin-table-wrap">
                <table class="admin-table">

                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Administrator</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php if (empty($assignments)): ?>
                        <tr>
                            <td colspan="3">
                                No event assignments.
                            </td>
                        </tr>
                    <?php else: ?>

                        <?php foreach ($assignments as $row): ?>
                            <tr>
                                <td><?= e($row["title"]) ?></td>

                                <td>
                                    <?= e(
                                        $row["first_name"] . " " .
                                        $row["last_name"]
                                    ) ?>
                                </td>

                                <td>
                                    <form method="POST"
                                          onsubmit="return confirm('Remove this event assignment?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= e($_SESSION["access_csrf"]) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="remove_event">

                                        <input type="hidden"
                                               name="event_id"
                                               value="<?= (int)$row["event_id"] ?>">

                                        <input type="hidden"
                                               name="user_id"
                                               value="<?= (int)$row["admin_id"] ?>">

                                        <button type="submit"
                                                class="admin-delete-btn">
                                            Remove
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

    </main>
</div>

</body>
</html>