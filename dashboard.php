<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";

$activePage = "dashboard";

$stmt = $pdo->prepare(
    "SELECT first_name, last_name, program, year_level
     FROM users WHERE id = :id LIMIT 1"
);

$stmt->execute([
    ":id" => $_SESSION["user_id"]
]);

$user = $stmt->fetch();

if (!$user) {
    $_SESSION = [];
    session_destroy();

    header("Location: login.php");
    exit;
}

// Get upcoming events.
$upcomingEvents = $pdo->query(
    "SELECT id, title, organizer, event_date, location
     FROM events
     WHERE archived_at IS NULL
     AND event_date >= NOW()
     ORDER BY event_date ASC, id ASC
     LIMIT 3"
)->fetchAll();

// Get recent announcements.
$recentAnnouncements = $pdo->query(
    "SELECT id, title, author, created_at, content
     FROM announcements
     ORDER BY created_at DESC, id DESC
     LIMIT 3"
)->fetchAll();

// Escape HTML output.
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
    <title>Dashboard | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=4">
    <link rel="stylesheet" href="assets/css/dashboard.css">
</head>
<body class="dashboard-page">

    <div class="dashboard-layout">

        <?php include __DIR__ . "/includes/sidebar.php"; ?>

        <main class="dashboard-main">

            <header class="dashboard-header">
                <h1>
                    Welcome back,
                    <?= e($user["first_name"]) ?>!
                </h1>
                <p>
                    Welcome to your OneDolphins
                    Student Portal.
                </p>
            </header>

            <section class="dashboard-grid">

                <div class="dashboard-card">
                    <h3>Student Information</h3>
                    <p>
                        <?= e($user["first_name"] . " " .
                              $user["last_name"]) ?>
                    </p>
                </div>

                <div class="dashboard-card">
                    <h3>Program</h3>
                    <p><?= e($user["program"]) ?></p>
                </div>

                <div class="dashboard-card">
                    <h3>Year Level</h3>
                    <p><?= (int) $user["year_level"] ?></p>
                </div>

            </section>

            <section class="dashboard-content">
    <h2>Upcoming Events</h2>

    <?php if (empty($upcomingEvents)): ?>

        <p>No upcoming events at the moment.</p>

    <?php else: ?>

        <div class="announcements-list">

            <?php foreach ($upcomingEvents as $event): ?>

                <article class="announcement-card">

                    <h3><?= e($event["title"]) ?></h3>

                    <p><?= e($event["organizer"]) ?></p>

                    <p>
                        <?= e(date(
                            "M d, Y - g:i A",
                            strtotime($event["event_date"])
                        )) ?>
                    </p>

                    <p><?= e($event["location"]) ?></p>

                    <a class="read-more"
                       href="event_details.php?id=<?= (int)$event["id"] ?>">
                        View / Register
                    </a>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <a class="event-register-btn" href="events.php">
        View All Events
    </a>

</section>

<section class="dashboard-content">
    <h2>Recent Announcements</h2>

    <?php if (empty($recentAnnouncements)): ?>

        <p>No announcements at the moment.</p>

    <?php else: ?>

        <div class="announcements-list">

            <?php foreach ($recentAnnouncements as $announcement): ?>

                <article class="announcement-card">

                    <h3><?= e($announcement["title"]) ?></h3>

                    <p><?= e($announcement["author"]) ?></p>

                    <p class="announcement-date">
                        <?= e(date(
                            "M d, Y",
                            strtotime($announcement["created_at"])
                        )) ?>
                    </p>

                    <p class="announcement-preview">
                        <?= e(mb_strimwidth(
                            $announcement["content"],
                            0,
                            180,
                            "..."
                        )) ?>
                    </p>

                    <a class="read-more"
                       href="announcement_details.php?id=<?= (int)$announcement["id"] ?>">
                        Read All
                    </a>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

    <a class="event-register-btn" href="announcements.php">
        View All Announcements
    </a>

</section>

        </main>

    </div>

</body>
</html>
