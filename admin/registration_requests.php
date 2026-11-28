<?php
require_once __DIR__ . '/auth.php';
requireAdminRole(['super_admin']);
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__.'/../includes/organization_tools.php';
header('Cache-Control: no-store');
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function postString(string $key): string { return is_string($_POST[$key] ?? null) ? $_POST[$key] : ''; }
$csrf = $_SESSION['admin_application_csrf'] ??= bin2hex(random_bytes(32));
$roles = ['event_admin'=>'Event Admin','announcement_admin'=>'Announcement Admin','super_admin'=>'Super Admin'];
$types = ['faculty'=>'Faculty','staff'=>'Staff','organization'=>'Organization','administrators'=>'Administrators'];
$error = ''; $notice = $_SESSION['admin_application_notice'] ?? ''; unset($_SESSION['admin_application_notice']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, postString('csrf_token'))) { http_response_code(403); exit('Invalid request token.'); }
    $id = filter_var(postString('request_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    $action = postString('action');
    try {
        if (!$id || !in_array($action,['approve','decline'],true)) throw new DomainException('Invalid application action.');
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM admin_registration_requests WHERE id=? FOR UPDATE'); $stmt->execute([$id]); $request = $stmt->fetch();
        if (!$request || $request['status'] !== 'pending') throw new DomainException('This application is no longer pending.');
        $reviewer = (int)$admin['id'];
        if ($action === 'approve') {
            $role = postString('role');
            $isOrganization = $request['account_type'] === 'organization';
            $organizationId = 0;
            if ($isOrganization) {
                $organizationId = orgId($_POST['organization_id'] ?? null);
                if (!$organizationId || !orgQuery($pdo,'SELECT id FROM organizations WHERE id=? AND archived_at IS NULL FOR UPDATE',[$organizationId])->fetchColumn()) throw new DomainException('Select an active organization.');
                if (orgQuery($pdo,"SELECT 1 FROM organization_officers WHERE organization_id=? AND officer_role='president'",[$organizationId])->fetchColumn()) throw new DomainException('This organization already has a president. Review its access separately.');
                $role = null; // Organization accounts never receive a university-wide admin role here.
            } elseif (!isset($roles[$role]) || ($role === 'super_admin' && $request['account_type'] !== 'administrators')) throw new DomainException('Choose an allowed permission role.');
            if (postString('identity_checked') !== '1') throw new DomainException('Confirm the applicant’s identity and authorization first.');
            if (!$request['password_hash'] || !$request['email_verified_at']) throw new DomainException('Application is incomplete.');
            $first = $request['account_type'] === 'organization' ? $request['organization_name'] : $request['first_name'];
            $last = $request['account_type'] === 'organization' ? '' : $request['last_name'];
            if (!$first || $last === null) throw new DomainException('Application is incomplete.');
            $stmt = $pdo->prepare("INSERT INTO users (first_name,last_name,student_number,year_level,program,email,password_hash,role) VALUES (?,?,NULL,NULL,NULL,?,?,'admin')");
            $stmt->execute([$first,$last,$request['email'],$request['password_hash']]); $userId=(int)$pdo->lastInsertId();
            if ($isOrganization) {
                orgQuery($pdo,"INSERT INTO organization_officers (organization_id,user_id,officer_role) VALUES (?,?,'president')",[$organizationId,$userId]);
                orgAudit($pdo,$organizationId,$reviewer,'org.president_approve','user',$userId);
            } else { $stmt=$pdo->prepare('INSERT INTO admin_roles (user_id,role) VALUES (?,?)'); $stmt->execute([$userId,$role]); }
            $stmt=$pdo->prepare("UPDATE admin_registration_requests SET status='approved',approved_role=?,user_id=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),password_hash=NULL WHERE id=? AND status='pending'");
            $stmt->execute([$role,$userId,$reviewer,$id]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Application changed.');
            writeAudit($pdo,$reviewer,'admin.application_approve','admin_registration_request',$id,['user_id'=>$userId,'account_type'=>$request['account_type'],'role'=>$role]);
            $notice=$isOrganization?'Organization application approved. Use the dedicated Organization Portal login.':'Application approved. The applicant can now sign in using the registered email and password.';
        } else {
            $reason=trim(postString('decline_reason'));
            if ($reason === '' || strlen($reason)>500) throw new DomainException('Enter a decline reason of up to 500 bytes.');
            $stmt=$pdo->prepare("UPDATE admin_registration_requests SET status='declined',decline_reason=?,reviewed_by=?,reviewed_at=UTC_TIMESTAMP(),password_hash=NULL WHERE id=? AND status='pending'");
            $stmt->execute([$reason,$reviewer,$id]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Application changed.');
            writeAudit($pdo,$reviewer,'admin.application_decline','admin_registration_request',$id,['account_type'=>$request['account_type']]);
            $notice='Application declined. No account was created.';
        }
        $pdo->commit(); $_SESSION['admin_application_notice']=$notice; header('Location: registration_requests.php'); exit;
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($ex instanceof DomainException) $error=$ex->getMessage();
        elseif ($ex instanceof PDOException && $ex->getCode()==='23000') $error='An account with that email already exists, or the record conflicts with existing data. No approval was saved.';
        else { error_log('Admin application review failed: '.get_class($ex)); $error='Unable to save the decision. Please try again.'; }
    }
}
// Do not select or display pending password hashes in the review interface.
$filter = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'pending';
if (!in_array($filter,['pending','approved','declined'],true)) $filter='pending';
$columns='id,account_type,first_name,last_name,organization_name,department,personnel_number,office,admin_position,email,email_verified_at,status,approved_role,decline_reason,reviewed_at,updated_at';
$stmt=$pdo->prepare("SELECT COUNT(*) FROM admin_registration_requests WHERE status=?"); $stmt->execute([$filter]); $count=(int)$stmt->fetchColumn();
$page=filter_var($_GET['page']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: 1; $pages=max(1,(int)ceil($count/25)); $page=min($page,$pages); $offset=($page-1)*25;
$stmt=$pdo->prepare("SELECT $columns FROM admin_registration_requests WHERE status=? ORDER BY updated_at DESC,id DESC LIMIT 25 OFFSET $offset"); $stmt->execute([$filter]); $requests=$stmt->fetchAll();
$activeOrganizations=orgQuery($pdo,"SELECT id,name FROM organizations WHERE archived_at IS NULL ORDER BY name")->fetchAll();
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Admin Applications | OneDolphins</title><link rel="stylesheet" href="../assets/css/style.css"><link rel="stylesheet" href="../assets/css/dashboard.css"><style>.application-card{border:1px solid #d9e1ef;border-radius:10px;padding:18px;margin:16px 0;overflow-wrap:anywhere}.application-card h3{margin:0 0 12px}.application-card p{margin:6px 0}.application-card form{margin-top:16px}.application-card label{display:block;margin:8px 0}.application-card select,.application-card textarea{display:block;max-width:100%;padding:8px;margin:8px 0}.application-card textarea{width:100%}.application-card .identity-check{display:flex;gap:8px;align-items:flex-start}.application-tabs{display:flex;gap:12px;flex-wrap:wrap;margin:16px 0}.application-tabs a{color:#101581}.application-tabs a[aria-current]{font-weight:bold;text-decoration:underline}</style></head>
<body class="dashboard-page"><div class="dashboard-layout"><?php $adminSidebarPage='registration_requests.php'; require __DIR__.'/../includes/admin_sidebar.php'; ?><main class="dashboard-main">
<header class="admin-welcome"><h1>Admin Applications</h1><p>Review faculty, staff, organization and administrator account requests.</p></header>
<section class="admin-section"><p>Email verification proves mailbox access, not employment, position or organization membership. Check official university records and authorization before approval.</p>
<?php if ($notice): ?><div class="alert-success" role="status"><?= e($notice) ?></div><?php endif; ?><?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<nav class="application-tabs" aria-label="Application status"><?php foreach (['pending'=>'Pending','approved'=>'Approved','declined'=>'Declined'] as $key=>$label): ?><a href="?status=<?= e($key) ?>" <?= $filter===$key?'aria-current="page"':'' ?>><?= e($label) ?></a><?php endforeach; ?></nav>
<h2><?= e(ucfirst($filter)) ?> applications (<?= $count ?>)</h2>
<?php if (!$requests): ?><p>No applications in this category.</p><?php endif; ?>
<?php foreach ($requests as $r): ?><article class="application-card"><h3><?= e($r['account_type']==='organization'?$r['organization_name']:trim($r['first_name'].' '.$r['last_name'])) ?></h3><p><strong>Application #<?= (int)$r['id'] ?> · <?= e($types[$r['account_type']]??$r['account_type']) ?> · <?= e(ucfirst($r['status'])) ?></strong></p><p>Email: <?= e($r['email']) ?> (verified)</p>
<?php foreach (['department'=>'Department','personnel_number'=>$r['account_type']==='staff'?'Staff ID Number':'Faculty ID Number','office'=>'Office','admin_position'=>'Admin Position'] as $key=>$label): ?><?php if ($r[$key]!==null): ?><p><?= e($label) ?>: <?= e($r[$key]) ?></p><?php endif; ?><?php endforeach; ?>
<p>Email verified (UTC): <?= e($r['email_verified_at']) ?></p>
<?php if ($r['status']==='pending'): ?>
<form method="POST" onsubmit="return confirm('Approve this application and grant the selected permissions?');"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="approve"><?php if($r['account_type']==='organization'): ?><label for="organization-<?= (int)$r['id'] ?>">Assign organization (President access only)</label><select name="organization_id" id="organization-<?= (int)$r['id'] ?>" required><option value="">Select existing organization</option><?php foreach($activeOrganizations as $o):?><option value="<?= (int)$o['id'] ?>"><?= e($o['name']) ?></option><?php endforeach;?></select><?php else: ?><label for="role-<?= (int)$r['id'] ?>">Assign permission role</label><select id="role-<?= (int)$r['id'] ?>" name="role" required><option value="">Select role</option><?php foreach ($roles as $key=>$label): ?><?php if ($key!=='super_admin'||$r['account_type']==='administrators'): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endif; ?><?php endforeach; ?></select><?php endif; ?><label class="identity-check"><input type="checkbox" name="identity_checked" value="1" required> I checked the applicant’s identity and authorization for the selected permissions.</label><button type="submit" class="admin-primary-btn">Approve Application</button></form>
<form method="POST" onsubmit="return confirm('Decline this application?');"><input type="hidden" name="csrf_token" value="<?= e($csrf) ?>"><input type="hidden" name="request_id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="decline"><label for="reason-<?= (int)$r['id'] ?>">Decline reason</label><textarea id="reason-<?= (int)$r['id'] ?>" name="decline_reason" maxlength="500" rows="2" required></textarea><button type="submit" class="admin-delete-btn">Decline Application</button></form>
<?php elseif ($r['status']==='approved'): ?><p>Assigned role: <?= e($r['account_type']==='organization' && !$r['approved_role'] ? 'Organization President (scoped)' : ($roles[$r['approved_role']]??$r['approved_role'])) ?></p><?php else: ?><p>Decline reason: <?= e($r['decline_reason']) ?></p><?php endif; ?>
<?php if ($r['reviewed_at']): ?><p>Reviewed (UTC): <?= e($r['reviewed_at']) ?></p><?php endif; ?></article><?php endforeach; ?>
<nav class="application-tabs" aria-label="Pagination"><?php if ($page>1): ?><a href="?status=<?= e($filter) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $pages ?></span><?php if ($page<$pages): ?><a href="?status=<?= e($filter) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?></nav>
</section></main></div></body></html>
