<?php
require_once __DIR__.'/../includes/adbs_error_handler.php';
adbsInstallErrorHandler();
require_once __DIR__.'/auth.php';
requireAdminRole(['super_admin']);
require_once __DIR__.'/../includes/adbs_reports.php';
header('Cache-Control: no-store');
$period=adbsPeriod($_GET);
$schema=adbsSchema($pdo);
function adbsH($v): string { return htmlspecialchars((string)$v, ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
$export=$_GET['export']??null;
if ($export==='erd') {
    header('Content-Type: text/plain; charset=UTF-8');
    header('Content-Disposition: attachment; filename="onedolphins-live-erd.mmd"');
    header('X-Content-Type-Options: nosniff');
    echo adbsMermaid($schema); exit;
}
$data=adbsAnalytics($pdo,$schema,$period);
if ($export!==null) {
    if (!is_string($export)||!isset($data['reports'][$export])||!$data['reports'][$export]['available']) { http_response_code(400); exit('Report unavailable or invalid.'); }
    $report=$data['reports'][$export];
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="onedolphins-'.$export.'-'.$period['from'].'-to-'.$period['to'].'.csv"');
    header('X-Content-Type-Options: nosniff');
    $out=fopen('php://output','w');
    fwrite($out,"\xEF\xBB\xBF");
    fputcsv($out,$report['headers'],',','"','');
    foreach ($report['rows'] as $row) fputcsv($out,array_map('adbsCsvCell',array_values($row)),',','"','');
    fclose($out); exit;
}
$adminSidebarPage='adbs_reports.php';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Database Analytics | OneDolphins</title><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/dashboard.css"><link rel="stylesheet" href="../assets/css/adbs-reports.css?v=1"></head>
<body class="dashboard-page"><div class="dashboard-layout">
<?php require __DIR__.'/../includes/admin_sidebar.php'; ?>
<main class="dashboard-main adbs-main"><header class="adbs-hero"><div><p class="adbs-kicker">ONE DOLPHINS / DATABASE MANAGEMENT</p><h1>Database Analytics &amp; Reports</h1><p>Live operational summaries, schema relationships and integrity checks.</p></div><a class="adbs-btn adbs-light" href="dashboard.php">Back to dashboard</a></header>
<nav class="adbs-jump" aria-label="Report sections"><a href="#overview">Overview</a><a href="#reports">Reports</a><a href="#integrity">Integrity</a><a href="#schema">Schema</a></nav>
<section id="overview"><h2>System overview</h2><p class="adbs-muted">Current counts from the database, independent of the date filter.</p><div class="adbs-stat-grid"><?php foreach($data['stats'] as $stat): ?><article class="adbs-stat"><span><?=adbsH($stat['label'])?></span><strong><?= $stat['value']===null?'—':adbsH(number_format((int)$stat['value'])) ?></strong></article><?php endforeach;?></div></section>
<section id="reports" class="adbs-panel"><h2>Database-driven reports</h2><p class="adbs-muted">Date ranges include both selected dates. Dates follow the stored database timestamps; this installation should use Manila local time consistently.</p><form method="get" class="adbs-filter"><label>From <input type="date" name="from" value="<?=adbsH($period['from'])?>" required></label><label>To <input type="date" name="to" value="<?=adbsH($period['to'])?>" required></label><button class="adbs-btn" type="submit">Apply date range</button></form>
<?php if($period['error']):?><p role="alert" class="adbs-alert"><?=adbsH($period['error'])?></p><?php endif; ?>
<?php foreach($data['reports'] as $id=>$report): ?><article class="adbs-report"><div class="adbs-report-head"><h3><?=adbsH($report['title'])?></h3><?php if($report['available']): ?><a class="adbs-btn adbs-outline" href="?<?=adbsH(http_build_query(['from'=>$period['from'],'to'=>$period['to'],'export'=>$id]))?>">Export CSV</a><?php endif;?></div>
<?php if(!$report['available']):?><p class="adbs-alert">Report unavailable: check the required schema or date range.</p><?php elseif(!$report['rows']):?><p class="adbs-muted">No records match this report.</p><?php else:?><div class="adbs-table-wrap"><table><thead><tr><?php foreach($report['headers'] as $heading):?><th scope="col"><?=adbsH($heading)?></th><?php endforeach;?></tr></thead><tbody><?php foreach($report['rows'] as $row):?><tr><?php foreach($row as $value):?><td><?=adbsH($value)?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php endif;?>
<?php if($id==='completed_orders'):?><p class="adbs-muted">Recorded order value is not proof of online payment; OneDolphins uses in-person transactions.</p><?php endif;?></article><?php endforeach;?></section>
<section class="adbs-panel" id="integrity"><h2>Database integrity checks</h2><p class="adbs-muted">Read-only checks flag possible inconsistencies. They never repair or delete records.</p><div class="adbs-check"><span>Expected project tables</span><strong><?= count($data['missing'])===0?'All 15 present':adbsH(implode(', ',$data['missing'])) ?></strong></div><div class="adbs-check"><span>Profile picture column</span><strong><?= $data['profilePresent']?'Present':'Missing' ?></strong></div><?php foreach($data['checks'] as $check):?><div class="adbs-check"><span><?=adbsH($check['label'])?></span><strong class="<?= $check['value']===null?'adbs-muted':((int)$check['value']===0?'adbs-ok':'adbs-warn') ?>"><?= $check['value']===null?'Not checked':((int)$check['value']===0?'0 found':adbsH($check['value']).' found — review') ?></strong></div><?php endforeach;?><p class="adbs-muted">Zero findings means these specific checks passed, not a complete database or security audit.</p></section>
<section class="adbs-panel" id="schema"><div class="adbs-report-head"><h2>Live database structure</h2><a class="adbs-btn adbs-outline" href="?export=erd">Download ERD source (.mmd)</a></div><p class="adbs-muted"><?=count($schema['tables'])?> base tables · <?=count(array_unique(array_map(static fn($r)=>$r['child_table'].'.'.$r['constraint_name'],$schema['keys'])))?> foreign key constraints. Metadata only; no passwords, OTPs, or student records are displayed.</p>
<?php foreach($schema['tables'] as $t):?><details class="adbs-schema"><summary><?=adbsH($t['table_name'])?> <span><?=adbsH($t['engine'])?></span></summary><div class="adbs-table-wrap"><table><thead><tr><th>Column</th><th>Type</th><th>Nullable</th><th>Key</th></tr></thead><tbody><?php foreach($schema['columns'] as $c): if($c['table_name']!==$t['table_name'])continue;?><tr><td><?=adbsH($c['column_name'])?></td><td><?=adbsH($c['column_type'])?></td><td><?=adbsH($c['nullable'])?></td><td><?=adbsH($c['column_key']?:'—')?></td></tr><?php endforeach;?></tbody></table></div><h3>Indexes</h3><div class="adbs-table-wrap"><table><thead><tr><th>Index</th><th>Column</th><th>Position</th><th>Unique</th></tr></thead><tbody><?php foreach($schema['indexes'] as $i):if($i['table_name']!==$t['table_name'])continue;?><tr><td><?=adbsH($i['index_name'])?></td><td><?=adbsH($i['column_name'])?></td><td><?=adbsH($i['sequence_number'])?></td><td><?= (int)$i['non_unique']===0?'Yes':'No' ?></td></tr><?php endforeach;?></tbody></table></div></details><?php endforeach;?>
<h3>Foreign key relationships</h3><?php if(!$schema['keys']):?><p class="adbs-muted">No foreign key relationships were returned.</p><?php else:?><div class="adbs-table-wrap"><table><thead><tr><th>Child table / column</th><th>Parent table / column</th><th>Constraint</th></tr></thead><tbody><?php foreach($schema['keys'] as $key):?><tr><td><?=adbsH($key['child_table'].'.'.$key['child_column'])?></td><td><?=adbsH($key['parent_table'].'.'.$key['parent_column'])?></td><td><?=adbsH($key['constraint_name'])?></td></tr><?php endforeach;?></tbody></table></div><?php endif; ?></section>
<footer class="adbs-muted">Read-only analytics · Live database results may change between queries.</footer></main></div></body></html>
