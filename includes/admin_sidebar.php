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
    ['reservations.php', 'Manage Reservations', ['super_admin']],
    ['announcements.php', 'Manage Announcements', ['super_admin', 'announcement_admin']],
    ['registrations.php', 'Registered Students', ['super_admin']],
    ['attendance.php', 'Attendance Monitoring', ['super_admin', 'event_admin']],
    ['attendance_reports.php', 'Attendance Reports', ['super_admin']],
    ['adbs_reports.php', 'Database Analytics', ['super_admin']],
    ['audit_logs.php', 'Audit Logs', ['super_admin']],
    ['access_management.php', 'Access Management', ['super_admin']],
    ['registration_requests.php', 'Admin Applications', ['super_admin']],
];
?>
<aside class="sidebar admin-sidebar">
    <div class="sidebar-brand">
        <h2>OneDolphins</h2>
        <p>Administrator Portal</p>
    </div>

    <nav class="sidebar-nav" aria-label="Administrator navigation">
        <?php foreach ($adminSidebarLinks as [$adminSidebarHref, $adminSidebarLabel, $adminSidebarRoles]): ?>
            <?php if (in_array($adminRole, $adminSidebarRoles, true)): ?>
                <a href="/OneDolphins/admin/<?= htmlspecialchars($adminSidebarHref, ENT_QUOTES, 'UTF-8') ?>"<?= $adminSidebarPage === $adminSidebarHref ? ' class="active" aria-current="page"' : '' ?>><?= htmlspecialchars($adminSidebarLabel, ENT_QUOTES, 'UTF-8') ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>

    <form action="/OneDolphins/logout.php" method="POST">
        <button type="submit" class="logout-btn">Logout</button>
    </form>
</aside>

<script src="/OneDolphins/assets/js/sidebar-scroll.js?v=1" defer></script>