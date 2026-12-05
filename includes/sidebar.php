

<?php
$activePage = $activePage ?? "";
$isLoggedIn = isset($_SESSION["user_id"]);
$unreadNotifications = 0;
$marketplaceExpanded = in_array($activePage, [
    'marketplace', 'myreservations', 'seller_reservations'
], true);
$eventsExpanded = in_array($activePage, ['events', 'my_events'], true);

if ($isLoggedIn) {

    // Load database connection if not yet loaded.
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        require_once __DIR__ . "/../config/database.php";
    }

    require_once __DIR__ . "/announcement_visibility.php";
    $notificationStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id
           AND is_read = 0" . odVisibleStudentNotificationSql()
    );

    $notificationStmt->execute([
        "user_id" => (int)$_SESSION["user_id"]
    ]);

    $unreadNotifications =
        (int)$notificationStmt->fetchColumn();
}
?>


<link rel="stylesheet" href="/OneDolphins/assets/css/student-sidebar-menu.css?v=3">

<link rel="stylesheet" href="/OneDolphins/assets/css/sidebar-logo.css?v=20261203-3">
<?php if ($isLoggedIn): ?>
    <?php require __DIR__ . "/student_topbar.php"; ?>
<?php endif; ?>
<aside class="sidebar student-sidebar">

    <a class="sidebar-brand od-brand-link" href="/OneDolphins/dashboard.php">
        <img class="od-sidebar-logo" src="/OneDolphins/assets/images/sidebar-logo.png" width="48" height="48" alt="" aria-hidden="true">
        <h2>OneDolphins</h2>
        <p>Student Portal</p>
    </a>

    <nav class="sidebar-nav">

        <?php if ($isLoggedIn): ?>
            <a href="dashboard.php"
               class="<?= $activePage === 'dashboard' ? 'active' : '' ?>">
                Dashboard
            </a>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <div class="student-disclosure-menu" data-student-menu="Marketplace">
                <div class="student-disclosure-row">
                    <a href="/OneDolphins/marketplace.php"
                       class="<?= $activePage === 'marketplace' ? 'active' : '' ?>"
                       <?= $activePage === 'marketplace' ? 'aria-current="page"' : '' ?>
                       data-student-menu-link>Marketplace</a>
                    <button type="button" class="student-disclosure-toggle"
                            aria-label="<?= $marketplaceExpanded ? 'Collapse' : 'Expand' ?> Marketplace menu"
                            aria-expanded="<?= $marketplaceExpanded ? 'true' : 'false' ?>"
                            aria-controls="student-marketplace-submenu"
                            data-student-menu-toggle>
                        <svg width="16" height="16" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" />
                        </svg>
                    </button>
                </div>
                <div class="student-disclosure-submenu" id="student-marketplace-submenu"
                     <?= $marketplaceExpanded ? '' : 'hidden' ?>>
                    <a href="/OneDolphins/my_reservations.php"
                       class="<?= $activePage === 'myreservations' ? 'active' : '' ?>"
                       <?= $activePage === 'myreservations' ? 'aria-current="page"' : '' ?>>My Purchases</a>
                    <a href="/OneDolphins/seller_reservations.php"
                       class="<?= $activePage === 'seller_reservations' ? 'active' : '' ?>"
                       <?= $activePage === 'seller_reservations' ? 'aria-current="page"' : '' ?>>Seller Portal</a>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <a href="organizations.php"
                class="<?= $activePage === 'organizations' ? 'active' : '' ?>">
                    Organizations
            </a>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <div class="student-disclosure-menu" data-student-menu="Events">
                <div class="student-disclosure-row">
                    <a href="/OneDolphins/events.php"
                       class="<?= $activePage === 'events' ? 'active' : '' ?>"
                       <?= $activePage === 'events' ? 'aria-current="page"' : '' ?>
                       data-student-menu-link>Events</a>
                    <button type="button" class="student-disclosure-toggle"
                            aria-label="<?= $eventsExpanded ? 'Collapse' : 'Expand' ?> Events menu"
                            aria-expanded="<?= $eventsExpanded ? 'true' : 'false' ?>"
                            aria-controls="student-events-submenu"
                            data-student-menu-toggle>
                        <svg width="16" height="16" viewBox="0 0 24 24"
                             fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" />
                        </svg>
                    </button>
                </div>
                <div class="student-disclosure-submenu" id="student-events-submenu"
                     <?= $eventsExpanded ? '' : 'hidden' ?>>
                    <a href="/OneDolphins/my_events.php"
                       class="<?= $activePage === 'my_events' ? 'active' : '' ?>"
                       <?= $activePage === 'my_events' ? 'aria-current="page"' : '' ?>>My Registered Events</a>
                </div>
            </div>
        <?php else: ?>
            <a href="events.php"
               class="<?= $activePage === 'events' ? 'active' : '' ?>">Events</a>
        <?php endif; ?>

        <a href="announcements.php"
           class="<?= $activePage === 'announcements' ? 'active' : '' ?>">
            Announcements
        </a>
        
        <?php if ($isLoggedIn): ?>

            <a href="/OneDolphins/notifications.php"
            class="notification-sidebar-link
            <?= $activePage === 'notifications'
                ? 'active'
                : '' ?>">

                <span>Notifications</span>

                <?php if ($unreadNotifications > 0): ?>

                    <span class="notification-badge"
                        aria-label="<?= $unreadNotifications ?> unread notifications">

                        <?= $unreadNotifications > 99
                            ? "99+"
                            : $unreadNotifications ?>

                    </span>

                <?php endif; ?>

            </a>

        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <a href="profile.php"
            class="<?= $activePage === 'profile' ? 'active' : '' ?>">
                My Profile
            </a>
        <?php endif; ?>

    </nav>

    <?php if ($isLoggedIn): ?>

        <form action="logout.php" method="POST">
            <button type="submit" class="logout-btn">
                Logout
            </button>
        </form>

    <?php else: ?>

        <a href="login.php" class="sidebar-login">
            Login
        </a>

    <?php endif; ?>

</aside>

<script src="/OneDolphins/assets/js/student-sidebar-menu.js?v=2" defer></script>
<script src="/OneDolphins/assets/js/sidebar-scroll.js?v=1" defer></script>