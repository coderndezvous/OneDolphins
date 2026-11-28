<?php
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../includes/audit.php";
require_once __DIR__ . "/../includes/notifications.php";

requireAdminRole(["super_admin", "announcement_admin"]);

if (empty($_SESSION["admin_csrf"])) {
    $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$errors = [];
$editing = false;

$announcement = [
    "id" => "",
    "title" => "",
    "author" => "",
    "category" => "PCU",
    "content" => ""
];

if ($_SERVER["REQUEST_METHOD"] === "GET"
    && isset($_GET["edit"])) {

    $id = filter_var(
        $_GET["edit"],
        FILTER_VALIDATE_INT
    );

    if (!$id || $id < 1) {
        http_response_code(404);
        exit("Invalid announcement ID.");
    }

    $stmt = $pdo->prepare(
        "SELECT * FROM announcements
         WHERE id = :id" . ($adminRole === "super_admin" ? "" : " AND organization_id IS NULL") . " LIMIT 1"
    );

    $stmt->execute(["id" => $id]);
    $record = $stmt->fetch();

    if (!$record) {
        http_response_code(404);
        exit("Announcement not found.");
    }

    $announcement = $record;
    $editing = true;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["admin_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "delete") {

        $id = filter_var(
            $_POST["id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$id || $id < 1) {
            $errors[] = "Invalid announcement ID.";
        } else {

            try {
                
$pdo->beginTransaction();

$lookup = $pdo->prepare(
    "SELECT title FROM announcements WHERE id = :id" . ($adminRole === "super_admin" ? "" : " AND organization_id IS NULL") . ""
);

$lookup->execute(["id" => $id]);
$deletedAnnouncement = $lookup->fetch();

if (!$deletedAnnouncement) {

    $pdo->rollBack();
    $errors[] = "Announcement not found.";

} else {

    $stmt = $pdo->prepare(
        "DELETE FROM announcements WHERE id = :id" . ($adminRole === "super_admin" ? "" : " AND organization_id IS NULL") . ""
    );

    $stmt->execute(["id" => $id]);

    writeAudit(
        $pdo,
        (int)$admin["id"],
        "announcement.delete",
        "announcement",
        (int)$id,
        [
            "title" => $deletedAnnouncement["title"]
        ]
    );

    $pdo->commit();

    header(
        "Location: announcements.php?notice=deleted"
    );
    exit;
}


            
} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($ex->getMessage());

    $errors[] = "Could not delete the announcement.";
}

        }

    } elseif ($action === "save") {

        $id = filter_var(
            $_POST["id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $editing = !empty($_POST["id"]);

        $announcement = [
            "id" => $_POST["id"] ?? "",
            "title" => trim($_POST["title"] ?? ""),
            "author" => trim($_POST["author"] ?? ""),
            "category" => $_POST["category"] ?? "",
            "content" => trim($_POST["content"] ?? "")
        ];

        if ($editing && (!$id || $id < 1)) {
            $errors[] = "Invalid announcement ID.";
        }

        if ($announcement["title"] === "" ||
            $announcement["author"] === "" ||
            $announcement["content"] === "") {
            $errors[] = "Please complete all required fields.";
        }

        if (!in_array(
            $announcement["category"],
            ($adminRole === "super_admin" ? ["PCU", "Computer Society", "USG", "AWS", "Organization"] : ["PCU", "Computer Society", "USG", "AWS"]),
            true
        )) {
            $errors[] = "Invalid announcement category.";
        }

        foreach ([
            "title" => 200,
            "author" => 150,
            "category" => 100
        ] as $field => $limit) {

            if (mb_strlen($announcement[$field]) > $limit) {
                $errors[] = "$field is too long.";
            }
        }

        if (empty($errors)) {

            $data = [
                "title" => $announcement["title"],
                "author" => $announcement["author"],
                "category" => $announcement["category"],
                "content" => $announcement["content"]
            ];

            try {
                if ($editing) {

                    $data["id"] = $id;

                    $sql = "UPDATE announcements SET
                            title = :title,
                            author = :author,
                            category = :category,
                            content = :content
                            WHERE id = :id" . ($adminRole === "super_admin" ? "" : " AND organization_id IS NULL") . "";

                } else {

                    $sql = "INSERT INTO announcements
                            (title, author, category, content)
                            VALUES
                            (:title, :author, :category, :content)";
                }

                
$pdo->beginTransaction();
if ($editing) {
    $scope = $pdo->prepare("SELECT id FROM announcements WHERE id=:id" . ($adminRole === 'super_admin' ? '' : ' AND organization_id IS NULL') . ' FOR UPDATE');
    $scope->execute(['id'=>$id]);
    if (!$scope->fetchColumn()) throw new RuntimeException('Announcement not found or access denied.');
}
$stmt = $pdo->prepare($sql);
$stmt->execute($data);


if ($editing) {

    $announcementId = (int)$id;
    $auditAction = "announcement.update";

} else {

    $announcementId = (int)$pdo->lastInsertId();
    $auditAction = "announcement.create";
}

// Keep administrator audit logging.
writeAudit(
    $pdo,
    (int)$admin["id"],
    $auditAction,
    "announcement",
    $announcementId,
    [
        "title" => $announcement["title"],
        "category" => $announcement["category"]
    ]
);

// Notify students only when a NEW
// announcement is published.
if (!$editing) {

    notifyStudentsAboutAnnouncement(
        $pdo,
        $announcementId,
        $announcement["title"],
        $announcement["category"]
    );
}

// Save announcement, audit log,
// and notifications together.
$pdo->commit();


header(
    "Location: announcements.php?notice=saved"
);
exit;


            
} catch (Throwable $ex) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($ex->getMessage());

    $errors[] = "Could not save the announcement.";
}

        }

    } else {
        http_response_code(400);
        $errors[] = "Invalid form action.";
    }
}

$announcements = $pdo->query(
    "SELECT * FROM announcements" . ($adminRole === "super_admin" ? "" : " WHERE organization_id IS NULL") . "
     ORDER BY created_at DESC, id DESC"
)->fetchAll();

$notice = $_GET["notice"] ?? "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Announcements | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "announcements.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <!-- MAIN CONTENT -->

    <main class="dashboard-main">

        <section class="admin-welcome">
            <h1>Manage Announcements</h1>

            <p>
                Publish and manage university
                announcements and organization news.
            </p>
        </section>

        <?php if ($notice === "saved"): ?>
            <div class="alert-success">
                Announcement saved successfully.
            </div>
        <?php elseif ($notice === "deleted"): ?>
            <div class="alert-success">
                Announcement deleted successfully.
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- ADD / EDIT ANNOUNCEMENT -->

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>
                    <?= $editing
                        ? "Edit Announcement"
                        : "Create Announcement" ?>
                </h2>
            </div>

            <form method="POST" class="admin-form">

                <input type="hidden"
                       name="action"
                       value="save">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["admin_csrf"]) ?>">

                <input type="hidden"
                       name="id"
                       value="<?= e($announcement["id"]) ?>">

                <div class="form-group">
                    <label>Announcement Title *</label>

                    <input type="text"
                           name="title"
                           maxlength="200"
                           value="<?= e($announcement["title"]) ?>"
                           required>
                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label>Posted By *</label>

                        <input type="text"
                               name="author"
                               maxlength="150"
                               value="<?= e($announcement["author"]) ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label>Category *</label>

                        <select name="category" required>

                            <?php foreach ([
                                "PCU",
                                "Computer Society",
                                "USG",
                                "AWS"
                            ] + ($adminRole === "super_admin" ? [4=>"Organization"] : []) as $category): ?>

                                <option value="<?= e($category) ?>"
                                    <?= $announcement["category"] === $category
                                        ? "selected" : "" ?>>
                                    <?= e($category) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                </div>

                <div class="form-group">

                    <label>Announcement Content *</label>

                    <textarea name="content"
                              rows="8"
                              required><?= e($announcement["content"]) ?></textarea>

                </div>

                <div class="admin-form-actions">

                    <button type="submit"
                            class="admin-primary-btn">
                        <?= $editing
                            ? "Update Announcement"
                            : "Publish Announcement" ?>
                    </button>

                    <?php if ($editing): ?>
                        <a href="announcements.php"
                           class="admin-secondary-btn">
                            Cancel
                        </a>
                    <?php endif; ?>

                </div>

            </form>

        </section>

        <!-- ANNOUNCEMENT LIST -->

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>All Announcements</h2>

                <span>
                    <?= count($announcements) ?> records
                </span>
            </div>

            <div class="admin-table-wrap">

                <table class="admin-table">

                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Author</th>
                            <th>Category</th>
                            <th>Date Posted</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($announcements as $row): ?>

                        <tr>

                            <td><?= e($row["title"]) ?></td>

                            <td><?= e($row["author"]) ?></td>

                            <td><?= e($row["category"]) ?></td>

                            <td>
                                <?= date(
                                    "M d, Y",
                                    strtotime($row["created_at"])
                                ) ?>
                            </td>

                            <td>
                                <div class="admin-actions">

                                    <a class="admin-edit-btn"
                                       href="announcements.php?edit=<?= (int)$row["id"] ?>">
                                        Edit
                                    </a>

                                    <form method="POST"
                                          onsubmit="return confirm('Delete this announcement?');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= e($_SESSION["admin_csrf"]) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="delete">

                                        <input type="hidden"
                                               name="id"
                                               value="<?= (int)$row["id"] ?>">

                                        <button type="submit"
                                                class="admin-delete-btn">
                                            Delete
                                        </button>
                                    </form>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($announcements)): ?>
                        <tr>
                            <td colspan="5">
                                No announcements available.
                            </td>
                        </tr>
                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>
