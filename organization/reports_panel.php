<?php
// Read-only report. Organization authorization is established by index.php.
$reports = orgQuery($pdo, 'SELECT e.id,e.title,COUNT(r.id) AS registered,COUNT(r.checked_in_at) AS attended,COALESCE(ROUND(100*COUNT(r.checked_in_at)/NULLIF(COUNT(r.id),0),2),0) AS rate FROM events e LEFT JOIN event_registrations r ON r.event_id=e.id WHERE e.organization_id=? GROUP BY e.id,e.title ORDER BY e.id DESC', [$org])->fetchAll();
$totalRegistered = 0;
$totalAttended = 0;
foreach ($reports as $report) {
    $totalRegistered += (int)$report['registered'];
    $totalAttended += (int)$report['attended'];
}
$totalAbsent = max(0, $totalRegistered - $totalAttended);
$overallRate = $totalRegistered > 0 ? 100 * $totalAttended / $totalRegistered : 0;
$reportIcon = static function (string $name): string {
    $paths = [
        'users'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M16 3.3a4 4 0 0 1 0 7.4M22 21v-2a4 4 0 0 0-3-3.87"/><circle cx="9" cy="7" r="4"/>',
        'check'=>'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
        'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'chart'=>'<path d="M3 3v18h18M8 16v-4m5 4V8m5 8V5"/>',
        'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'download'=>'<path d="M12 3v12m-5-5 5 5 5-5M4 16v4a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-4"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.($paths[$name]??$paths['chart']).'</svg>';
};
$reportStats = [
    ['Total Registrations',number_format($totalRegistered),'users','Across all organization events','blue'],
    ['Checked In',number_format($totalAttended),'check','Recorded attendance','green'],
    ['Not Checked In',number_format($totalAbsent),'clock','Registrations without check-in','gold'],
    ['Attendance Rate',$totalRegistered ? number_format($overallRate,1).'%' : '—','chart','Checked in / total registrations','blue'],
];
?>
<div class="od-org-reports">
    <div class="od-r-intro"><div><span class="od-r-kicker">ATTENDANCE OVERVIEW</span><h2>Attendance at a glance</h2><p>Track registrations and check-ins across your organization's events.</p></div><span class="od-r-scope"><?= number_format(count($reports)) ?> <?= count($reports)===1?'event':'events' ?> · All records</span></div>
    <div class="od-r-stats">
        <?php foreach ($reportStats as [$label,$value,$icon,$description,$tone]): ?>
        <article class="od-r-stat"><div class="od-r-stat-top"><span class="od-r-icon od-r-<?= $tone ?>"><?= $reportIcon($icon) ?></span><span class="od-r-goldline"></span></div><span class="od-r-label"><?= orgEscape($label) ?></span><strong><?= orgEscape($value) ?></strong><p><?= orgEscape($description) ?></p></article>
        <?php endforeach; ?>
    </div>
    <section class="od-r-panel" aria-labelledby="od-r-overall">
        <div class="od-r-overall-head"><div><h2 id="od-r-overall">Overall attendance</h2><p><?= number_format($totalAttended) ?> of <?= number_format($totalRegistered) ?> registrations checked in</p></div><strong><?= $totalRegistered ? number_format($overallRate,1).'%' : '—' ?></strong></div>
        <progress class="od-r-progress" max="100" value="<?= number_format(min(100,max(0,$overallRate)),2,'.','') ?>" aria-label="Overall attendance rate"></progress>
        <div class="od-r-legend"><span><i class="od-r-dot is-present"></i> Checked in: <?= number_format($totalAttended) ?></span><span><i class="od-r-dot"></i> Not checked in: <?= number_format($totalAbsent) ?></span></div>
    </section>
    <section class="od-r-panel od-r-table-panel" aria-labelledby="od-r-event-title">
        <header class="od-r-table-head"><div class="od-r-head-title"><span class="od-r-icon od-r-blue"><?= $reportIcon('calendar') ?></span><div><h2 id="od-r-event-title">Attendance by Event</h2><p>Event-level performance and registration totals.</p></div></div><a class="od-r-export" href="export_attendance.php"><?= $reportIcon('download') ?> Export Attendance CSV</a></header>
        <?php if (!$reports): ?>
            <div class="od-r-empty"><span class="od-r-icon od-r-blue"><?= $reportIcon('chart') ?></span><h3>No event records yet</h3><p>Attendance statistics will appear after your organization publishes events.</p><a href="index.php?tab=events">Go to Manage Events</a></div>
        <?php else: ?>
            <div class="od-r-table-scroll" role="region" aria-label="Attendance by event table" tabindex="0"><table class="od-r-table"><thead><tr><th scope="col">Event</th><th scope="col">Registered</th><th scope="col">Checked in</th><th scope="col">Not checked in</th><th scope="col">Attendance rate</th></tr></thead><tbody>
            <?php foreach ($reports as $report): $registered=(int)$report['registered']; $attended=(int)$report['attended']; $rate=min(100,max(0,(float)$report['rate'])); ?>
                <tr><th scope="row"><span class="od-r-event-name"><?= orgEscape($report['title']) ?></span></th><td><?= number_format($registered) ?></td><td><span class="od-r-count is-present"><?= number_format($attended) ?></span></td><td><?= number_format(max(0,$registered-$attended)) ?></td><td><div class="od-r-rate"><strong><?= $registered ? number_format($rate,2).'%' : '—' ?></strong><progress class="od-r-progress" max="100" value="<?= number_format($rate,2,'.','') ?>" aria-label="Attendance rate for <?= orgEscape($report['title']) ?>"></progress></div></td></tr>
            <?php endforeach; ?>
            </tbody></table></div>
        <?php endif; ?>
        <footer class="od-r-footer"><span>Includes all organization events, including archived events.</span><span>CSV contains individual student attendance records.</span></footer>
    </section>
    <p class="od-r-footnote">Attendance rate uses total check-ins divided by total registrations. Events with no registrations have no calculated rate (—).</p>
</div>
