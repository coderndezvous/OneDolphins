<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/announcement_visibility.php";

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

// Only these inbox views are allowed; values are never interpolated into SQL.
$view = $_GET['view'] ?? 'all';
if (!is_string($view) || !in_array($view, ['all', 'unread', 'read'], true)) {
    $view = 'all';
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

    header("Location: notifications.php?view=" . $view);
    exit;
}

$visibleSql = odVisibleStudentNotificationSql();
$filterSql = $view === 'unread' ? ' AND is_read = 0' : ($view === 'read' ? ' AND is_read = 1' : '');
$stmt = $pdo->prepare(
    "SELECT id, title, message, type, related_url, is_read, created_at
     FROM notifications WHERE user_id = :user_id" . $visibleSql . $filterSql .
    " ORDER BY created_at DESC, id DESC LIMIT 100"
);
$stmt->execute(["user_id" => $userId]);
$notifications = $stmt->fetchAll();
$countStmt = $pdo->prepare(
    "SELECT COUNT(*) AS total_count,
            COALESCE(SUM(CASE WHEN is_read = 0 THEN 1 ELSE 0 END), 0) AS unread_count
     FROM notifications WHERE user_id = :user_id" . $visibleSql
);
$countStmt->execute(["user_id" => $userId]);
$counts = $countStmt->fetch(PDO::FETCH_ASSOC);
$totalCount = (int)$counts['total_count'];
$unreadCount = (int)$counts['unread_count'];
$readCount = $totalCount - $unreadCount;
$views = ['all' => ['All', $totalCount], 'unread' => ['Unread', $unreadCount], 'read' => ['Read', $readCount]];

function odInboxIcon(string $name): string {
    $paths = [
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 8-3 9h18c0-1-3-2-3-9M10 21h4"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M9 15h6"/>',
        'check' => '<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'shield' => '<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/>',
        'bag' => '<rect x="4" y="7" width="16" height="14" rx="2"/><path d="M8 9V6a4 4 0 0 1 8 0v3"/>',
        'megaphone' => '<path d="m3 11 16-6v14L3 15v-4ZM7 16l2 5h3l-2-4M19 10h2"/>',
        'arrow' => '<path d="M5 12h14m-5-5 5 5-5 5"/>',
        'double' => '<path d="m3 12 4 4 8-8m-3 8 2 2 7-8"/>',
        'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 21v-3a6 6 0 0 1 12 0v3M17 5a3 3 0 0 1 0 6m1 3a5 5 0 0 1 3 5v2"/>'
    ];
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . ($paths[$name] ?? $paths['bell']) . '</svg>';
}
function odInboxCategory(string $type): array {
    if (strpos($type, 'profile_picture_') === 0) return ['Profile', 'shield', 'profile'];
    if (strpos($type, 'reservation_') === 0 || strpos($type, 'marketplace_') === 0) return ['Marketplace', 'bag', 'market'];
    if (strpos($type, 'attendance_') === 0) return ['Attendance', 'check', 'attendance'];
    if (strpos($type, 'event_') === 0 || $type === 'new_event') return ['Events', 'calendar', 'event'];
    if (strpos($type, 'announcement') !== false) return ['Announcements', 'megaphone', 'announcement'];
    if (strpos($type, 'organization_') === 0) return ['Organizations', 'users', 'org'];
    return ['General', 'bell', 'general'];
}
function odInboxDate(string $value): string {
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    return $date ? $date->format('M j, Y · g:i A') : $value;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css">
    <link rel="stylesheet" href="/OneDolphins/assets/css/dashboard.css">
    <link rel="stylesheet" href="/OneDolphins/assets/css/student-notifications.css?v=1">
</head>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . "/includes/sidebar.php"; ?>
    <main class="dashboard-main">
        <div class="od-inbox">
            <section class="module-banner od-inbox-banner">
                <div>
                    <div class="od-inbox-eyebrow">STUDENT PORTAL / INBOX</div>
                    <h1>My Notifications</h1>
                    <p>Stay informed about events, announcements, purchases and account updates.</p>
                </div>
                <div class="od-inbox-banner-count">
                    <?= odInboxIcon('bell') ?>
                    <div><strong><?= $unreadCount ?></strong><span>Unread notifications</span></div>
                </div>
            </section>
            <section class="od-inbox-panel" aria-label="Notifications inbox">
                <div class="od-inbox-heading">
                    <div><h2>Your inbox</h2><p>All your OneDolphins updates in one place.</p></div>
                    <?php if ($unreadCount > 0): ?>
                    <form method="POST" action="notifications.php?view=<?= e($view) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['notification_csrf']) ?>">
                        <input type="hidden" name="action" value="mark_all_read">
                        <button type="submit" class="od-inbox-button"><?= odInboxIcon('double') ?> Mark all as read</button>
                    </form>
                    <?php else: ?>
                    <span class="od-inbox-caughtup"><?= odInboxIcon('check') ?> All caught up</span>
                    <?php endif; ?>
                </div>
                <nav class="od-inbox-tabs" aria-label="Filter notifications">
                    <?php foreach ($views as $key => $tab): ?>
                    <a href="notifications.php?view=<?= e($key) ?>" class="od-inbox-tab<?= $view === $key ? ' is-active' : '' ?>" <?= $view === $key ? 'aria-current="page"' : '' ?>><?= e($tab[0]) ?> <span><?= (int)$tab[1] ?></span></a>
                    <?php endforeach; ?>
                </nav>
                <?php if (!$notifications): ?>
                <div class="od-inbox-empty">
                    <span class="od-inbox-empty-icon"><?= odInboxIcon($view === 'unread' ? 'check' : 'bell') ?></span>
                    <h3><?= $view === 'unread' ? 'You’re all caught up!' : ($view === 'read' ? 'No read notifications' : 'No notifications yet') ?></h3>
                    <p><?= $view === 'unread' ? 'New notifications will appear here when they arrive.' : ($view === 'read' ? 'Updates you mark as read will appear here.' : 'Your event, marketplace and account updates will appear here.') ?></p>
                    <?php if ($view !== 'all'): ?><a class="od-inbox-link" href="notifications.php">View all notifications <?= odInboxIcon('arrow') ?></a><?php endif; ?>
                </div>
                <?php else: ?>
                <div class="od-inbox-list">
                    <?php foreach ($notifications as $note):
                        $unread = (int)$note['is_read'] === 0;
                        [$category, $icon, $tone] = odInboxCategory((string)$note['type']);
                        $relatedUrl = (string)($note['related_url'] ?? '');
                    ?>
                    <article class="od-inbox-item<?= $unread ? ' is-unread' : '' ?>">
                        <span class="od-inbox-type-icon tone-<?= e($tone) ?>"><?= odInboxIcon($icon) ?></span>
                        <div class="od-inbox-content">
                            <div class="od-inbox-meta"><span class="od-inbox-category"><?= e($category) ?></span><?php if ($unread): ?><span class="od-inbox-new"><i></i> Unread</span><?php endif; ?></div>
                            <h3><?= e($note['title']) ?></h3>
                            <p><?= e($note['message']) ?></p>
                            <?php if ($relatedUrl !== ''): ?><a class="od-inbox-link" href="<?= e($relatedUrl) ?>">View details <?= odInboxIcon('arrow') ?></a><?php endif; ?>
                        </div>
                        <div class="od-inbox-side">
                            <time><?= e(odInboxDate((string)$note['created_at'])) ?></time>
                            <?php if ($unread): ?>
                            <form method="POST" action="notifications.php?view=<?= e($view) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['notification_csrf']) ?>">
                                <input type="hidden" name="action" value="mark_read">
                                <input type="hidden" name="notification_id" value="<?= (int)$note['id'] ?>">
                                <button class="od-inbox-button od-inbox-small" type="submit"><?= odInboxIcon('check') ?> Mark as read</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
                <div class="od-inbox-footer">Showing <?= count($notifications) ?> of <?= (int)$views[$view][1] ?> notifications<?= $views[$view][1] > 100 ? ' (latest 100 in this view)' : '' ?>.</div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>
</body>
</html>
