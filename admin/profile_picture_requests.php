<?php
require_once __DIR__ . '/auth.php';
requireAdminRole(['super_admin']);
require_once __DIR__ . '/../includes/profile_picture_requests.php';
header('Cache-Control: no-store, private');
if (empty($_SESSION['profile_review_csrf'])) { $_SESSION['profile_review_csrf'] = bin2hex(random_bytes(32)); }
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
$notice = $_SESSION['picture_review_notice'] ?? '';
unset($_SESSION['picture_review_notice']);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? null;
    if (!is_string($csrf) || !hash_equals($_SESSION['profile_review_csrf'], $csrf)) { http_response_code(403); exit('Invalid request token.'); }
    $id = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $token = $_POST['request_token'] ?? null;
    $decision = $_POST['decision'] ?? null;
    $reason = $_POST['decline_reason'] ?? '';
    try {
        if (!$id || !is_string($token) || !is_string($decision) || !is_string($reason)) { throw new DomainException('Invalid review request.'); }
        if ($decision === 'approve' && ($_POST['photo_checked'] ?? '') !== '1') { throw new DomainException('Confirm that you reviewed the submitted photo before approval.'); }
        reviewProfilePictureRequest($pdo, (int)$admin['id'], $id, $token, $decision, trim($reason));
        $_SESSION['picture_review_notice'] = $decision === 'approve' ? 'Profile picture approved. The student has been notified.' : 'Profile picture declined. The student has been notified.';
        header('Location: profile_picture_requests.php'); exit;
    } catch (DomainException $ex) { $error = $ex->getMessage(); }
    catch (Throwable $ex) { error_log($ex->getMessage()); $error = 'Unable to complete the review. Please try again.'; }
}
$filter = $_GET['status'] ?? 'pending';
if (!in_array($filter, ['pending','approved','declined'], true)) { $filter = 'pending'; }
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>1000000]]) ?: 1;
$statusCounts = ['pending' => 0, 'approved' => 0, 'declined' => 0];
foreach ($pdo->query("SELECT r.status, COUNT(*) AS total FROM profile_picture_requests r JOIN users u ON u.id = r.student_id AND u.role = 'student' GROUP BY r.status")->fetchAll(PDO::FETCH_ASSOC) as $stat) {
    if (isset($statusCounts[$stat['status']])) { $statusCounts[$stat['status']] = (int)$stat['total']; }
}
$count = $statusCounts[$filter];
$pages = max(1, (int)ceil($count/24)); $page = min($page, $pages); $offset = ($page-1)*24;
$q = $pdo->prepare("SELECT r.*, u.first_name, u.last_name, u.student_number, u.program, u.email,
    a.first_name AS reviewer_first, a.last_name AS reviewer_last
    FROM profile_picture_requests r JOIN users u ON u.id = r.student_id AND u.role = 'student'
    LEFT JOIN users a ON a.id = r.reviewed_by WHERE r.status = ? ORDER BY r.submitted_at DESC, r.student_id DESC LIMIT 24 OFFSET $offset");
$q->execute([$filter]); $requests = $q->fetchAll(PDO::FETCH_ASSOC);
$adminSidebarPage = 'profile_picture_requests.php';
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Profile Picture Requests | OneDolphins</title>
<link rel="stylesheet" href="/OneDolphins/assets/css/style.css"><link rel="stylesheet" href="/OneDolphins/assets/css/dashboard.css">
<link rel="stylesheet" href="/OneDolphins/assets/css/profile-picture-approval.css?v=1">
<link rel="stylesheet" href="/OneDolphins/assets/css/admin-picture-review.css?v=20261204"></head>
<body class="dashboard-page"><div class="dashboard-layout">
<?php require __DIR__ . '/../includes/admin_sidebar.php'; ?>
<main class="dashboard-main od-review-page">
<header class="admin-welcome"><h1>Profile Picture Requests</h1><p>Review student photos before they appear on the Student Portal.</p></header>
<div class="od-review-summary" aria-label="Request totals">
<?php foreach (['pending'=>'Awaiting review','approved'=>'Approved pictures','declined'=>'Declined pictures'] as $key => $label): ?>
<a class="od-review-stat od-review-stat-<?= e($key) ?>" href="?status=<?= e($key) ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>>
<span class="od-review-stat-label"><?= e($label) ?></span><strong><?= $statusCounts[$key] ?></strong>
<span class="od-review-stat-hint"><?= e(['pending'=>'Needs administrator action','approved'=>'Verified by an administrator','declined'=>'Returned to the student'][$key]) ?></span>
</a><?php endforeach; ?>
</div>
<section class="admin-section od-review-panel">
<div class="od-review-heading"><div><h2>Photo verification</h2><p>Review submitted photos against university requirements. Only approved photos replace the current picture.</p></div><span class="od-review-role">Super Admin review</span></div>
<?php if ($notice): ?><div class="alert-success" role="status"><?= e($notice) ?></div><?php endif; ?>
<?php if ($error): ?><div class="alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<nav class="od-picture-review-tabs" aria-label="Request status">
<?php foreach (['pending'=>'Pending','approved'=>'Approved','declined'=>'Declined'] as $key => $label): ?>
<a href="?status=<?= e($key) ?>"<?= $filter === $key ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span><?= $statusCounts[$key] ?></span></a>
<?php endforeach; ?></nav>
<div class="od-review-list-heading"><h3><?= e(ucfirst($filter)) ?> requests</h3><span><?= $count ?> <?= $count === 1 ? 'request' : 'requests' ?></span></div>
<?php if (!$requests): ?>
<div class="od-review-empty">
<div class="od-review-empty-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m3 17 5-5 4 4 3-3 6 6"/></svg></div>
<h3><?= e(['pending'=>'You’re all caught up','approved'=>'No approved pictures yet','declined'=>'No declined pictures yet'][$filter]) ?></h3>
<p><?= e(['pending'=>'New student photo submissions will appear here for verification.','approved'=>'Approved profile picture requests will be listed here.','declined'=>'Declined profile picture requests will be listed here.'][$filter]) ?></p>
</div>
<?php else: ?>
<div class="od-picture-review-grid">
<?php foreach ($requests as $r): ?>
<article class="od-picture-review-card">
<div class="od-review-card-header"><div><h3><?= e($r['first_name'].' '.$r['last_name']) ?></h3><p><?= e($r['student_number']) ?> &middot; <?= e($r['program']) ?></p></div><span class="od-review-badge od-review-badge-<?= e($filter) ?>"><?= e(ucfirst($filter)) ?></span></div>
<dl class="od-review-details"><div><dt>Email</dt><dd><?= e($r['email']) ?></dd></div><div><dt>Submitted</dt><dd><?= e($r['submitted_at']) ?></dd></div></dl>
<?php if ($filter === 'pending'): ?>
<figure class="od-review-photo"><img class="od-picture-preview" src="/OneDolphins/admin/profile_picture_preview.php?student_id=<?= (int)$r['student_id'] ?>&amp;token=<?= e($r['request_token']) ?>" alt="Submitted profile picture for review"><figcaption>Submitted photo &middot; private review</figcaption></figure>
<div class="od-review-actions">
<form method="POST">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION['profile_review_csrf']) ?>"><input type="hidden" name="student_id" value="<?= (int)$r['student_id'] ?>"><input type="hidden" name="request_token" value="<?= e($r['request_token']) ?>"><input type="hidden" name="decision" value="approve">
<label class="od-picture-review-check"><input type="checkbox" name="photo_checked" value="1" required> I have reviewed the submitted photo.</label>
<button class="admin-primary-btn" type="submit">Approve Picture</button>
</form>
<form method="POST" class="od-review-decline">
<input type="hidden" name="csrf_token" value="<?= e($_SESSION['profile_review_csrf']) ?>"><input type="hidden" name="student_id" value="<?= (int)$r['student_id'] ?>"><input type="hidden" name="request_token" value="<?= e($r['request_token']) ?>"><input type="hidden" name="decision" value="decline">
<label for="reason-<?= (int)$r['student_id'] ?>">Decline reason</label>
<textarea id="reason-<?= (int)$r['student_id'] ?>" name="decline_reason" rows="2" maxlength="500" placeholder="Explain what the student needs to change." required></textarea>
<button type="submit" class="admin-delete-btn">Decline Picture</button>
</form></div>
<?php else: ?>
<dl class="od-review-details od-review-history"><div><dt>Reviewed</dt><dd><?= e($r['reviewed_at']) ?></dd></div><div><dt>Reviewed by</dt><dd><?= e(trim(($r['reviewer_first'] ?? '').' '.($r['reviewer_last'] ?? '')) ?: 'Unavailable') ?></dd></div>
<?php if ($filter === 'declined'): ?><div><dt>Reason</dt><dd><?= e($r['decline_reason']) ?></dd></div><?php endif; ?></dl>
<?php endif; ?>
</article><?php endforeach; ?>
</div><?php endif; ?>
<?php if ($pages > 1): ?><nav class="od-picture-review-tabs" aria-label="Pagination"><?php if ($page>1): ?><a href="?status=<?= e($filter) ?>&amp;page=<?= $page-1 ?>">Previous</a><?php endif; ?><span>Page <?= $page ?> of <?= $pages ?></span><?php if ($page<$pages): ?><a href="?status=<?= e($filter) ?>&amp;page=<?= $page+1 ?>">Next</a><?php endif; ?></nav><?php endif; ?>
<p class="profile-note od-review-footnote">This screen retains the latest request per student. Review decisions are also recorded in Audit Logs.</p>
</section></main></div></body></html>
