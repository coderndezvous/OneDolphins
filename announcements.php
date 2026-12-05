<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/announcement_categories.php";


$activePage = "announcements";

$category = $_GET["category"] ?? "All";

$categories = [
    "All",
    "PCU",
    "Computer Society",
    "USG",
    "AWS"
];

if (!in_array($category, $categories, true)) {
    $category = "All";
}

// Use the linked organization to classify older posts saved as "Organization".
$categorySql = odAnnouncementEffectiveCategorySql();
$sql = "SELECT a.*, $categorySql AS effective_category
        FROM announcements a
        LEFT JOIN organizations g ON g.id = a.organization_id";
if ($category === "All") {
    $stmt = $pdo->query($sql . " ORDER BY a.created_at DESC, a.id DESC");
} else {
    $stmt = $pdo->prepare($sql . " WHERE ($categorySql) = :category
        ORDER BY a.created_at DESC, a.id DESC");
    $stmt->execute(["category" => $category]);
}

$announcements = $stmt->fetchAll();

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}
function odAnnouncementIcon(string $name): string {
    $paths = [
        'megaphone' => '<path d="M3 9h4l12-5v16l-12-5H3zM7 15l2 6h3l-2-5M22 9v6"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'news' => '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 7h8m-8 5h8m-8 5h5"/>'
    ];
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? $paths['news']) . '</svg>';
}
$count = count($announcements);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Announcements | OneDolphins</title>

    <link rel="stylesheet"
      href="/OneDolphins/assets/css/style.css?v=7">
    <link rel="stylesheet"
      href="/OneDolphins/assets/css/dashboard.css?v=7">
    <link rel="stylesheet" href="/OneDolphins/assets/css/announcements-ui.css?v=1">
</head>
<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">
        <div class="od-news">
            <header class="od-news-hero">
                <div class="od-news-hero-copy">
                    <div class="od-news-eyebrow">STUDENT PORTAL <span></span> CAMPUS NEWS</div>
                    <h1>Announcements</h1>
                    <p>Stay in the loop with the latest university news, important notices, and updates from student organizations.</p>
                </div>
                <div class="od-news-hero-stat">
                    <div class="od-news-hero-icon"><?= odAnnouncementIcon('megaphone') ?></div>
                    <div>
                        <strong><?= $count ?></strong>
                        <span><?= $category === 'All' ? 'Published announcements' : 'Announcements in ' . e($category) ?></span>
                    </div>
                </div>
            </header>

            <section class="od-news-feed" aria-labelledby="od-news-feed-title">
                <div class="od-news-heading">
                    <div>
                        <h2 id="od-news-feed-title">Latest announcements</h2>
                        <p>Official updates from PCU and student organizations.</p>
                    </div>
                    <span class="od-news-order"><?= odAnnouncementIcon('calendar') ?> Newest first</span>
                </div>
                <nav class="od-news-filters" aria-label="Announcement categories">
                    <?php foreach ($categories as $item): ?>
                        <a href="announcements.php?<?= e(http_build_query(['category' => $item])) ?>"
                           class="od-news-filter<?= $category === $item ? ' is-active' : '' ?>"
                           <?= $category === $item ? 'aria-current="page"' : '' ?>><?= e($item) ?></a>
                    <?php endforeach; ?>
                </nav>
                <div class="od-news-results">
                    <span><?= $category === 'All' ? 'All announcements' : e($category) . ' announcements' ?></span>
                    <span><?= $count ?> <?= $count === 1 ? 'result' : 'results' ?></span>
                </div>

                <?php if (empty($announcements)): ?>
                    <div class="od-news-empty">
                        <div class="od-news-empty-icon"><?= odAnnouncementIcon('megaphone') ?></div>
                        <h3>No announcements yet</h3>
                        <p><?= $category === 'All' ? 'New campus announcements will appear here when they are published.' : 'No announcements have been published in this category yet.' ?></p>
                        <?php if ($category !== 'All'): ?>
                            <a class="od-news-link" href="announcements.php">View all announcements <?= odAnnouncementIcon('arrow') ?></a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="od-news-list">
                        <?php foreach ($announcements as $announcement):
                            $label = $announcement['effective_category'];
                            if ($label === 'Organization') $label = $announcement['author'];
                            $date = strtotime($announcement['created_at']);
                            $preview = mb_strimwidth(trim((string)$announcement['content']), 0, 220, '…', 'UTF-8');
                        ?>
                            <article class="od-news-card">
                                <div class="od-news-card-icon"><?= odAnnouncementIcon('news') ?></div>
                                <div class="od-news-card-body">
                                    <div class="od-news-card-meta">
                                        <span class="od-news-category"><?= e($label) ?></span>
                                        <time datetime="<?= e(date('Y-m-d', $date)) ?>"><?= odAnnouncementIcon('calendar') ?> <?= e(date('F j, Y', $date)) ?></time>
                                    </div>
                                    <h3><?= e($announcement['title']) ?></h3>
                                    <p class="od-news-author">Posted by <strong><?= e($announcement['author']) ?></strong></p>
                                    <p class="od-news-preview"><?= e($preview) ?></p>
                                    <a class="od-news-link" href="announcement_details.php?id=<?= (int)$announcement['id'] ?>" aria-label="Read full announcement: <?= e($announcement['title']) ?>">Read full announcement <?= odAnnouncementIcon('arrow') ?></a>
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
