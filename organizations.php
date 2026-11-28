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

// Organization categories.
$categories = [
    "All",
    "Academic",
    "Non-Academic"
];

$category = $_GET["category"] ?? "All";

// Validate the selected category.
if (!in_array($category, $categories, true)) {
    $category = "All";
}

// Retrieve active organizations.
$sql = "SELECT o.*, (SELECT COUNT(*) FROM organization_members m WHERE m.organization_id=o.id) AS member_count, EXISTS(SELECT 1 FROM organization_members m WHERE m.organization_id=o.id AND m.user_id=:student) AS joined
        FROM organizations o
        WHERE archived_at IS NULL";

$params = ["student"=>(int)$_SESSION["user_id"]];

if ($category !== "All") {
    $sql .= " AND category = :category";

    $params["category"] = $category;
}

$sql .= " ORDER BY name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$organizations = $stmt->fetchAll();
$program=(string)orgQuery($pdo,'SELECT program FROM users WHERE id=?',[(int)$_SESSION['user_id']])->fetchColumn();
$maps=[]; foreach(orgQuery($pdo,'SELECT organization_id,program FROM organization_programs')->fetchAll() as $m) $maps[$m['organization_id']][]=$m['program'];
foreach($organizations as &$o) $o['recommendation']=orgRecommendation($program,$o,$maps[$o['id']]??[]); unset($o);
usort($organizations,static fn($a,$b)=>((int)(!empty($b['recommendation'])&&!$b['joined']) <=>(int)(!empty($a['recommendation'])&&!$a['joined'])) ?: strcasecmp($a['name'],$b['name']));

// Escape HTML output.
function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Organizations | OneDolphins</title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=8">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css?v=8">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <h1 class="page-title">Organizations</h1>

        <section class="module-banner">

            <h2>Find Your Community!</h2>

            <p>
                Explore academic and non-academic
                organizations within the university.
                Discover communities that share your
                interests and passions.
            </p>

        </section>

        <!-- Category filters -->
        <div class="filter-tabs">

            <?php foreach ($categories as $item): ?>

                <a href="organizations.php?<?= e(
                    http_build_query([
                        "category" => $item
                    ])
                ) ?>"

                   class="filter-btn
                   <?= $category === $item ? 'active' : '' ?>">

                    <?= e($item) ?>

                </a>

            <?php endforeach; ?>

        </div>

        <p>Suggested organizations appear first based on your registered program and organization program matches.</p>
        <!-- Organizations list -->
        <section class="organizations-grid">

            <?php if (empty($organizations)): ?>

                <div class="empty-state">

                    <h3>No organizations found</h3>

                    <p>
                        There are currently no organizations
                        available in this category.
                    </p>

                </div>

            <?php else: ?>

                <?php foreach ($organizations as $organization): ?>

                    <article class="organization-card">

                        <div class="organization-header">

                            <div class="organization-logo">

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

                            <div class="organization-heading">

                                <span class="organization-category">

                                    <?= e($organization["category"]) ?>

                                </span>

                                <h3>

                                    <?= e($organization["name"]) ?>

                                </h3>

                            </div>

                        </div>

                        <p class="organization-description">

                            <?= nl2br(e(
                                $organization["description"]
                            )) ?>

                        </p>

                        <p><strong><?= (int)$organization['member_count'] ?> members</strong> <?= $organization['joined'] ? ' · Joined' : '' ?></p>
                        <?php if ($organization['recommendation'] && !$organization['joined']): ?><p class="details-category">Suggested · <?= e($organization['recommendation']) ?></p><?php endif; ?>
                        <div class="organization-actions">

                            <a href="organization_details.php?id=<?= (int)$organization["id"] ?>"
                            class="event-register-btn">

                                View Organization

                            </a>

                        </div>

                        </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</div>

</body>
</html>