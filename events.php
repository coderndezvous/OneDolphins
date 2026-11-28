<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";


$activePage = "events";

$category = $_GET["category"] ?? "All";
$status = $_GET["status"] ?? "upcoming";

$allowedCategories = [
    "All",
    "University",
    "Organization"
];

if (!in_array($category, $allowedCategories, true)) {
    $category = "All";
}

if (!in_array($status, ["upcoming", "completed"], true)) {
    $status = "upcoming";
}

$sql = "SELECT * FROM events
        WHERE archived_at IS NULL";
$params = [];

if ($category !== "All") {
    $sql .= " AND category = :category";
    $params["category"] = $category;
}

if ($status === "upcoming") {
    $sql .= " AND event_date >= NOW()";
    $sql .= " ORDER BY event_date ASC";
} else {
    $sql .= " AND event_date < NOW()";
    $sql .= " ORDER BY event_date DESC";
}

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$events = $stmt->fetchAll();

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

function filterUrl($category, $status) {
    return "events.php?" . http_build_query([
        "category" => $category,
        "status" => $status
    ]);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">
    <title>Events | OneDolphins</title>
    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=6">
          <link rel="stylesheet" href="assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <h1 class="page-title">Events</h1>

        <section class="module-banner">
            <h2>Upcoming Events!</h2>
            <p>
                Discover, register for, and track
                university and organization events.
            </p>
        </section>

        <div class="filter-tabs">

            <?php foreach ($allowedCategories as $item): ?>
                <a href="<?= e(filterUrl($item, $status)) ?>"
                   class="filter-btn
                   <?= $category === $item ? 'active' : '' ?>">
                    <?= e($item === "All" ? "All" : $item . " Events") ?>
                </a>
            <?php endforeach; ?>

            <a href="<?= e(filterUrl($category, 'upcoming')) ?>"
               class="filter-btn
               <?= $status === 'upcoming' ? 'active' : '' ?>">
                Upcoming
            </a>

            <a href="<?= e(filterUrl($category, 'completed')) ?>"
               class="filter-btn
               <?= $status === 'completed' ? 'active' : '' ?>">
                Completed
            </a>

        </div>

        <section class="events-grid">

            <?php if (empty($events)): ?>

                <div class="empty-state">
                    <h3>No events found</h3>
                    <p>
                        There are currently no events
                        matching this filter.
                    </p>
                </div>

            <?php else: ?>

                <?php foreach ($events as $event): ?>

                    <article class="event-card">

                        <div class="event-image">

                            <?php if (!empty($event["image"])): ?>
                                <img
                                    src="/OneDolphins/<?= e($event["image"]) ?>"
                                    alt="<?= e($event["title"]) ?>">
                            <?php else: ?>
                                <div class="event-placeholder">
                                    OneDolphins Event
                                </div>
                            <?php endif; ?>

                            <span class="event-category">
                                <?= e($event["event_type"] ?: $event["category"]) ?>
                            </span>

                        </div>

                        <div class="event-card-body">

                            <h3><?= e($event["title"]) ?></h3>

                            <p class="event-organizer">
                                <?= e($event["organizer"]) ?>
                            </p>

                            <p>
                                📅
                                <?= date(
                                    "M d, Y",
                                    strtotime($event["event_date"])
                                ) ?>
                            </p>

                            <p>
                                🕘
                                <?= date(
                                    "g:i A",
                                    strtotime($event["event_date"])
                                ) ?>
                            </p>

                            <p>
                                📍 <?= e($event["location"]) ?>
                            </p>

                            <a class="event-register-btn"
                               href="event_details.php?id=<?= (int) $event["id"] ?>">
                                <?= $status === "upcoming"
                                    ? "View / Register"
                                    : "View Details" ?>
                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</div>

</body>
</html>
