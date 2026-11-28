<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";

$activePage = "organizations";
require_once __DIR__."/includes/organization_tools.php";

// Verify student access.
$userStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = :id LIMIT 1"
);

$userStmt->execute([
    "id" => (int) $_SESSION["user_id"]
]);

if ($userStmt->fetchColumn() !== "student") {
    http_response_code(403);
    exit("Access Denied.");
}

// Validate organization ID.
$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(404);
    exit("Organization not found.");
}

// Retrieve organization information.
$stmt = $pdo->prepare(
    "SELECT * FROM organizations
     WHERE id = :id
     AND archived_at IS NULL
     LIMIT 1"
);

$stmt->execute([
    "id" => $id
]);

$organization = $stmt->fetch();

if (!$organization) {
    http_response_code(404);
    exit("Organization not found.");
}

$student=(int)$_SESSION['user_id'];
$notice=''; $error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    orgCheckCsrf();
    if (orgPost('action')!=='join') {http_response_code(400);exit('Invalid action.');}
    try {
        $pdo->beginTransaction();
        if (!orgQuery($pdo,'SELECT id FROM organizations WHERE id=? AND archived_at IS NULL FOR UPDATE',[$id])->fetchColumn()) throw new DomainException('Organization unavailable.');
        if (!orgQuery($pdo,'SELECT 1 FROM organization_members WHERE organization_id=? AND user_id=?',[$id,$student])->fetchColumn()) {
            orgQuery($pdo,'INSERT INTO organization_members (organization_id,user_id) VALUES (?,?)',[$id,$student]);
            $name=orgQuery($pdo,"SELECT CONCAT(first_name,' ',last_name) FROM users WHERE id=?",[$student])->fetchColumn();
            orgQuery($pdo,'INSERT INTO organization_notifications (organization_id,student_id,message) VALUES (?,?,?)',[$id,$student,$name.' joined your organization.']);
        }
        $pdo->commit(); header('Location: organization_details.php?id='.$id.'&joined=1');exit;
    } catch(Throwable $ex) {if($pdo->inTransaction())$pdo->rollBack();error_log('Organization join failed: '.get_class($ex));$error='Unable to join. Please try again.';}
}
$joined=(bool)orgQuery($pdo,'SELECT 1 FROM organization_members WHERE organization_id=? AND user_id=?',[$id,$student])->fetchColumn();
$count=(int)orgQuery($pdo,'SELECT COUNT(*) FROM organization_members WHERE organization_id=?',[$id])->fetchColumn();
// Escape HTML output.
function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

// Validate external URL.
$facebookUrl = $organization["facebook_url"] ?? "";

$validFacebookUrl =
    filter_var($facebookUrl, FILTER_VALIDATE_URL)
    && in_array(
        strtolower(parse_url($facebookUrl, PHP_URL_SCHEME) ?? ""),
        ["http", "https"],
        true
    );
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($organization["name"]) ?> | OneDolphins
    </title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=8">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css?v=8">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <a href="organizations.php" class="back-link">
            &larr; Back to Organizations
        </a>

        <article class="details-card">

            <div class="details-body">

                <div class="organization-profile-header">

                    <div class="organization-logo organization-profile-logo">

                        <?php if (
                            !empty($organization["logo"])
                            && preg_match(
                                '/\A[a-f0-9]{32}\.(png|jpg)\z/',
                                $organization["logo"]
                            )
                            && is_file(
                                __DIR__ . "/assets/uploads/organizations/"
                                . $organization["logo"]
                            )
                        ): ?>

                            <img
                                src="/OneDolphins/assets/uploads/organizations/<?= e($organization["logo"]) ?>"
                                alt="<?= e($organization["name"]) ?> Logo"
                                class="organization-logo-image"
                            >

                        <?php else: ?>

                            <?= e($organization["acronym"] ?: "ORG") ?>

                        <?php endif; ?>

                    </div>

                    <div>

                        <span class="details-category">

                            <?= e($organization["category"]) ?>

                        </span>

                        <h1>

                            <?= e($organization["name"]) ?>

                        </h1>

                        <?php if (!empty($organization["acronym"])): ?>

                            <p class="details-organizer">

                                <?= e($organization["acronym"]) ?>

                            </p>

                        <?php endif; ?>

                    </div>

                </div>

                <hr class="details-divider">

                <p><strong><?= $count ?> members</strong></p>
                <?php if($error): ?><div class="alert-error"><?= e($error) ?></div><?php endif; ?>
                <?php if($joined): ?><p class="alert-success">You are a member of this organization.</p><?php else: ?>
                <form method="post"><input type="hidden" name="csrf_token" value="<?= e(orgCsrf()) ?>"><input type="hidden" name="action" value="join"><button type="submit" class="event-register-btn">Join Organization</button></form>
                <?php endif; ?>
                <hr class="details-divider">
                <h2>About the Organization</h2>

                <div class="details-description">

                    <?= nl2br(e(
                        $organization["description"]
                    )) ?>

                </div>

                <hr class="details-divider">

                <h2>Contact Information</h2>

                <div class="organization-contact">

                    <?php if (!empty($organization["email"])): ?>

                        <p>

                            <strong>Email:</strong>

                            <?= e($organization["email"]) ?>

                        </p>

                    <?php endif; ?>

                    <?php if ($validFacebookUrl): ?>

                        <p>

                            <strong>Facebook:</strong>

                            <a href="<?= e($facebookUrl) ?>"
                               target="_blank"
                               rel="noopener noreferrer">

                                Visit Facebook Page

                            </a>

                        </p>

                    <?php endif; ?>

                    <?php if (
                        empty($organization["email"])
                        && !$validFacebookUrl
                    ): ?>

                        <p>No contact information available.</p>

                    <?php endif; ?>

                </div>

            </div>

        </article>

    </main>

</div>

</body>
</html>