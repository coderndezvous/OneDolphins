<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/config/database.php";

$activePage = "announcements";

$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(404);
    exit("Announcement not found.");
}

$stmt = $pdo->prepare(
    "SELECT * FROM announcements
     WHERE id = :id LIMIT 1"
);

$stmt->execute(["id" => $id]);
$announcement = $stmt->fetch();

if (!$announcement) {
    http_response_code(404);
    exit("Announcement not found.");
}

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

    <title>
        <?= e($announcement["title"]) ?> | OneDolphins
    </title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=6">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <a href="announcements.php" class="back-link">
            ← Back to Announcements
        </a>

        <article class="details-card">

            <div class="details-body">

                <span class="details-category">
                    <?= e($announcement["category"]) ?>
                </span>

                <h1>
                    <?= e($announcement["title"]) ?>
                </h1>

                <p class="details-organizer">
                    Posted by <?= e($announcement["author"]) ?>
                </p>

                <p class="announcement-date">
                    <?= date(
                        "F j, Y",
                        strtotime($announcement["created_at"])
                    ) ?>
                </p>

                <hr class="details-divider">

                <div class="details-description">
                    <?= nl2br(e($announcement["content"])) ?>
                </div>

            </div>

        </article>

    </main>

</div>

</body>
</html>
