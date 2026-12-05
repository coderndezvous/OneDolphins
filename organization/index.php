<?php
require_once __DIR__.'/auth.php';
require_once __DIR__.'/../includes/notifications.php';
require_once __DIR__.'/../includes/announcement_categories.php';
require_once __DIR__.'/../includes/event_images.php';
require_once __DIR__.'/../includes/organization_merchandise.php';
$tabs=['dashboard'=>'Dashboard','events'=>'Manage Events','merchandise'=>'Manage Merchandise','announcements'=>'Manage Announcements','registrations'=>'Manage Registered Students','notifications'=>'Notifications','attendance'=>'Attendance Monitoring','reports'=>'Attendance Reports','audit'=>'Audit Logs','access'=>'Access Management'];
$tab=is_string($_GET['tab']??null)&&isset($tabs[$_GET['tab']])?$_GET['tab']:'dashboard';
$eventId=orgId($_GET['event_id']??null);$error='';$notice=$_SESSION['org_notice']??'';unset($_SESSION['org_notice']);$preview=null;$newImage=null;
function field(string $key,int $max,bool $required=true): string { $v=orgPost($key);if(($required&&$v==='')||mb_strlen($v)>$max)throw new DomainException('Invalid '.str_replace('_',' ',$key).'.');return $v; }
function orgRedirect(string $tab,int $eventId=0): void {header('Location: index.php?tab='.$tab.($eventId?'&event_id='.$eventId:''));exit;}
function orgTokenField(): void {echo '<input type="hidden" name="csrf_token" value="'.orgEscape(orgCsrf()).'">';}
function ownedEvent(PDO $pdo,int $org,int $id,bool $lock=false): array {$e=orgQuery($pdo,'SELECT * FROM events WHERE id=? AND organization_id=?'.($lock?' FOR UPDATE':''),[$id,$org])->fetch();if(!$e)throw new DomainException('Event not found in this organization.');return $e;}
if($_SERVER['REQUEST_METHOD']==='POST' && ($tab==='merchandise' || str_starts_with(orgPost('action'),'merch_'))){
 $tab='merchandise'; orgCheckCsrf();
 try { $_SESSION['org_notice']=orgMerchHandle($pdo,$org,$orgUser); orgRedirect('merchandise'); }
 catch(Throwable $ex){ $error=$ex instanceof DomainException?$ex->getMessage():'Unable to save merchandise. Please try again.'; if(!($ex instanceof DomainException))error_log('Organization merchandise failed: '.get_class($ex)); }
} elseif($_SERVER['REQUEST_METHOD']==='POST'){
 orgCheckCsrf();$action=orgPost('action');$id=orgId($_POST['id']??null);
 try{
  $pdo->beginTransaction();
  // Serialize changes per organization, including revocation and membership.
  if(!orgQuery($pdo,'SELECT id FROM organizations WHERE id=? AND archived_at IS NULL FOR UPDATE',[$org])->fetchColumn())throw new DomainException('Organization is unavailable.');
  $role=orgQuery($pdo,'SELECT officer_role FROM organization_officers WHERE organization_id=? AND user_id=? FOR UPDATE',[$org,$orgUser])->fetchColumn();
  if(!$role)throw new DomainException('Your organization access was removed.');
  $isPresident=$role==='president';
  switch($action){
   case 'save_event':
    $tab='events';$title=field('title',200);$description=field('description',60000);$location=field('location',255);$type=field('event_type',100,false);$date=field('event_date',16);
    $d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$date);if(!$d||$d->format('Y-m-d\TH:i')!==$date)throw new DomainException('Invalid event date.');
    $old=$id?ownedEvent($pdo,$org,$id,true):null;if($old&&$old['archived_at'])throw new DomainException('Archived events cannot be edited.');
    $newImage=storeEventImage();$image=$newImage?'assets/uploads/events/'.$newImage:($old['image']??null);
    $args=[$title,$orgAccess['name'],$type?:null,$description,$d->format('Y-m-d H:i:s'),$location,$image];
    if($id){orgQuery($pdo,'UPDATE events SET title=?,organizer=?,event_type=?,description=?,event_date=?,location=?,image=? WHERE id=? AND organization_id=?',[...$args,$id,$org]);$changed=[];foreach(['title'=>$title,'event_date'=>$d->format('Y-m-d H:i:s'),'location'=>$location] as $k=>$v)if($old[$k]!==$v)$changed[]=$k;notifyRegisteredStudentsAboutEventUpdate($pdo,$id,$title,$changed);}
    else{orgQuery($pdo,"INSERT INTO events (title,organizer,event_type,description,event_date,location,image,category,organization_id) VALUES (?,?,?,?,?,?,?,'Organization',?)",[...$args,$org]);$id=(int)$pdo->lastInsertId();notifyStudentsAboutNewEvent($pdo,$id,$title);}
    orgAudit($pdo,$org,$orgUser,$old?'org.event_update':'org.event_create','event',$id,['title'=>$title]);$notice='Event saved.';break;
   case 'archive_event':
    $tab='events';$old=ownedEvent($pdo,$org,$id,true);if($old['archived_at'])throw new DomainException('Event already archived.');orgQuery($pdo,'UPDATE events SET archived_at=NOW() WHERE id=? AND organization_id=?',[$id,$org]);orgAudit($pdo,$org,$orgUser,'org.event_archive','event',$id);$notice='Event archived.';break;
   case 'save_announcement':
    $tab='announcements';$title=field('title',200);$content=field('content',60000);$announcementCategory=odAnnouncementCategoryForOrganization($pdo,$org);
    if($id){if(!orgQuery($pdo,'SELECT id FROM announcements WHERE id=? AND organization_id=? FOR UPDATE',[$id,$org])->fetchColumn())throw new DomainException('Announcement not found.');orgQuery($pdo,'UPDATE announcements SET title=?,content=?,category=? WHERE id=? AND organization_id=?',[$title,$content,$announcementCategory,$id,$org]);}
    else{orgQuery($pdo,"INSERT INTO announcements (title,author,category,content,organization_id) VALUES (?,?,?,?,?)",[$title,$orgAccess['name'],$announcementCategory,$content,$org]);$id=(int)$pdo->lastInsertId();notifyStudentsAboutAnnouncement($pdo,$id,$title,$orgAccess['name']);}
    orgAudit($pdo,$org,$orgUser,'org.announcement_save','announcement',$id);$notice='Announcement saved.';break;
   case 'delete_announcement':
    $tab='announcements';$s=orgQuery($pdo,'DELETE FROM announcements WHERE id=? AND organization_id=?',[$id,$org]);if($s->rowCount()!==1)throw new DomainException('Announcement not found.');orgAudit($pdo,$org,$orgUser,'org.announcement_delete','announcement',$id);$notice='Announcement deleted.';break;
   case 'read_notifications':
    $tab='notifications';orgQuery($pdo,'UPDATE organization_notifications SET is_read=1 WHERE organization_id=?',[$org]);$notice='Organization notifications marked read.';break;
   case 'preview_ticket': case 'confirm_ticket':
    $tab='attendance';$eventId=orgId($_POST['event_id']??null);$event=ownedEvent($pdo,$org,$eventId,true);if($event['archived_at'])throw new DomainException('This event is archived.');$code=strtoupper(field('ticket_code',32));if(!preg_match('/\A[A-F0-9]{32}\z/',$code))throw new DomainException('Invalid ticket code.');
    $r=orgQuery($pdo,'SELECT er.id,er.user_id,er.checked_in_at,u.first_name,u.last_name,u.student_number,u.program, CASE WHEN NOW() BETWEEN DATE_SUB(e.event_date,INTERVAL 1 HOUR) AND DATE_ADD(e.event_date,INTERVAL 6 HOUR) THEN 1 ELSE 0 END AS window_open FROM event_registrations er JOIN events e ON e.id=er.event_id JOIN users u ON u.id=er.user_id WHERE e.organization_id=? AND er.event_id=? AND er.ticket_code=? FOR UPDATE',[$org,$eventId,$code])->fetch();
    if(!$r)throw new DomainException('Ticket not found for this event.');if($r['checked_in_at'])throw new DomainException('This ticket has already checked in.');if(!(int)$r['window_open'])throw new DomainException('Check-in is closed. It opens 1 hour before the event and closes 6 hours afterward.');
    if($action==='preview_ticket'){$preview=$r;$preview['code']=$code;$_SESSION['org_ticket_preview']=['organization'=>$org,'actor'=>$orgUser,'event'=>$eventId,'id'=>(int)$r['id'],'code'=>$code,'expires'=>time()+300];break;}
    if(($_SESSION['org_ticket_preview']['organization']??0)!==$org || ($_SESSION['org_ticket_preview']['actor']??0)!==$orgUser || ($_SESSION['org_ticket_preview']['event']??0)!==$eventId || ($_SESSION['org_ticket_preview']['id']??0)!==(int)$r['id'] || ($_SESSION['org_ticket_preview']['code']??'')!==$code || ($_SESSION['org_ticket_preview']['expires']??0)<time() || orgId($_POST['registration_id']??null)!==(int)$r['id']||orgPost('identity_confirmed')!=='yes')throw new DomainException('Confirm the student identity first.');
    $s=orgQuery($pdo,'UPDATE event_registrations er JOIN events e ON e.id=er.event_id SET er.checked_in_at=NOW(),er.checked_in_by=? WHERE er.id=? AND e.organization_id=? AND er.event_id=? AND er.checked_in_at IS NULL AND e.archived_at IS NULL AND NOW() BETWEEN DATE_SUB(e.event_date,INTERVAL 1 HOUR) AND DATE_ADD(e.event_date,INTERVAL 6 HOUR)',[$orgUser,$r['id'],$org,$eventId]);if($s->rowCount()!==1)throw new DomainException('Check-in could not be recorded.');orgAudit($pdo,$org,$orgUser,'org.attendance_check_in','event_registration',(int)$r['id']);createNotification($pdo,(int)$r['user_id'],'Attendance Confirmed','Your attendance for '.$event['title'].' has been recorded.','attendance_confirmed','/OneDolphins/my_events.php');unset($_SESSION['org_ticket_preview']);$notice='Student checked in successfully.';break;
   case 'remove_member':
    $tab='registrations';
    if(!$isPresident)throw new DomainException('Only the president can remove members.');
    if(!$id || $id===$orgUser)throw new DomainException('You cannot remove yourself.');
    // The controller already holds the organization lock and has rechecked the actor's role.
    // Do not remove membership while a president or officer assignment is active.
    $targetRole=orgQuery($pdo,'SELECT officer_role FROM organization_officers WHERE organization_id=? AND user_id=? FOR UPDATE',[$org,$id])->fetchColumn();
    if($targetRole)throw new DomainException('Revoke officer access first. The president cannot be removed here.');
    $removed=orgQuery($pdo,'DELETE FROM organization_members WHERE organization_id=? AND user_id=?',[$org,$id]);
    if($removed->rowCount()!==1)throw new DomainException('Member not found in this organization.');
    orgAudit($pdo,$org,$orgUser,'org.member_remove','user',$id);
    createNotification($pdo,$id,'Organization Membership Removed','Your membership in '.$orgAccess['name'].' has been removed. Your event registration and attendance records are unchanged.','organization_membership_removed','/OneDolphins/organizations.php');
    $notice='Member removed successfully. Event registration and attendance records were preserved.';break;
   case 'grant_officer': case 'revoke_officer':
    $tab='access';if(!$isPresident)throw new DomainException('Only the president can manage access.');
    if($action==='grant_officer'){$email=field('email',190);$u=orgQuery($pdo,"SELECT u.id FROM users u JOIN organization_members m ON m.user_id=u.id WHERE m.organization_id=? AND u.email=? AND u.role='student'",[$org,$email])->fetchColumn();if(!$u)throw new DomainException('The student must already be a member of this organization.');if(orgQuery($pdo,'SELECT 1 FROM organization_officers WHERE organization_id=? AND user_id=?',[$org,$u])->fetchColumn())throw new DomainException('This member already has access.');orgQuery($pdo,"INSERT INTO organization_officers (organization_id,user_id,officer_role) VALUES (?,?,'officer')",[$org,$u]);orgAudit($pdo,$org,$orgUser,'org.officer_grant','user',(int)$u);$notice='Officer access granted.';}
    elseif($action==='revoke_officer'){$s=orgQuery($pdo,"DELETE FROM organization_officers WHERE organization_id=? AND user_id=? AND officer_role='officer'",[$org,$id]);if($s->rowCount()!==1)throw new DomainException('Officer not found or cannot be removed.');orgAudit($pdo,$org,$orgUser,'org.officer_revoke','user',$id);$notice='Officer access revoked.';}
    break;
   default:throw new DomainException('Invalid action.');
  }
  $pdo->commit();
  if($action!=='preview_ticket'){$_SESSION['org_notice']=$notice;orgRedirect($tab,$tab==='attendance'?$eventId:0);}
 }catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();removeNewEventImage($newImage);$error=$ex instanceof DomainException?$ex->getMessage():'Unable to complete the operation. Please try again.';if(!($ex instanceof DomainException))error_log('Organization action failed: '.get_class($ex));}
}
$events=orgQuery($pdo,'SELECT * FROM events WHERE organization_id=? ORDER BY event_date DESC,id DESC',[$org])->fetchAll();
$unread=(int)orgQuery($pdo,'SELECT COUNT(*) FROM organization_notifications WHERE organization_id=? AND is_read=0',[$org])->fetchColumn();
$selected=null;foreach($events as $ev)if((int)$ev['id']===$eventId&&!$ev['archived_at'])$selected=$ev;
function eventFields(array $ev=[]): void {?>
<label>Event Title<input name="title" maxlength="200" required value="<?= orgEscape($ev['title']??'') ?>"></label><label>Event Type<input name="event_type" maxlength="100" value="<?= orgEscape($ev['event_type']??'') ?>"></label><label>Date and Time<input type="datetime-local" name="event_date" required value="<?= orgEscape(isset($ev['event_date'])?str_replace(' ','T',substr($ev['event_date'],0,16)):'') ?>"></label><label>Location<input name="location" maxlength="255" required value="<?= orgEscape($ev['location']??'') ?>"></label><label>Description<textarea name="description" rows="4" required><?= orgEscape($ev['description']??'') ?></textarea></label><label>Event photo (JPG/PNG, max 2 MB)<input type="file" name="image" accept="image/jpeg,image/png"></label><?php }
function announcementFields(array $a=[]): void {?> <label>Title<input name="title" maxlength="200" required value="<?= orgEscape($a['title']??'') ?>"></label><label>Content<textarea name="content" rows="4" required><?= orgEscape($a['content']??'') ?></textarea></label><?php }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= orgEscape($tabs[$tab]) ?> | OneDolphins Organization</title><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/dashboard.css"><link rel="stylesheet" href="../assets/css/organization-portal.css"><link rel="stylesheet" href="../assets/css/organization-merchandise.css?v=1"><link rel="stylesheet" href="/OneDolphins/assets/css/sidebar-logo.css?v=20261203-3"><?php if($tab==='dashboard'):?><link rel="stylesheet" href="../assets/css/organization-dashboard.css?v=1"><?php endif;?><?php if($tab==='reports'):?><link rel="stylesheet" href="../assets/css/organization-reports.css?v=1"><?php endif;?><?php if($tab==='notifications'):?><link rel="stylesheet" href="../assets/css/organization-notifications.css?v=1"><?php endif;?><?php if($tab==='registrations'):?><link rel="stylesheet" href="../assets/css/organization-registrations.css?v=1"><?php endif;?><link rel="stylesheet" href="../assets/css/organization-sidebar-menu.css?v=1"></head><body class="dashboard-page org-portal"><div class="dashboard-layout"><aside class="sidebar admin-sidebar org-sidebar"><a class="sidebar-brand od-brand-link" href="/OneDolphins/organization/index.php?tab=dashboard"><img class="od-sidebar-logo" src="/OneDolphins/assets/images/sidebar-logo.png" width="48" height="48" alt="" aria-hidden="true"><h2>OneDolphins</h2><p>Organization Portal</p><p><?= orgEscape($orgAccess['name']) ?></p></a><nav class="sidebar-nav" aria-label="Organization navigation">
<?php $attendanceTabs=['attendance','reports']; $eventsExpanded=$tab==='events'||in_array($tab,$attendanceTabs,true); ?>
<?php foreach($tabs as $key=>$label): ?>
    <?php if(in_array($key,$attendanceTabs,true))continue; ?>
    <?php if($key==='events'): ?>
        <div class="org-events-menu" data-org-events-menu>
            <div class="org-events-menu-row">
                <a href="index.php?tab=events" <?= $tab==='events'?'class="active" aria-current="page"':'' ?> data-org-events-link>Manage Events</a>
                <button type="button" class="org-events-toggle" data-org-events-toggle aria-controls="org-events-submenu" aria-expanded="<?= $eventsExpanded?'true':'false' ?>" aria-label="<?= $eventsExpanded?'Collapse':'Expand' ?> Manage Events menu">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
            </div>
            <div class="org-events-submenu" id="org-events-submenu" <?= $eventsExpanded?'':'hidden' ?>>
                <?php foreach($attendanceTabs as $child): ?>
                    <a href="index.php?tab=<?= orgEscape($child) ?>" <?= $tab===$child?'class="active" aria-current="page"':'' ?>><?= orgEscape($tabs[$child]) ?></a>
                <?php endforeach; ?>
            </div>
        </div>
    <?php else: ?>
        <a href="index.php?tab=<?= orgEscape($key) ?>" <?= $key===$tab?'class="active" aria-current="page"':'' ?>><?= orgEscape($label) ?><?= $key==='notifications'&&$unread?' ('.$unread.')':'' ?></a>
    <?php endif; ?>
<?php endforeach; ?>
</nav><form method="post" action="/OneDolphins/logout.php"><?php orgTokenField();?><button name="action" value="logout" class="logout-btn">Logout</button></form></aside><script defer src="../assets/js/sidebar-scroll.js?v=1"></script><script defer src="../assets/js/organization-sidebar-menu.js?v=1"></script><main class="dashboard-main"><section class="admin-welcome"><h1><?= orgEscape($tabs[$tab]) ?></h1><p><?= orgEscape($orgAccess['name']) ?> · <?= orgEscape(ucfirst($orgAccess['officer_role'])) ?></p></section><?php if($notice):?><div class="alert-success"><?= orgEscape($notice) ?></div><?php endif;?><?php if($error):?><div class="alert-error" role="alert"><?= orgEscape($error) ?></div><?php endif;?>
<?php if($tab==='dashboard'): require __DIR__.'/dashboard_panel.php'; ?>
<?php elseif($tab==='merchandise'): require __DIR__.'/merchandise_panel.php'; ?>
<?php elseif($tab==='events'):?>
<section class="admin-section"><h2>Create Event</h2><form method="post" enctype="multipart/form-data" class="org-form"><?php orgTokenField();eventFields();?><button name="action" value="save_event" class="admin-primary-btn">Publish Event</button></form></section><section class="admin-section"><h2>Organization Events</h2><?php if(!$events):?><p>No events yet.</p><?php endif;?><?php foreach($events as $ev):?><article class="org-note"><strong><?= orgEscape($ev['title']) ?></strong><p><?= orgEscape($ev['event_date'].' · '.$ev['location']) ?><?= $ev['archived_at']?' · Archived':'' ?></p><?php if(!$ev['archived_at']):?><details class="org-detail"><summary>Edit event</summary><form method="post" enctype="multipart/form-data" class="org-form"><?php orgTokenField();?><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><?php eventFields($ev);?><button name="action" value="save_event" class="admin-primary-btn">Save Changes</button></form></details><form method="post" onsubmit="return confirm('Archive this event?')"><?php orgTokenField();?><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>"><button name="action" value="archive_event" class="admin-secondary-btn">Archive</button></form><?php endif;?></article><?php endforeach;?></section>
<?php elseif($tab==='announcements'): $rows=orgQuery($pdo,'SELECT * FROM announcements WHERE organization_id=? ORDER BY id DESC',[$org])->fetchAll();?>
<section class="admin-section"><h2>Publish announcement</h2><form method="post" class="org-form"><?php orgTokenField();announcementFields();?><button name="action" value="save_announcement" class="admin-primary-btn">Publish Announcement</button></form></section><section class="admin-section"><h2>Organization Announcements</h2><?php if(!$rows):?><p>No Announcements yet.</p><?php endif;?><?php foreach($rows as $a):?><article class="org-note"><strong><?= orgEscape($a['title']) ?></strong><p class="org-preserve"><?= orgEscape($a['content']) ?></p><details class="org-detail"><summary>Edit</summary><form method="post" class="org-form"><?php orgTokenField();?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><?php announcementFields($a);?><button name="action" value="save_announcement" class="admin-primary-btn">Save Changes</button></form></details><form method="post" onsubmit="return confirm('Delete announcement?')"><?php orgTokenField();?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><button name="action" value="delete_announcement" class="admin-secondary-btn">Delete</button></form></article><?php endforeach;?></section>
<?php elseif($tab==='registrations'): require __DIR__.'/registrations_panel.php'; ?>
<?php elseif($tab==='notifications'): require __DIR__.'/notifications_panel.php'; ?>
<?php elseif($tab==='attendance'):?>
<section class="admin-section"><h2>Select Event</h2><form method="get" class="org-form"><input type="hidden" name="tab" value="attendance"><label>Event<select name="event_id" required><option value="">Choose event</option><?php foreach($events as $ev):if($ev['archived_at'])continue;?><option value="<?= (int)$ev['id'] ?>" <?= (int)$ev['id']===$eventId?'selected':'' ?>><?= orgEscape($ev['title']) ?></option><?php endforeach;?></select></label><button class="admin-primary-btn">Select Event</button></form></section><?php if($selected):?><section class="admin-section"><h2>Scan ticket · <?= orgEscape($selected['title']) ?></h2><div id="qr-reader"></div><p id="scan-result" role="status">Waiting for QR code...</p><form method="post" class="org-form"><?php orgTokenField();?><input type="hidden" name="event_id" value="<?= $eventId ?>"><label>Ticket code<input id="ticket_code" name="ticket_code" maxlength="32" pattern="[A-Fa-f0-9]{32}" required autocomplete="off"></label><button name="action" value="preview_ticket" class="admin-primary-btn">Find and Verify Ticket</button></form></section><?php endif;?><?php if($preview):?><section class="admin-section"><h2>Confirm identity</h2><p><?= orgEscape($preview['first_name'].' '.$preview['last_name'].' · '.$preview['student_number'].' · '.$preview['program']) ?></p><form method="post" class="org-form"><?php orgTokenField();?><input type="hidden" name="event_id" value="<?= $eventId ?>"><input type="hidden" name="registration_id" value="<?= (int)$preview['id'] ?>"><input type="hidden" name="ticket_code" value="<?= orgEscape($preview['code']) ?>"><label><input type="checkbox" name="identity_confirmed" value="yes" required> I verified this student's identity.</label><button name="action" value="confirm_ticket" class="admin-primary-btn">Confirm Check-in</button></form></section><?php endif;?>
<?php elseif($tab==='reports'): require __DIR__.'/reports_panel.php'; ?>
<?php elseif($tab==='audit'): $logs=orgQuery($pdo,"SELECT a.action,a.entity_type,a.entity_id,a.created_at,CONCAT(u.first_name,' ',u.last_name) AS actor FROM audit_logs a LEFT JOIN users u ON u.id=a.admin_id WHERE a.organization_id=? ORDER BY a.id DESC LIMIT 200",[$org])->fetchAll();?>
<section class="admin-section"><h2>Recent Organization Activity</h2><div class="org-table"><table class="admin-table"><thead><tr><th>Actor</th><th>Action</th><th>Record</th><th>Time</th></tr></thead><tbody><?php foreach($logs as $l):?><tr><?php foreach([$l['actor']??'Deleted account',$l['action'],$l['entity_type'].' #'.$l['entity_id'],$l['created_at']] as $v):?><td><?= orgEscape($v) ?></td><?php endforeach;?></tr><?php endforeach;?></tbody></table></div><?php if(!$logs):?><p>No audit records yet.</p><?php endif;?></section>
<?php elseif($tab==='access'): $officers=orgQuery($pdo,'SELECT o.user_id,o.officer_role,u.first_name,u.last_name,u.email FROM organization_officers o JOIN users u ON u.id=o.user_id WHERE o.organization_id=? ORDER BY o.officer_role,u.first_name',[$org])->fetchAll();?>
<section class="admin-section"><h2>Organization Officers</h2><p>Officers can manage organization operations. Only the president can grant or revoke officer access.</p><?php foreach($officers as $o):?><article class="org-note"><strong><?= orgEscape($o['first_name'].' '.$o['last_name']) ?></strong><p><?= orgEscape($o['email'].' · '.$o['officer_role']) ?></p><?php if($isPresident&&$o['officer_role']==='officer'):?><form method="post" onsubmit="return confirm('Revoke this officer access?')"><?php orgTokenField();?><input type="hidden" name="id" value="<?= (int)$o['user_id'] ?>"><button name="action" value="revoke_officer" class="admin-secondary-btn">Revoke Access</button></form><?php endif;?></article><?php endforeach;?><?php if($isPresident):?><form method="post" class="org-form"><?php orgTokenField();?><label>Existing member's student email<input type="email" name="email" maxlength="190" required></label><button name="action" value="grant_officer" class="admin-primary-btn">Add Officer</button></form><?php endif;?></section>
<?php endif;?></main></div><?php if($tab==='attendance'&&$selected):?><?php if(is_file(__DIR__.'/../assets/js/html5-qrcode.min.js')):?><script src="../assets/js/html5-qrcode.min.js"></script><?php else:?><script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script><?php endif;?><script src="../assets/js/event-qr-scanner.js?v=2"></script><?php endif;?></body></html>
