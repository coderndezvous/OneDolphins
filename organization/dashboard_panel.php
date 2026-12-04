<?php
// Read-only dashboard; authorization and $org are established by index.php.
$dashboardStats = [
    ['Members', 'registrations', 'users', 'Members in your organization', (int) orgQuery($pdo, 'SELECT COUNT(*) FROM organization_members WHERE organization_id=?', [$org])->fetchColumn()],
    ['Active Events', 'events', 'calendar', 'Non-archived events', (int) orgQuery($pdo, 'SELECT COUNT(*) FROM events WHERE organization_id=? AND archived_at IS NULL', [$org])->fetchColumn()],
    ['Announcements', 'announcements', 'megaphone', 'Published announcements', (int) orgQuery($pdo, 'SELECT COUNT(*) FROM announcements WHERE organization_id=?', [$org])->fetchColumn()],
    ['Event Registrations', 'registrations', 'ticket', 'All event registrations', (int) orgQuery($pdo, 'SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id=r.event_id WHERE e.organization_id=?', [$org])->fetchColumn()],
    ['Unread Notifications', 'notifications', 'bell', 'Awaiting your attention', (int) $unread],
];
$recentEvents = orgQuery($pdo, 'SELECT id,title,event_date,location,created_at FROM events WHERE organization_id=? AND archived_at IS NULL ORDER BY created_at DESC,id DESC LIMIT 4', [$org])->fetchAll();
$recentNotes = orgQuery($pdo, 'SELECT id,message,is_read,created_at FROM organization_notifications WHERE organization_id=? ORDER BY created_at DESC,id DESC LIMIT 5', [$org])->fetchAll();
$dashboardIcon = static function(string $name): string {
    $paths = [
        'users'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M16 3.3a4 4 0 0 1 0 7.4M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
        'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 15h2m4 0h2"/>',
        'megaphone'=>'<path d="m3 11 17-6v14L3 13zM7 15l2 6h4l-3-5M20 10h2v4h-2"/>',
        'ticket'=>'<path d="M3 7h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4V7zM13 7v2m0 3v2m0 3v2"/>',
        'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
        'arrow'=>'<path d="M5 12h14m-6-6 6 6-6 6"/>',
        'pin'=>'<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['bell']).'</svg>';
};
$dashboardDate = static function($value, string $format='M j, Y · g:i A'): string {
    $time = strtotime((string)$value);
    return $time === false ? 'Date unavailable' : date($format, $time);
};
?>
<div class="od-org-dashboard">
    <div class="od-od-overview"><div><span class="od-od-kicker">ORGANIZATION OVERVIEW</span><h2>At a glance</h2><p>Monitor your organization's activity and latest updates.</p></div><span class="od-od-live"><span></span> Live overview</span></div>
    <div class="od-od-stats">
        <?php foreach ($dashboardStats as [$label,$target,$symbol,$description,$count]): ?>
        <a class="od-od-stat" href="index.php?tab=<?= orgEscape($target) ?>">
            <span class="od-od-stat-top"><span class="od-od-symbol"><?= $dashboardIcon($symbol) ?></span><span class="od-od-arrow"><?= $dashboardIcon('arrow') ?></span></span>
            <span class="od-od-label"><?= orgEscape($label) ?></span><strong><?= number_format($count) ?></strong><span class="od-od-stat-description"><?= orgEscape($description) ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <div class="od-od-panels">
        <section class="od-od-panel" aria-labelledby="od-recent-events">
            <header class="od-od-panel-head"><span class="od-od-symbol"><?= $dashboardIcon('calendar') ?></span><div><h2 id="od-recent-events">Recently Posted Events</h2><p>Latest events published by your organization</p></div><a class="od-od-view" href="index.php?tab=events">View all <?= $dashboardIcon('arrow') ?></a></header>
            <?php if (!$recentEvents): ?>
            <div class="od-od-empty"><span class="od-od-empty-icon"><?= $dashboardIcon('calendar') ?></span><h3>No events posted yet</h3><p>Publish your first event to see it here.</p><a class="od-od-action" href="index.php?tab=events">Create an event</a></div>
            <?php else: ?><div class="od-od-list">
                <?php foreach ($recentEvents as $event): ?>
                <article class="od-od-event">
                    <div class="od-od-date"><span><?= orgEscape($dashboardDate($event['event_date'],'M')) ?></span><strong><?= orgEscape($dashboardDate($event['event_date'],'j')) ?></strong><small><?= orgEscape($dashboardDate($event['event_date'],'Y')) ?></small></div>
                    <div class="od-od-item-body"><h3><?= orgEscape($event['title']) ?></h3><p class="od-od-meta"><?= $dashboardIcon('pin') ?> <span><?= orgEscape($event['location']) ?></span></p><p class="od-od-meta"><?= $dashboardIcon('calendar') ?> <span><?= orgEscape($dashboardDate($event['event_date'])) ?></span></p><span class="od-od-posted">Posted <?= orgEscape($dashboardDate($event['created_at'])) ?></span></div>
                    <span class="od-od-event-status">Published</span>
                </article>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </section>
        <section class="od-od-panel" aria-labelledby="od-recent-notes">
            <header class="od-od-panel-head"><span class="od-od-symbol"><?= $dashboardIcon('bell') ?></span><div><h2 id="od-recent-notes">Recent Notifications</h2><p><?= number_format((int)$unread) ?> unread · Latest membership updates</p></div><a class="od-od-view" href="index.php?tab=notifications">View all <?= $dashboardIcon('arrow') ?></a></header>
            <?php if (!$recentNotes): ?>
            <div class="od-od-empty"><span class="od-od-empty-icon"><?= $dashboardIcon('bell') ?></span><h3>No notifications yet</h3><p>New member activity will appear here.</p></div>
            <?php else: ?><div class="od-od-list">
                <?php foreach ($recentNotes as $note): $isUnread = !(int)$note['is_read']; ?>
                <article class="od-od-note<?= $isUnread?' is-unread':'' ?>">
                    <span class="od-od-note-icon"><?= $dashboardIcon('users') ?></span><div class="od-od-item-body"><h3>Membership update</h3><p><?= orgEscape($note['message']) ?></p><span class="od-od-posted"><?= orgEscape($dashboardDate($note['created_at'])) ?></span></div>
                    <span class="od-od-note-state"><?= $isUnread?'<span class="od-od-dot"></span> Unread':'Read' ?></span>
                </article>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </section>
    </div>
</div>
