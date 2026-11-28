<?php
if(session_status()===PHP_SESSION_NONE)session_start();
require_once __DIR__.'/../config/database.php';
require_once __DIR__.'/../includes/organization_tools.php';
header('Cache-Control: no-store, private');
if (isset($_SESSION['user_id'])) { http_response_code(403); exit('Sign out and use the shared Administrator Login for organization access.'); }
$orgUser=(int)($_SESSION['org_user_id']??0);$org=(int)($_SESSION['org_id']??0);
$orgAccess=$orgUser&&$org?orgQuery($pdo,"SELECT g.name,g.id,o.officer_role FROM organization_officers o JOIN organizations g ON g.id=o.organization_id JOIN users u ON u.id=o.user_id WHERE o.user_id=? AND o.organization_id=? AND g.archived_at IS NULL AND u.role IN ('student','admin') AND o.officer_role IN ('president','officer')",[$orgUser,$org])->fetch():false;
if(!$orgAccess){unset($_SESSION['org_id']);header('Location: /OneDolphins/admin/login.php');exit;}
$isPresident=$orgAccess['officer_role']==='president';
