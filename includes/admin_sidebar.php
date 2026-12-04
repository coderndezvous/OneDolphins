<?php
// Shared navigation. Entry pages must still authenticate and authorize requests.
if (!isset($admin, $adminRole, $adminSidebarPage) ||
    !is_array($admin) || ($admin['account_role'] ?? null) !== 'admin' ||
    ($admin['admin_role'] ?? null) !== $adminRole ||
    !in_array($adminRole, ['super_admin', 'event_admin', 'announcement_admin'], true)) {
    http_response_code(403);
    exit('Access denied. Administrator role required.');
}

$adminSidebarLinks = [
    ['dashboard.php', 'Dashboard', ['super_admin']],
    ['events.php', 'Manage Events', ['super_admin']],
    ['organizations.php', 'Manage Organizations', ['super_admin']],
    ['marketplace.php', 'Manage Marketplace', ['super_admin']],
    ['announcements.php', 'Manage Announcements', ['super_admin', 'announcement_admin']],
    ['registrations.php', 'Registered Students', ['super_admin']],
    ['attendance.php', 'Attendance Monitoring', ['super_admin', 'event_admin']],
    ['attendance_reports.php', 'Attendance Reports', ['super_admin']],
    ['adbs_reports.php', 'Database Analytics', ['super_admin']],
    ['audit_logs.php', 'Audit Logs', ['super_admin']],
    ['access_management.php', 'Access Management', ['super_admin']],
    ['registration_requests.php', 'Admin Applications', ['super_admin']],
    ['profile_picture_requests.php', 'Profile Picture Approval', ['super_admin']],
];
// A restricted administrator retains direct links to their permitted pages.
$adminSidebarGroups = [
    'events.php' => [
        'id' => 'admin-events-submenu',
        'children' => [
            ['announcements.php', 'Manage Announcements'],
            ['registrations.php', 'Registered Students'],
            ['attendance.php', 'Attendance Monitoring'],
            ['attendance_reports.php', 'Attendance Reports'],
        ],
    ],
    'marketplace.php' => [
        'id' => 'admin-marketplace-submenu',
        'children' => [['reservations.php', 'Manage Reservations']],
    ],
];
$adminNestedPages = [];
foreach ($adminSidebarGroups as $adminGroup) {
    $adminNestedPages = array_merge($adminNestedPages, array_column($adminGroup['children'], 0));
}
$odPendingPictureCount = 0;
if ($adminRole === 'super_admin' && isset($pdo)) {
    try { $odPendingPictureCount = (int) $pdo->query("SELECT COUNT(*) FROM profile_picture_requests r JOIN users u ON u.id = r.student_id AND u.role = 'student' WHERE r.status = 'pending'")->fetchColumn(); }
    catch (Throwable $ex) { error_log('Profile picture request count unavailable: ' . $ex->getMessage()); }
}
?>
<link rel="stylesheet" href="/OneDolphins/assets/css/admin-sidebar-menu.css?v=3">
<link rel="stylesheet" href="/OneDolphins/assets/css/sidebar-logo.css?v=20261203-3">
<link rel="stylesheet" href="/OneDolphins/assets/css/profile-picture-approval.css?v=1">
<aside class="sidebar admin-sidebar">
    <a class="sidebar-brand od-brand-link" href="/OneDolphins/admin/<?= $adminRole === 'super_admin' ? 'dashboard.php' : ($adminRole === 'event_admin' ? 'attendance.php' : 'announcements.php') ?>">
        <img class="od-sidebar-logo" src="/OneDolphins/assets/images/sidebar-logo.png" width="48" height="48" alt="" aria-hidden="true">
        <h2>OneDolphins</h2>
        <p>Administrator Portal</p>
    </a>

    <nav class="sidebar-nav" aria-label="Administrator navigation">
        <?php foreach ($adminSidebarLinks as [$adminSidebarHref, $adminSidebarLabel, $adminSidebarRoles]): ?>
            <?php if (in_array($adminRole, $adminSidebarRoles, true)): ?>
                <?php if ($adminRole === 'super_admin' && in_array($adminSidebarHref, $adminNestedPages, true)) continue; ?>
                <?php if ($adminRole === 'super_admin' && isset($adminSidebarGroups[$adminSidebarHref])):
                    $adminMenuGroup = $adminSidebarGroups[$adminSidebarHref];
                    $adminMenuId = $adminMenuGroup['id'];
                    $adminMenuExpanded = $adminSidebarPage === $adminSidebarHref || in_array($adminSidebarPage, array_column($adminMenuGroup['children'], 0), true);
                ?>
                    <div class="admin-disclosure-menu" data-admin-menu="<?= htmlspecialchars($adminSidebarLabel, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="admin-disclosure-row">
                            <a href="/OneDolphins/admin/<?= htmlspecialchars($adminSidebarHref, ENT_QUOTES, 'UTF-8') ?>"<?= $adminSidebarPage === $adminSidebarHref ? ' class="active" aria-current="page"' : '' ?> data-admin-menu-link><?= htmlspecialchars($adminSidebarLabel, ENT_QUOTES, 'UTF-8') ?></a>
                            <button type="button" class="admin-disclosure-toggle"
                                    aria-label="<?= $adminMenuExpanded ? 'Collapse' : 'Expand' ?> <?= htmlspecialchars($adminSidebarLabel, ENT_QUOTES, 'UTF-8') ?> menu"
                                    aria-expanded="<?= $adminMenuExpanded ? 'true' : 'false' ?>"
                                    aria-controls="<?= htmlspecialchars($adminMenuId, ENT_QUOTES, 'UTF-8') ?>" data-admin-menu-toggle>
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6" /></svg>
                            </button>
                        </div>
                        <div class="admin-disclosure-submenu" id="<?= htmlspecialchars($adminMenuId, ENT_QUOTES, 'UTF-8') ?>"<?= $adminMenuExpanded ? '' : ' hidden' ?>>
                            <?php foreach ($adminMenuGroup['children'] as [$adminChildHref, $adminChildLabel]): ?>
                                <a href="/OneDolphins/admin/<?= htmlspecialchars($adminChildHref, ENT_QUOTES, 'UTF-8') ?>"<?= $adminSidebarPage === $adminChildHref ? ' class="active" aria-current="page"' : '' ?>><?= htmlspecialchars($adminChildLabel, ENT_QUOTES, 'UTF-8') ?></a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="/OneDolphins/admin/<?= htmlspecialchars($adminSidebarHref, ENT_QUOTES, 'UTF-8') ?>"<?= $adminSidebarPage === $adminSidebarHref ? ' class="active" aria-current="page"' : '' ?>><?= htmlspecialchars($adminSidebarLabel, ENT_QUOTES, 'UTF-8') ?><?php if ($adminSidebarHref === 'profile_picture_requests.php' && $odPendingPictureCount > 0): ?> <span class="od-picture-count" aria-label="<?= $odPendingPictureCount ?> pending"><?= $odPendingPictureCount ?></span><?php endif; ?></a>
                <?php endif; ?>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <form action="/OneDolphins/logout.php" method="POST">
        <button type="submit" class="logout-btn">Logout</button>
    </form>
</aside>

<script src="/OneDolphins/assets/js/admin-sidebar-menu.js?v=1" defer></script>
<script src="/OneDolphins/assets/js/sidebar-scroll.js?v=1" defer></script>