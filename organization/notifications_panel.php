<?php
// Included only by the authenticated organization controller.
$inboxView = $_GET['view'] ?? 'all';
if (!is_string($inboxView) || !in_array($inboxView, ['all','unread','read'], true)) $inboxView = 'all';
$inboxCounts = orgQuery($pdo, 'SELECT COUNT(*) AS total_count, COALESCE(SUM(CASE WHEN is_read=0 THEN 1 ELSE 0 END),0) AS unread_count FROM organization_notifications WHERE organization_id=?', [$org])->fetch(PDO::FETCH_ASSOC);
$inboxTotal = (int)$inboxCounts['total_count'];
$inboxUnread = (int)$inboxCounts['unread_count'];
$inboxRead = $inboxTotal - $inboxUnread;
$inboxFilter = match($inboxView) { 'unread'=>' AND is_read=0', 'read'=>' AND is_read=1', default=>'' };
$inboxNotes = orgQuery($pdo, 'SELECT id,message,is_read,created_at FROM organization_notifications WHERE organization_id=?'.$inboxFilter.' ORDER BY created_at DESC,id DESC LIMIT 100', [$org])->fetchAll();
$inboxIcons = [
    'member'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6m-3-3h6"/>',
    'check'=>'<path d="m3 12 4 4 8-8m-3 8 2 2 7-8"/>',
    'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
];
$inboxIcon = static function(string $name) use ($inboxIcons): string { return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$inboxIcons[$name].'</svg>'; };
?>
<div class="od-org-inbox">
    <section class="od-org-inbox-panel" aria-labelledby="org-inbox-title">
        <div class="od-org-inbox-heading">
            <div><h2 id="org-inbox-title">Member Notifications</h2><p>Keep track of new members and your organization’s activity.</p></div>
            <?php if ($inboxUnread > 0): ?>
            <form method="post" action="index.php?tab=notifications"><?php orgTokenField(); ?><button type="submit" name="action" value="read_notifications" class="od-org-inbox-button"><?= $inboxIcon('check') ?> Mark All as Read</button></form>
            <?php else: ?><span class="od-org-inbox-caughtup"><?= $inboxIcon('check') ?> You're all caught up</span><?php endif; ?>
        </div>
        <nav class="od-org-inbox-tabs" aria-label="Filter organization notifications">
            <?php foreach (['all'=>['All',$inboxTotal], 'unread'=>['Unread',$inboxUnread], 'read'=>['Read',$inboxRead]] as $key=>$item): ?>
            <a href="index.php?tab=notifications&amp;view=<?= orgEscape($key) ?>" class="od-org-inbox-tab<?= $key===$inboxView?' is-active':'' ?>" <?= $key===$inboxView?'aria-current="page"':'' ?>><?= orgEscape($item[0]) ?> <span><?= $item[1] ?></span></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!$inboxNotes): ?>
        <div class="od-org-inbox-empty"><div class="od-org-inbox-empty-icon"><?= $inboxIcon($inboxView==='unread'?'check':'bell') ?></div>
            <h3><?= $inboxView==='unread'?'All caught up':($inboxView==='read'?'No read notifications':'No notifications yet') ?></h3>
            <p><?= $inboxView==='unread'?'You have no unread notifications at the moment.':($inboxView==='read'?'Notifications you mark as read will appear here.':'New member activity will appear here when students join your organization.') ?></p>
            <?php if($inboxView!=='all'): ?><a class="od-org-inbox-link" href="index.php?tab=notifications&amp;view=all">View all notifications</a><?php endif; ?>
        </div>
        <?php else: ?>
        <div class="od-org-inbox-list">
            <?php foreach ($inboxNotes as $note):
            $isUnread = (int)$note['is_read'] === 0;
            $rawDate = (string)$note['created_at'];
            $stamp = strtotime($rawDate);
            $dateLabel = $stamp===false?$rawDate:date('M j, Y · g:i A', $stamp);
            $isJoin = str_contains(strtolower((string)$note['message']), 'joined your organization');
            ?>
            <article class="od-org-inbox-item<?= $isUnread?' is-unread':'' ?>">
                <div class="od-org-inbox-type-icon<?= $isJoin?' tone-attendance':'' ?>"><?= $inboxIcon($isJoin?'member':'bell') ?></div>
                <div class="od-org-inbox-content">
                    <div class="od-org-inbox-meta"><span class="od-org-inbox-category"><?= $isJoin?'Membership':'Organization activity' ?></span><?php if($isUnread): ?><span class="od-org-inbox-new"><i></i> New</span><?php endif; ?></div>
                    <h3><?= $isJoin?'New member joined':'Organization notification' ?></h3>
                    <p><?= orgEscape($note['message']) ?></p>
                </div>
                <div class="od-org-inbox-side"><time<?= $stamp===false?'':' datetime="'.orgEscape(date('c',$stamp)).'"' ?>><?= orgEscape($dateLabel) ?></time><span class="od-org-inbox-status"><?= $isUnread?'Unread':$inboxIcon('check').' Read' ?></span></div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div class="od-org-inbox-footer">Showing <?= count($inboxNotes) ?> of <?= match($inboxView){'unread'=>$inboxUnread,'read'=>$inboxRead,default=>$inboxTotal} ?> notifications · Shared organization inbox</div>
    </section>
</div>
