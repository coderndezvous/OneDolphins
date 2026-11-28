<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";

$activePage = "notifications";
$userId = (int)$_SESSION["user_id"];

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["notification_csrf"])) {
    $_SESSION["notification_csrf"] =
        bin2hex(random_bytes(32));
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["notification_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "mark_read") {

        $id = filter_var(
            $_POST["notification_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$id || $id < 1) {
            http_response_code(400);
            exit("Invalid notification.");
        }

        $stmt = $pdo->prepare(
            "UPDATE notifications
             SET is_read = 1
             WHERE id = :id
               AND user_id = :user_id"
        );

        $stmt->execute([
            "id" => $id,
            "user_id" => $userId
        ]);

    } elseif ($action === "mark_all_read") {

        $stmt = $pdo->prepare(
            "UPDATE notifications
             SET is_read = 1
             WHERE user_id = :user_id
               AND is_read = 0"
        );

        $stmt->execute(["user_id" => $userId]);

    } else {
        http_response_code(400);
        exit("Invalid action.");
    }

    header("Location: notifications.php");
    exit;
}

$stmt = $pdo->prepare(
    "SELECT id, title, message, type,
            related_url, is_read, created_at
     FROM notifications
     WHERE user_id = :user_id
     ORDER BY created_at DESC, id DESC
     LIMIT 100"
);

$stmt->execute(["user_id" => $userId]);
$notifications = $stmt->fetchAll();

$countStmt = $pdo->prepare(
    "SELECT COUNT(*)
     FROM notifications
     WHERE user_id = :user_id
       AND is_read = 0"
);

$countStmt->execute(["user_id" => $userId]);
$unreadCount = (int)$countStmt->fetchColumn();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Notifications | OneDolphins</title>
    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css">
    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css">
</head>

<body class="dashboard-page">
<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <section class="module-banner">
            <h1>My Notifications</h1>
            <p>
                Stay updated on event registrations
                and attendance confirmations.
            </p>
        </section>

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>
                    Notifications
                    (<?= $unreadCount ?> unread)
                </h2>

                <?php if ($unreadCount > 0): ?>
                    <form method="POST">
                        <input type="hidden"
                               name="csrf_token"
                               value="<?= e(
                                   $_SESSION["notification_csrf"]
                               ) ?>">
                        <input type="hidden"
                               name="action"
                               value="mark_all_read">

                        <button type="submit"
                                class="admin-secondary-btn">
                            Mark All as Read
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <?php if (empty($notifications)): ?>

                <div class="empty-state">
                    <h3>No Notifications Yet</h3>
                    <p>
                        Notifications will appear here
                        when you register for events
                        or check in.
                    </p>
                </div>

            <?php else: ?>

                <div class="notification-list">

                    <?php foreach ($notifications as $note): ?>

                        <article class="notification-item
                            <?= (int)$note["is_read"] === 0
                                ? 'notification-unread'
                                : '' ?>">

                            <div class="notification-content">

                                <h3><?= e($note["title"]) ?></h3>

                                <p><?= e($note["message"]) ?></p>

                                <small>
                                    <?= e($note["created_at"]) ?>
                                </small>

                                <?php if ($note["related_url"]): ?>
                                    <p>
                                        <a href="<?= e(
                                            $note["related_url"]
                                        ) ?>">
                                            View Details
                                        </a>
                                    </p>
                                <?php endif; ?>

                            </div>

                            <?php if ((int)$note["is_read"] === 0): ?>

                                <form method="POST">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= e(
                                               $_SESSION["notification_csrf"]
                                           ) ?>">

                                    <input type="hidden"
                                           name="action"
                                           value="mark_read">

                                    <input type="hidden"
                                           name="notification_id"
                                           value="<?= (int)$note["id"] ?>">

                                    <button type="submit"
                                            class="admin-secondary-btn">
                                        Mark Read
                                    </button>

                                </form>

                            <?php endif; ?>

                        </article>

                    <?php endforeach; ?>

                </div>

            <?php endif; ?>

        </section>

    </main>
</div>
</body>
</html>
