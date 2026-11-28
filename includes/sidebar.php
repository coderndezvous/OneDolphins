

<?php
$activePage = $activePage ?? "";
$isLoggedIn = isset($_SESSION["user_id"]);
$unreadNotifications = 0;

if ($isLoggedIn) {

    // Load database connection if not yet loaded.
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        require_once __DIR__ . "/../config/database.php";
    }

    $notificationStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM notifications
         WHERE user_id = :user_id
           AND is_read = 0"
    );

    $notificationStmt->execute([
        "user_id" => (int)$_SESSION["user_id"]
    ]);

    $unreadNotifications =
        (int)$notificationStmt->fetchColumn();
}
?>


<aside class="sidebar student-sidebar">

    <div class="sidebar-brand">
        <h2>OneDolphins</h2>
        <p>Student Portal</p>
    </div>

    <nav class="sidebar-nav">

        <?php if ($isLoggedIn): ?>
            <a href="dashboard.php"
               class="<?= $activePage === 'dashboard' ? 'active' : '' ?>">
                Dashboard
            </a>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <a href="/OneDolphins/marketplace.php"
               class="<?= $activePage === 'marketplace' ? 'active' : '' ?>">
                Marketplace
            </a>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <a href="/OneDolphins/my_reservations.php"
               class="<?= $activePage === 'myreservations' ? 'active' : '' ?>">
                My Purchases
            </a>
        <?php endif; ?>



        <?php if ($isLoggedIn): ?>
            <a href="/OneDolphins/seller_reservations.php"
               class="<?= $activePage === 'seller_reservations' ? 'active' : '' ?>">
                Seller Portal
            </a>
        <?php endif; ?>

        <?php if ($isLoggedIn): ?>
            <a href="organizations.php"
                class="<?= $activePage === 'organizations' ? 'active' : '' ?>">
                    Organizations
            </a>
        <?php endif; ?>

        <a href="events.php"
           class="<?= $activePage === 'events' ? 'active' : '' ?>">
            Events
        </a>

        <?php if ($isLoggedIn): ?>
            <a href="my_events.php"
                class="<?= $activePage === 'my_events' ? 'active' : '' ?>">
                    My Registered Events
            </a>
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

<script src="/OneDolphins/assets/js/sidebar-scroll.js?v=1" defer></script>