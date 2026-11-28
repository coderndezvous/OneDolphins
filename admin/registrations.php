<?php
require_once __DIR__ . "/auth.php";
requireAdminRole(["super_admin"]);

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

$eventId = null;
$error = "";

if (isset($_GET["event_id"]) &&
    $_GET["event_id"] !== "") {

    $eventId = filter_var(
        $_GET["event_id"],
        FILTER_VALIDATE_INT
    );

    if (!$eventId || $eventId < 1) {
        $error = "Please select a valid event.";
        $eventId = null;
    }
}

$events = $pdo->query(
    "SELECT id, title, event_date
     FROM events
     ORDER BY event_date DESC, id DESC"
)->fetchAll();

$selectedEvent = null;

if ($eventId !== null) {

    foreach ($events as $event) {
        if ((int)$event["id"] === $eventId) {
            $selectedEvent = $event;
            break;
        }
    }

    if (!$selectedEvent) {
        $error = "The selected event was not found.";
        $eventId = null;
    }
}

$totalRegistrations = (int) $pdo->query(
    "SELECT COUNT(*) FROM event_registrations"
)->fetchColumn();

$totalStudents = (int) $pdo->query(
    "SELECT COUNT(DISTINCT user_id)
     FROM event_registrations"
)->fetchColumn();

$sql = "SELECT
            er.id AS registration_id,
            er.registered_at,
            u.student_number,
            u.first_name,
            u.last_name,
            u.email,
            u.program,
            u.year_level,
            e.title AS event_title,
            e.event_date
        FROM event_registrations er
        INNER JOIN users u
            ON er.user_id = u.id
        INNER JOIN events e
            ON er.event_id = e.id";

$params = [];

if ($eventId !== null) {
    $sql .= " WHERE e.id = :event_id";
    $params["event_id"] = $eventId;
}

$sql .= " ORDER BY er.registered_at DESC,
                 er.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$registrations = $stmt->fetchAll();

$visibleCount = count($registrations);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Registered Students | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "registrations.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <!-- MAIN CONTENT -->
    <main class="dashboard-main">

        <section class="admin-welcome">
            <h1>Registered Students</h1>

            <p>
                View students registered for
                university and organization events.
            </p>
        </section>

        <!-- SUMMARY CARDS -->
        <section class="registrations-stats">

            <div class="admin-stat-card">
                <h3>Total Event Registrations</h3>
                <p><?= $totalRegistrations ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Unique Registered Students</h3>
                <p><?= $totalStudents ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>
                    <?= $selectedEvent
                        ? "Selected Event Registrations"
                        : "Currently Displayed Records" ?>
                </h3>
                <p><?= $visibleCount ?></p>
            </div>

        </section>

        <!-- EVENT FILTER -->
        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>Filter by Event</h2>
            </div>

            <?php if ($error !== ""): ?>
                <div class="alert-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="GET"
                  action="registrations.php"
                  class="registration-filter">

                <div class="form-group">
                    <label for="event_id">
                        Select Event
                    </label>

                    <select name="event_id" id="event_id">

                        <option value="">
                            All Events
                        </option>

                        <?php foreach ($events as $event): ?>

                            <option
                                value="<?= (int)$event["id"] ?>"
                                <?= $eventId === (int)$event["id"]
                                    ? "selected" : "" ?>>

                                <?= e($event["title"]) ?>
                                -
                                <?= date(
                                    "M d, Y",
                                    strtotime($event["event_date"])
                                ) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>
                </div>

                <button type="submit"
                        class="admin-primary-btn">
                    Apply Filter
                </button>

                <a href="registrations.php"
                   class="admin-secondary-btn">
                    Reset
                </a>

            </form>

        </section>

        <!-- REGISTRATION TABLE -->
        <section class="admin-section">

            <div class="admin-section-heading">

                <h2>
                    <?= $selectedEvent
                        ? e($selectedEvent["title"])
                        : "All Event Registrations" ?>
                </h2>

                <span>
                    <?= $visibleCount ?> registrations
                </span>

            </div>

            <div class="admin-table-wrap">

                <table class="admin-table">

                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Student Number</th>
                            <th>Student Name</th>
                            <th>Program</th>
                            <th>Year Level</th>
                            <th>Event</th>
                            <th>Date Registered</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($registrations)): ?>

                        <tr>
                            <td colspan="7"
                                class="registration-empty">
                                No student registrations found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach (
                            $registrations as $index => $row
                        ): ?>

                            <tr>
                                <td><?= $index + 1 ?></td>

                                <td>
                                    <?= e($row["student_number"]) ?>
                                </td>

                                <td>
                                    <?= e(
                                        $row["first_name"] . " " .
                                        $row["last_name"]
                                    ) ?>
                                </td>

                                <td>
                                    <?= e($row["program"]) ?>
                                </td>

                                <td>
                                    <?= (int)$row["year_level"] ?>
                                </td>

                                <td>
                                    <?= e($row["event_title"]) ?>
                                </td>

                                <td>
                                    <?= date(
                                        "M d, Y g:i A",
                                        strtotime($row["registered_at"])
                                    ) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>
