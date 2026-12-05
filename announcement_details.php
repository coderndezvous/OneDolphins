<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/announcement_categories.php";

$activePage = "announcements";

$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(404);
    exit("Announcement not found.");
}

$categorySql = odAnnouncementEffectiveCategorySql();
$stmt = $pdo->prepare(
    "SELECT a.*, $categorySql AS effective_category
     FROM announcements a LEFT JOIN organizations g ON g.id = a.organization_id
     WHERE a.id = :id LIMIT 1"
);

$stmt->execute(["id" => $id]);
$announcement = $stmt->fetch();

if (!$announcement) {
    http_response_code(404);
    exit("Announcement not found.");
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

    <title>
        <?= e($announcement["title"]) ?> | OneDolphins
    </title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=6">
    <link rel="stylesheet" href="/OneDolphins/assets/css/announcement-details.css?v=1">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <div class="od-announcement-page">
            <a href="announcements.php" class="od-ann-back">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7M5 12h14"/></svg>
                Back to Announcements
            </a>

            <article class="od-announcement-article" aria-labelledby="od-ann-title">
                <header class="od-ann-hero">
                    <div class="od-ann-kicker">
                        <span class="od-ann-hero-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 9v6h4l11 4V5L7 9H3zm4 6 2 6h3l-2-5m11-6v4"/></svg></span>
                        <span>Campus announcements</span>
                        <span class="od-ann-category"><?= e($announcement["effective_category"] === "Organization" ? $announcement["author"] : $announcement["effective_category"]) ?></span>
                    </div>
                    <h1 id="od-ann-title"><?= e($announcement["title"]) ?></h1>
                </header>
                <div class="od-ann-meta">
                    <div class="od-ann-meta-item">
                        <span class="od-ann-meta-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/></svg></span>
                        <div><span class="od-ann-meta-label">Posted by</span><strong><?= e($announcement["author"]) ?></strong></div>
                    </div>
                    <div class="od-ann-meta-item">
                        <span class="od-ann-meta-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 11h18"/></svg></span>
                        <div><span class="od-ann-meta-label">Published on</span><time datetime="<?= e(date('Y-m-d', strtotime($announcement['created_at']))) ?>"><?= e(date('F j, Y', strtotime($announcement['created_at']))) ?></time></div>
                    </div>
                </div>
                <section class="od-ann-message" aria-labelledby="od-ann-message-title">
                    <h2 id="od-ann-message-title">Announcement details</h2>
                    <div class="od-ann-content"><?= nl2br(e($announcement["content"])) ?></div>
                </section>
                <footer class="od-ann-footer">
                    <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg> OneDolphins · Campus announcements</span>
                    <a href="announcements.php">View all announcements <span aria-hidden="true">→</span></a>
                </footer>
            </article>
        </div>

    </main>

</div>

</body>
</html>
