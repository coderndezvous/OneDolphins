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
        ENT_QUOTES | ENT_SUBSTITUTE,
        "UTF-8"
    );
}

function filterUrl($category, $status) {
    return "events.php?" . http_build_query([
        "category" => $category,
        "status" => $status
    ]);
}
$eventCount = count($events);
$statusLabel = $status === 'upcoming' ? 'Upcoming' : 'Completed';
$categoryLabels = ['All' => 'All event types', 'University' => 'University events', 'Organization' => 'Organization events'];

function odEventsIcon(string $name): string {
    $paths = [
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 3v4m8-4v4M3 10h18"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'pin' => '<path d="M20 10c0 5-8 10-8 10S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
        'arrow' => '<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'building' => '<path d="M3 21h18M5 21V5h14v16M9 9h1m4 0h1m-6 4h1m4 0h1m-4 8v-4h2v4"/>',
        'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3m2-16a3 3 0 0 1 0 6m1 3a5 5 0 0 1 3 5v2"/>'
    ];
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? $paths['calendar']) . '</svg>';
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
    <link rel="stylesheet" href="/OneDolphins/assets/css/events-ui.css?v=1">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">
        <div class="od-events">
            <header class="od-events-hero">
                <div class="od-events-hero-copy">
                    <div class="od-events-eyebrow">STUDENT PORTAL <span></span> CAMPUS ACTIVITIES</div>
                    <h1>Events</h1>
                    <p>Discover university activities, explore organization events, and stay connected with campus life.</p>
                </div>
                <div class="od-events-summary">
                    <div class="od-events-summary-icon"><?= odEventsIcon($status === 'upcoming' ? 'calendar' : 'check') ?></div>
                    <div><strong><?= $eventCount ?></strong><span><?= e($statusLabel) ?> <?= $eventCount === 1 ? 'event' : 'events' ?><?php if ($category !== 'All'): ?> · <?= e($category) ?><?php endif; ?></span></div>
                </div>
            </header>

            <section class="od-events-panel" aria-labelledby="od-events-list-title">
                <div class="od-events-status-area">
                    <div>
                        <h2 id="od-events-list-title">Explore events</h2>
                        <p>Choose whether to browse upcoming activities or past events.</p>
                    </div>
                    <div class="od-events-status-control">
                    <div class="od-events-filter-label">Event status</div>
                    <nav class="od-events-status" aria-label="Event status">
                        <?php foreach (['upcoming' => 'Upcoming', 'completed' => 'Completed'] as $value => $label): ?>
                            <a href="<?= e(filterUrl($category, $value)) ?>"
                               class="od-events-status-link<?= $status === $value ? ' is-active' : '' ?>"
                               <?= $status === $value ? 'aria-current="page"' : '' ?>>
                                <?= odEventsIcon($value === 'upcoming' ? 'clock' : 'check') ?> <?= e($label) ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                    </div>
                </div>

                <div class="od-events-type-area">
                    <div class="od-events-filter-label">Event type</div>
                    <nav class="od-events-types" aria-label="Event type">
                        <?php foreach ($allowedCategories as $item): ?>
                            <a href="<?= e(filterUrl($item, $status)) ?>"
                               class="od-events-type-link<?= $category === $item ? ' is-active' : '' ?>"
                               <?= $category === $item ? 'aria-current="page"' : '' ?>>
                                <?= e($categoryLabels[$item]) ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>
                <div class="od-events-results">
                    <strong><?= e($statusLabel) ?> events · <?= e($categoryLabels[$category]) ?></strong>
                    <span><?= $eventCount ?> <?= $eventCount === 1 ? 'result' : 'results' ?></span>
                </div>

                <?php if (empty($events)): ?>
                    <div class="od-events-empty">
                        <div class="od-events-empty-icon"><?= odEventsIcon($status === 'upcoming' ? 'calendar' : 'check') ?></div>
                        <h3>No <?= e(strtolower($statusLabel)) ?> events found</h3>
                        <p><?= $category === 'All' ? 'There are no events in this view yet. Check back for more campus activities.' : 'There are no events matching this type and status. Try another event type.' ?></p>
                        <?php if ($category !== 'All'): ?>
                            <a class="od-events-empty-link" href="<?= e(filterUrl('All', $status)) ?>">View all event types <?= odEventsIcon('arrow') ?></a>
                        <?php else: ?>
                            <a class="od-events-empty-link" href="<?= e(filterUrl('All', $status === 'upcoming' ? 'completed' : 'upcoming')) ?>">View <?= $status === 'upcoming' ? 'completed' : 'upcoming' ?> events <?= odEventsIcon('arrow') ?></a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="od-events-grid">
                        <?php foreach ($events as $event):
                            $eventDate = strtotime($event['event_date']);
                        ?>
                            <article class="od-events-card">
                                <div class="od-events-image">
                                    <?php if (!empty($event['image'])): ?>
                                        <img src="/OneDolphins/<?= e($event['image']) ?>" alt="<?= e($event['title']) ?>" loading="lazy">
                                    <?php else: ?>
                                        <div class="od-events-placeholder"><?= odEventsIcon('calendar') ?><span>OneDolphins Event</span></div>
                                    <?php endif; ?>
                                    <span class="od-events-card-status<?= $status === 'completed' ? ' is-completed' : '' ?>"><?= odEventsIcon($status === 'upcoming' ? 'clock' : 'check') ?> <?= e($statusLabel) ?></span>
                                </div>
                                <div class="od-events-card-body">
                                    <div class="od-events-card-tags">
                                        <span class="od-events-category"><?= odEventsIcon($event['category'] === 'University' ? 'building' : 'users') ?> <?= e($event['category']) ?></span>
                                        <?php if (!empty($event['event_type']) && $event['event_type'] !== $event['category']): ?>
                                            <span class="od-events-event-type"><?= e($event['event_type']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h3><?= e($event['title']) ?></h3>
                                    <p class="od-events-organizer"><?= e($event['organizer']) ?></p>
                                    <div class="od-events-meta">
                                        <div><?= odEventsIcon('calendar') ?><time datetime="<?= e(date('Y-m-d\TH:i:s', $eventDate)) ?>"><?= e(date('M d, Y', $eventDate)) ?></time></div>
                                        <div><?= odEventsIcon('clock') ?><span><?= e(date('g:i A', $eventDate)) ?></span></div>
                                        <div><?= odEventsIcon('pin') ?><span><?= e($event['location']) ?></span></div>
                                    </div>
                                    <a class="od-events-card-link<?= $status === 'completed' ? ' is-secondary' : '' ?>" href="event_details.php?id=<?= (int)$event['id'] ?>"><?= $status === 'upcoming' ? 'View / Register' : 'View Details' ?> <?= odEventsIcon('arrow') ?></a>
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
