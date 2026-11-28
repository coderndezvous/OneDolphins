<?php
require_once __DIR__ . "/auth.php";
requireAdminRole(["super_admin"]);

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

$events = $pdo->query(
    "SELECT id, title, event_date
     FROM events
     ORDER BY event_date DESC, id DESC"
)->fetchAll();

$eventId = null;
$selectedEvent = null;
$error = "";

if (isset($_GET["event_id"]) && $_GET["event_id"] !== "") {
    $eventId = filter_var(
        $_GET["event_id"],
        FILTER_VALIDATE_INT
    );

    if (!$eventId || $eventId < 1) {
        $error = "Invalid event selection.";
        $eventId = null;
    } else {
        foreach ($events as $event) {
            if ((int)$event["id"] === $eventId) {
                $selectedEvent = $event;
                break;
            }
        }

        if (!$selectedEvent) {
            $error = "Selected event not found.";
            $eventId = null;
        }
    }
}

$where = "";
$params = [];

if ($eventId !== null) {
    $where = " WHERE er.event_id = :event_id";
    $params["event_id"] = $eventId;
}

$statsSql = "
    SELECT
        COUNT(*) AS total_registered,
        COALESCE(
            SUM(CASE
                WHEN er.checked_in_at IS NOT NULL THEN 1
                ELSE 0
            END), 0
        ) AS total_attended
    FROM event_registrations er
    $where
";

$statsStmt = $pdo->prepare($statsSql);
$statsStmt->execute($params);

$stats = $statsStmt->fetch();

$totalRegistered = (int)$stats["total_registered"];
$totalAttended = (int)$stats["total_attended"];

$totalNotCheckedIn = $totalRegistered - $totalAttended;

$attendanceRate = $totalRegistered > 0
    ? round(($totalAttended / $totalRegistered) * 100, 1)
    : 0;

$sql = "
    SELECT
        er.id AS registration_id,
        er.registered_at,
        er.checked_in_at,
        u.student_number,
        u.first_name,
        u.last_name,
        u.program,
        u.year_level,
        e.title AS event_title,
        e.event_date
    FROM event_registrations er
    INNER JOIN users u
        ON er.user_id = u.id
    INNER JOIN events e
        ON er.event_id = e.id
    $where
    ORDER BY e.event_date DESC,
             u.last_name ASC,
             u.first_name ASC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$records = $stmt->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Attendance Reports | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "attendance_reports.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <!-- MAIN CONTENT -->
    <main class="dashboard-main">

        <section class="admin-welcome">
            <h1>Attendance Reports</h1>
            <p>
                Review event registrations,
                check-ins, and attendance statistics.
            </p>
        </section>

        <!-- EVENT FILTER -->
        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>Select Event</h2>
            </div>

            <?php if ($error !== ""): ?>
                <div class="alert-error">
                    <?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="GET"
                  action="attendance_reports.php"
                  class="registration-filter">

                <div class="form-group">

                    <label for="event_id">Event</label>

                    <select id="event_id" name="event_id">

                        <option value="">All Events</option>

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

                <a href="attendance_reports.php"
                   class="admin-secondary-btn">
                    Reset
                </a>

                <div class="attendance-export-actions">

                    <a href="export_attendance.php?event_id=<?= (int)($eventId ?? 0) ?>"
                    class="admin-primary-btn">

                        Export Attendance CSV

                    </a>

                </div>

            </form>

        </section>

        <section class="attendance-report-stats">

            <div class="admin-stat-card">
                <h3>Total Registered</h3>
                <p><?= $totalRegistered ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Attended</h3>
                <p><?= $totalAttended ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Not Checked In</h3>
                <p><?= $totalNotCheckedIn ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Attendance Rate</h3>
                <p><?= $attendanceRate ?>%</p>
            </div>

        </section>

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>Attendance Overview</h2>
            </div>

            <div class="attendance-progress">
                <div class="attendance-progress-fill"
                     style="width: <?= $attendanceRate ?>%;">
                </div>
            </div>

            <p class="attendance-progress-label">
                <?= $totalAttended ?> of
                <?= $totalRegistered ?>
                registrations checked in
            </p>

        </section>

        <section class="admin-section">

            <div class="admin-section-heading">

                <h2>
                    <?= $selectedEvent
                        ? e($selectedEvent["title"])
                        : "All Event Attendance Records" ?>
                </h2>

                <span>
                    <?= count($records) ?> records
                </span>

            </div>

            <div class="admin-table-wrap">

                <table class="admin-table">

                    <thead>
                        <tr>
                            <th>Student Number</th>
                            <th>Student Name</th>
                            <th>Program</th>
                            <th>Event</th>
                            <th>Registered On</th>
                            <th>Check-In Time</th>
                            <th>Status</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($records)): ?>

                        <tr>
                            <td colspan="7"
                                class="registration-empty">
                                No attendance records found.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($records as $row): ?>

                            <?php
                            $attended =
                                $row["checked_in_at"] !== null;
                            ?>

                            <tr>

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
                                    <?= e($row["event_title"]) ?>
                                </td>

                                <td>
                                    <?= date(
                                        "M d, Y",
                                        strtotime($row["registered_at"])
                                    ) ?>
                                </td>

                                <td>
                                    <?= $attended
                                        ? e(date(
                                            "M d, Y g:i A",
                                            strtotime($row["checked_in_at"])
                                        ))
                                        : "—" ?>
                                </td>

                                <td>
                                    <span class="attendance-status
                                        <?= $attended
                                            ? 'attendance-present'
                                            : 'attendance-pending' ?>">

                                        <?= $attended
                                            ? "Attended"
                                            : "Not Checked In" ?>

                                    </span>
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
