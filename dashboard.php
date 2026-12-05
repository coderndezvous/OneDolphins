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
    <link rel="stylesheet" href="assets/css/student-dashboard-feed.css?v=20261205-1">
</head>
<body class="dashboard-page">

    <div class="dashboard-layout">

        <?php include __DIR__ . "/includes/sidebar.php"; ?>

        <main class="dashboard-main od-student-dashboard">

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

            <div class="od-feed-grid">
                <section class="od-feed-panel" aria-labelledby="od-upcoming-heading">
                    <header class="od-feed-heading">
                        <div class="od-feed-heading-icon od-feed-heading-icon--events" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18M8 15h3m3 0h2"/></svg>
                        </div>
                        <div class="od-feed-heading-copy">
                            <h2 id="od-upcoming-heading">Upcoming Events</h2>
                            <p>Find your next campus activity.</p>
                        </div>
                        <a class="od-feed-view-all" href="events.php" aria-label="View all events">View all <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a>
                    </header>
                    <?php if (empty($upcomingEvents)): ?>
                        <div class="od-feed-empty">
                            <div class="od-feed-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m6 5h6"/></svg></div>
                            <h3>No upcoming events yet</h3>
                            <p>New university and organization events will appear here when posted.</p>
                            <a class="od-feed-empty-link" href="events.php">Browse events <span aria-hidden="true">→</span></a>
                        </div>
                    <?php else: ?>
                        <div class="od-feed-items">
                            <?php foreach ($upcomingEvents as $event): ?>
                                <?php $eventTime = strtotime($event["event_date"]); ?>
                                <article class="od-feed-item od-feed-event">
                                    <div class="od-feed-calendar" aria-hidden="true">
                                        <span><?= e(date("M", $eventTime)) ?></span>
                                        <strong><?= e(date("d", $eventTime)) ?></strong>
                                    </div>
                                    <div class="od-feed-item-body">
                                        <span class="od-feed-organizer"><?= e($event["organizer"]) ?></span>
                                        <h3><?= e($event["title"]) ?></h3>
                                        <div class="od-feed-meta">
                                            <span><svg aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg><?= e(date("M d, Y · g:i A", $eventTime)) ?></span>
                                            <span><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg><?= e($event["location"]) ?></span>
                                        </div>
                                        <a class="od-feed-action" href="event_details.php?id=<?= (int)$event["id"] ?>">View / Register <span aria-hidden="true">→</span></a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="od-feed-panel" aria-labelledby="od-announcements-heading">
                    <header class="od-feed-heading">
                        <div class="od-feed-heading-icon od-feed-heading-icon--news" aria-hidden="true">
                            <svg viewBox="0 0 24 24"><path d="M3 9v6h4l11 4V5L7 9H3zm4 6 2 6h3l-2-5m11-6v4"/></svg>
                        </div>
                        <div class="od-feed-heading-copy">
                            <h2 id="od-announcements-heading">Recent Announcements</h2>
                            <p>Stay informed on campus news.</p>
                        </div>
                        <a class="od-feed-view-all" href="announcements.php" aria-label="View all announcements">View all <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a>
                    </header>
                    <?php if (empty($recentAnnouncements)): ?>
                        <div class="od-feed-empty">
                            <div class="od-feed-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 9v6h4l11 4V5L7 9H3zm4 6 2 6h3l-2-5m11-6v4"/></svg></div>
                            <h3>No announcements yet</h3>
                            <p>University and organization updates will be displayed here.</p>
                            <a class="od-feed-empty-link" href="announcements.php">Browse announcements <span aria-hidden="true">→</span></a>
                        </div>
                    <?php else: ?>
                        <div class="od-feed-items">
                            <?php foreach ($recentAnnouncements as $announcement): ?>
                                <article class="od-feed-item od-feed-news">
                                    <div class="od-feed-news-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 9v6h4l11 4V5L7 9H3zm4 6 2 6h3l-2-5m11-6v4"/></svg></div>
                                    <div class="od-feed-item-body">
                                        <span class="od-feed-organizer"><?= e($announcement["author"]) ?></span>
                                        <h3><?= e($announcement["title"]) ?></h3>
                                        <div class="od-feed-meta"><span><svg aria-hidden="true" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg><?= e(date("M d, Y", strtotime($announcement["created_at"]))) ?></span></div>
                                        <p class="od-feed-preview"><?= e(mb_strimwidth($announcement["content"], 0, 180, "...")) ?></p>
                                        <a class="od-feed-action" href="announcement_details.php?id=<?= (int)$announcement["id"] ?>">Read announcement <span aria-hidden="true">→</span></a>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

        </main>

    </div>

</body>
</html>
