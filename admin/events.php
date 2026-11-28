<?php
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../includes/audit.php";
require_once __DIR__ . "/../includes/notifications.php";

requireAdminRole(["super_admin"]);
require_once __DIR__ . "/../includes/event_images.php";

if (empty($_SESSION["admin_csrf"])) {
    $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

$errors = [];
$editing = false;

$event = [
    "id" => "",
    "title" => "",
    "organizer" => "",
    "category" => "University",
    "event_type" => "",
    "description" => "",
    "event_date" => "",
    "location" => "",
    "image" => ""
];

if ($_SERVER["REQUEST_METHOD"] === "GET"
    && isset($_GET["edit"])) {

    $id = filter_var($_GET["edit"], FILTER_VALIDATE_INT);

    if (!$id || $id < 1) {
        http_response_code(404);
        exit("Invalid event ID.");
    }

    $stmt = $pdo->prepare(
        "SELECT * FROM events WHERE id = :id"
    );
    $stmt->execute(["id" => $id]);

    $record = $stmt->fetch();

    if (!$record) {
        http_response_code(404);
        exit("Event not found.");
    }

    $event = $record;
    $editing = true;

    $event["event_date"] = date(
        "Y-m-d\TH:i",
        strtotime($record["event_date"])
    );
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["admin_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    $action = $_POST["action"] ?? "";

    
if ($action === "archive") {

    $id = filter_var(
        $_POST["id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$id || $id < 1) {

        $errors[] = "Invalid event ID.";

    } else {

        try {

            $pdo->beginTransaction();

            // Lock the event before archiving.
            $lookup = $pdo->prepare(
                "SELECT id, title, archived_at
                 FROM events
                 WHERE id = :id
                 FOR UPDATE"
            );

            $lookup->execute([
                "id" => $id
            ]);

            $targetEvent = $lookup->fetch(
                PDO::FETCH_ASSOC
            );

            if (!$targetEvent) {
                throw new RuntimeException(
                    "Event not found."
                );
            }

            if ($targetEvent["archived_at"] !== null) {
                throw new RuntimeException(
                    "This event is already archived."
                );
            }

            // Archive instead of deleting.
            $stmt = $pdo->prepare(
                "UPDATE events
                 SET archived_at = NOW()
                 WHERE id = :id
                   AND archived_at IS NULL"
            );

            $stmt->execute([
                "id" => $id
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException(
                    "Unable to archive the event."
                );
            }

            // Record the action in Audit Logs.
            writeAudit(
                $pdo,
                (int)$admin["id"],
                "event.archive",
                "event",
                $id,
                [
                    "title" => $targetEvent["title"]
                ]
            );

            $pdo->commit();

            header(
                "Location: events.php?notice=archived"
            );
            exit;

        } catch (Throwable $ex) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            error_log($ex->getMessage());

            $errors[] =
                "Unable to archive the event.";
        }
    }

} elseif ($action === "save") {

        $id = filter_var(
            $_POST["id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $editing = !empty($_POST["id"]);

        $event = [
            "id" => $_POST["id"] ?? "",
            "title" => trim($_POST["title"] ?? ""),
            "organizer" => trim($_POST["organizer"] ?? ""),
            "category" => $_POST["category"] ?? "",
            "event_type" => trim($_POST["event_type"] ?? ""),
            "description" => trim($_POST["description"] ?? ""),
            "event_date" => $_POST["event_date"] ?? "",
            "location" => trim($_POST["location"] ?? ""),
            "image" => ""
        ];

        if ($editing && (!$id || $id < 1)) {
            $errors[] = "Invalid event ID.";
        }

        if ($event["title"] === "" ||
            $event["organizer"] === "" ||
            $event["description"] === "" ||
            $event["location"] === "" ||
            $event["event_date"] === "") {
            $errors[] = "Please fill out all required fields.";
        }

        if (!in_array(
            $event["category"],
            ["University", "Organization"],
            true
        )) {
            $errors[] = "Invalid event category.";
        }

        foreach ([
            "title" => 200,
            "organizer" => 150,
            "event_type" => 100,
            "location" => 255,
            "image" => 255
        ] as $field => $limit) {
            if (mb_strlen($event[$field]) > $limit) {
                $errors[] = "$field is too long.";
            }
        }

        $date = DateTimeImmutable::createFromFormat(
            "!Y-m-d\TH:i",
            $event["event_date"]
        );

        $dateErrors = DateTimeImmutable::getLastErrors();

        if (!$date ||
            ($dateErrors !== false &&
             ($dateErrors["warning_count"] > 0 ||
              $dateErrors["error_count"] > 0)) ||
            $date->format("Y-m-d\TH:i") !== $event["event_date"]) {
            $errors[] = "Invalid event date and time.";
        }

        if (empty($errors)) {

            $data = [
                "title" => $event["title"],
                "organizer" => $event["organizer"],
                "category" => $event["category"],
                "event_type" => $event["event_type"] ?: null,
                "description" => $event["description"],
                "event_date" => $date->format("Y-m-d H:i:s"),
                "location" => $event["location"],
                "image" => $event["image"] ?: null
            ];

            $newImage = null;
            try {
                if ($editing) {

                    $data["id"] = $id;

                    $sql = "UPDATE events SET
                            title = :title,
                            organizer = :organizer,
                            category = :category,
                            event_type = :event_type,
                            description = :description,
                            event_date = :event_date,
                            location = :location,
                            image = :image
                            WHERE id = :id";

                } else {

                    $sql = "INSERT INTO events
                            (title, organizer, category,
                             event_type, description,
                             event_date, location, image)
                            VALUES
                            (:title, :organizer, :category,
                             :event_type, :description,
                             :event_date, :location, :image)";
                }

                
                        
                            $pdo->beginTransaction();

                            $changedFields = [];

                            if ($editing) {

                                $oldStmt = $pdo->prepare(
                                    "SELECT
                                        title,
                                        event_date,
                                        location, image
                                    FROM events
                                    WHERE id = :id
                                    FOR UPDATE"
                                );

                                $oldStmt->execute([
                                    "id" => $id
                                ]);

                                $oldEvent = $oldStmt->fetch(
                                    PDO::FETCH_ASSOC
                                );

                                if (!$oldEvent) {
                                    throw new RuntimeException(
                                        "Event not found."
                                    );
                                }

                                // Check for a title change.
                                if (
                                    $oldEvent["title"] !==
                                    $data["title"]
                                ) {
                                    $changedFields[] = "event title";
                                }

                                // Check for a date or time change.
                                if (
                                    $oldEvent["event_date"] !==
                                    $data["event_date"]
                                ) {
                                    $changedFields[] = "date/time";
                                }

                                // Check for a location change.
                                if (
                                    $oldEvent["location"] !==
                                    $data["location"]
                                ) {
                                    $changedFields[] = "location";
                                }
                            }

                            // Keep the current image unless a replacement is uploaded.
                            $newImage = storeEventImage();
                            $data["image"] = $newImage ? "assets/uploads/events/" . $newImage : ($editing ? $oldEvent["image"] : null);
                            // Save the event using your existing query.
                            $stmt = $pdo->prepare($sql);
                            $stmt->execute($data);


                    if ($editing) {
                        $eventId = (int)$id;
                        $auditAction = "event.update";
                    } else {
                        $eventId = (int)$pdo->lastInsertId();
                        $auditAction = "event.create";
                    }

                    
                writeAudit(
                    $pdo,
                    (int)$admin["id"],
                    $auditAction,
                    "event",
                    $eventId,
                    [
                        "title" => $event["title"],
                        "category" => $event["category"],
                        "changed_fields" => $changedFields
                    ]
                );

                // Notify registered students only when
                // an existing event has important changes.
                if ($editing && !empty($changedFields)) {

                    notifyRegisteredStudentsAboutEventUpdate(
                        $pdo,
                        $eventId,
                        $event["title"],
                        $changedFields
                    );
                }

                if (!$editing) {
                    notifyStudentsAboutNewEvent($pdo, $eventId, $event["title"]);
                }

                // Commit event changes, audit log,
                // and notifications together.
                $pdo->commit();

            header("Location: events.php?notice=saved");
            exit;

            } catch (Throwable $ex) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                error_log($ex->getMessage());

                removeNewEventImage($newImage);
                $errors[] = $ex instanceof DomainException ? $ex->getMessage() : "Could not save the event.";
            }
        }

    } else {
        http_response_code(400);
        $errors[] = "Invalid form action.";
    }
}

$events = $pdo->query(
    "SELECT * FROM events
     ORDER BY event_date DESC, id DESC"
)->fetchAll();

$notice = $_GET["notice"] ?? "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Manage Events | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "events.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <main class="dashboard-main">

        <section class="admin-welcome">
            <h1>Manage Events</h1>
            <p>
                Create, update, and manage
                university and organization events.
            </p>
        </section>

        
        <?php if ($notice === "saved"): ?>

            <div class="alert-success">
                Event saved successfully.
            </div>

        <?php elseif ($notice === "archived"): ?>

            <div class="alert-success">
                Event archived successfully.
                Registrations and attendance records were preserved.
            </div>

        <?php endif; ?>


        <?php if (!empty($errors)): ?>
            <div class="alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>
                    <?= $editing ? "Edit Event" : "Add New Event" ?>
                </h2>
            </div>

            <form method="POST" class="admin-form" enctype="multipart/form-data">

                <input type="hidden" name="action" value="save">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= e($_SESSION["admin_csrf"]) ?>">

                <input type="hidden"
                       name="id"
                       value="<?= e($event["id"]) ?>">

                <div class="form-row">

                    <div class="form-group">
                        <label>Event Title *</label>
                        <input type="text" name="title"
                               maxlength="200"
                               value="<?= e($event["title"]) ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label>Organizer *</label>
                        <input type="text" name="organizer"
                               maxlength="150"
                               value="<?= e($event["organizer"]) ?>"
                               required>
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label>Category *</label>
                        <select name="category" required>

                            <option value="University"
                                <?= $event["category"] === "University"
                                    ? "selected" : "" ?>>
                                University
                            </option>

                            <option value="Organization"
                                <?= $event["category"] === "Organization"
                                    ? "selected" : "" ?>>
                                Organization
                            </option>

                        </select>
                    </div>

                    <div class="form-group">
                        <label>Event Type</label>
                        <input type="text"
                               name="event_type"
                               maxlength="100"
                               placeholder="Academic / Non-Academic"
                               value="<?= e($event["event_type"]) ?>">
                    </div>

                </div>

                <div class="form-row">

                    <div class="form-group">
                        <label>Date and Time *</label>
                        <input type="datetime-local"
                               name="event_date"
                               value="<?= e($event["event_date"]) ?>"
                               required>
                    </div>

                    <div class="form-group">
                        <label>Location *</label>
                        <input type="text" name="location"
                               maxlength="255"
                               value="<?= e($event["location"]) ?>"
                               required>
                    </div>

                </div>

                <div class="form-group">
                    <label>Event Photo</label>
                    <input type="file" name="image" accept="image/jpeg,image/png">
                    <small>Choose a JPG or PNG photo, up to 2 MB and 2048 × 2048 pixels. Leave blank to keep an existing image.</small>
                    <?php if (!empty($event["image"])): ?>
                    <img src="/OneDolphins/<?= e($event["image"]) ?>" alt="Current event photo" style="display:block;max-width:200px;max-height:120px;object-fit:contain;margin-top:10px">
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label>Event Description *</label>
                    <textarea name="description"
                              rows="5"
                              required><?= e($event["description"]) ?></textarea>
                </div>

                <div class="admin-form-actions">

                    <button type="submit"
                            class="admin-primary-btn">
                        <?= $editing
                            ? "Update Event"
                            : "Add Event" ?>
                    </button>

                    <?php if ($editing): ?>
                        <a href="events.php"
                           class="admin-secondary-btn">
                            Cancel
                        </a>
                    <?php endif; ?>

                </div>

            </form>

        </section>

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>All Events</h2>
                <span><?= count($events) ?> records</span>
            </div>

            <div class="admin-table-wrap">

                <table class="admin-table">

                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Category</th>
                            <th>Date</th>
                            <th>Location</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($events as $row): ?>

                        <tr>
                            <td><?= e($row["title"]) ?></td>

                            <td><?= e($row["category"]) ?></td>

                            <td>
                                <?= date(
                                    "M d, Y g:i A",
                                    strtotime($row["event_date"])
                                ) ?>
                            </td>

                            <td><?= e($row["location"]) ?></td>

                            <td>
                                <div class="admin-actions">

                                    <a class="admin-edit-btn"
                                       href="events.php?edit=<?= (int)$row["id"] ?>">
                                        Edit
                                    </a>

                                    <form method="POST"
                                          onsubmit="return confirm('Archive this event? Existing registrations and attendance records will be preserved.');">

                                        <input type="hidden"
                                               name="csrf_token"
                                               value="<?= e($_SESSION["admin_csrf"]) ?>">

                                        <input type="hidden"
                                               name="action"
                                               value="archive">

                                        <input type="hidden"
                                               name="id"
                                               value="<?= (int)$row["id"] ?>">

                                        <button type="submit"
                                                class="admin-delete-btn">
                                            Archive
                                        </button>
                                    </form>

                                </div>
                            </td>
                        </tr>

                    <?php endforeach; ?>

                    <?php if (empty($events)): ?>
                        <tr>
                            <td colspan="5">
                                No events available.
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
