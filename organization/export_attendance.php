<?php
require_once __DIR__.'/auth.php';
$rows=orgQuery($pdo,'SELECT e.title,u.student_number,u.first_name,u.last_name,r.registered_at,r.checked_in_at FROM event_registrations r JOIN events e ON e.id=r.event_id JOIN users u ON u.id=r.user_id WHERE e.organization_id=? ORDER BY e.id,r.id',[$org]);
header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="organization-attendance.csv"');
$out=fopen('php://output','w');fputcsv($out,['Event','Student number','First name','Last name','Registered at','Checked in at'],',','"','');
while($r=$rows->fetch(PDO::FETCH_NUM)){foreach($r as &$v){$v=(string)$v;if(preg_match('/^\s*[=+\-@\t\r\n]/u',$v))$v="'".$v;}unset($v);fputcsv($out,$r,',','"','');}fclose($out);
