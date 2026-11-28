<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";


$activePage = "announcements";

$category = $_GET["category"] ?? "All";

$categories = [
    "All",
    "PCU",
    "Computer Society",
    "USG",
    "AWS",
    "Organization"
];

if (!in_array($category, $categories, true)) {
    $category = "All";
}

if ($category === "All") {

    $stmt = $pdo->query(
        "SELECT * FROM announcements
         ORDER BY created_at DESC"
    );

} else {

    $stmt = $pdo->prepare(
        "SELECT * FROM announcements
         WHERE category = :category
         ORDER BY created_at DESC"
    );

    $stmt->execute([
        "category" => $category
    ]);
}

$announcements = $stmt->fetchAll();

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

    <title>Announcements | OneDolphins</title>

    <link rel="stylesheet"
      href="/OneDolphins/assets/css/style.css?v=7">
    <link rel="stylesheet"
      href="/OneDolphins/assets/css/dashboard.css?v=7">
</head>
<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <h1 class="page-title">Announcements</h1>

        <section class="module-banner">
            <h2>News Flash!</h2>
            <p>
                Stay updated with the latest news from
                the university and student organizations.
            </p>
        </section>

        <div class="filter-tabs">

            <?php foreach ($categories as $item): ?>

                <a
                    href="announcements.php?<?= e(
                        http_build_query(["category" => $item])
                    ) ?>"
                    class="filter-btn
                    <?= $category === $item ? 'active' : '' ?>">

                    <?= e($item) ?>

                </a>

            <?php endforeach; ?>

        </div>

        <section class="announcements-list">

            <?php if (empty($announcements)): ?>

                <div class="empty-state">
                    <h3>No announcements found</h3>
                    <p>
                        No announcements are currently
                        available in this category.
                    </p>
                </div>

            <?php else: ?>

                <?php foreach ($announcements as $announcement): ?>

                    <article class="announcement-card">

                        <p class="announcement-author">
                            <?= e($announcement["author"]) ?>
                        </p>

                        <h3>
                            <?= e($announcement["title"]) ?>
                        </h3>

                        <p class="announcement-date">
                            <?= date(
                                "F j, Y",
                                strtotime($announcement["created_at"])
                            ) ?>
                        </p>

                        <p class="announcement-preview">
                            <?= e(
                                mb_strimwidth(
                                    $announcement["content"],
                                    0,
                                    180,
                                    "..."
                                )
                            ) ?>
                        </p>

                        <a class="read-more"
                           href="announcement_details.php?id=<?= (int) $announcement["id"] ?>">
                            Read All →
                        </a>

                    </article>

                <?php endforeach; ?>

            <?php endif; ?>

        </section>

    </main>

</div>

</body>
</html>
