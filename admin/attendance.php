<?php
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../includes/notifications.php";

requireAdminRole([
    "super_admin",
    "event_admin"
]);

require_once __DIR__ . "/../includes/audit.php";

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["attendance_csrf"])) {
    $_SESSION["attendance_csrf"] = bin2hex(random_bytes(32));
}

$errors = [];
$message = "";
$preview = null;
$ticketCode = "";
$eventId = null;

if ($adminRole === "super_admin") {

    $events = $pdo->query(
        "SELECT id, title, event_date
         FROM events
         WHERE archived_at IS NULL
         ORDER BY event_date DESC, id DESC"
    )->fetchAll();

} else {

        $stmt = $pdo->prepare(
            "SELECT
                e.id,
                e.title,
                e.event_date
            FROM events e
            INNER JOIN event_admin_assignments a
                ON a.event_id = e.id
            WHERE a.admin_id = :admin_id
            AND e.archived_at IS NULL
            ORDER BY e.event_date DESC, e.id DESC"
        );

    $stmt->execute([
        "admin_id" => $admin["id"]
    ]);

    $events = $stmt->fetchAll();
}


$rawEventId = $_POST["event_id"]
    ?? $_GET["event_id"]
    ?? "";

if ($rawEventId !== "") {
    $eventId = filter_var(
        $rawEventId,
        FILTER_VALIDATE_INT
    );

    if (!$eventId || $eventId < 1) {
        $errors[] = "Invalid event selection.";
        $eventId = null;
    }
}

$selectedEvent = null;

if ($eventId !== null) {
    foreach ($events as $event) {
        if ((int)$event["id"] === $eventId) {
            $selectedEvent = $event;
            break;
        }
    }

    if (!$selectedEvent) {
        $errors[] = "Selected event not found.";
        $eventId = null;
    }
}


if (
    $selectedEvent &&
    !canManageEvent(
        $pdo,
        (int)$admin["id"],
        $adminRole,
        (int)$selectedEvent["id"]
    )
) {
    http_response_code(403);
    exit("Access denied for this event.");
}


if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["attendance_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    $action = $_POST["action"] ?? "";

    $ticketCode = strtoupper(
        trim((string)($_POST["ticket_code"] ?? ""))
    );

    if (!$selectedEvent) {
        $errors[] = "Select an event first.";
    }

    if (!preg_match('/^[A-F0-9]{32}$/', $ticketCode)) {
        $errors[] = "Invalid ticket code format.";
    }

    if (empty($errors)) {

        $find = $pdo->prepare(
    "SELECT
        er.id AS registration_id,
        er.checked_in_at,
        u.first_name,
        u.last_name,
        u.student_number,
        u.program,
        e.title AS event_title,
        e.event_date,
        CASE
            WHEN NOW() BETWEEN
                DATE_SUB(e.event_date, INTERVAL 1 HOUR)
                AND
                DATE_ADD(e.event_date, INTERVAL 6 HOUR)
            THEN 1 ELSE 0
        END AS window_open
     FROM event_registrations er
     JOIN users u ON er.user_id = u.id
     JOIN events e ON er.event_id = e.id
     WHERE er.ticket_code = :code
       AND er.event_id = :event_id
       AND e.archived_at IS NULL
     LIMIT 1"
);

        $find->execute([
            "code" => $ticketCode,
            "event_id" => $eventId
        ]);

        $record = $find->fetch();

        if (!$record) {
            $errors[] =
                "Ticket not found for the selected event.";
        } elseif ($record["checked_in_at"] !== null) {
            $errors[] =
                "This ticket has already been checked in.";
        } elseif ((int)$record["window_open"] !== 1) {
            $errors[] =
                "Check-in is closed for this event.";
        } elseif ($action === "preview") {

            $preview = $record;

        } elseif ($action === "confirm") {

            // Require the administrator to confirm
            // the specific registration just previewed.
            $previewedId = filter_var(
                $_POST["registration_id"] ?? null,
                FILTER_VALIDATE_INT
            );

            $approved = ($_POST["identity_confirmed"] ?? "")
                === "yes";

            if (!$previewedId ||
                $previewedId !==
                    (int)$record["registration_id"] ||
                !$approved) {

                $errors[] =
                    "Review and confirm the student's identity.";

            } else {

                
                $update = $pdo->prepare(
                    "UPDATE event_registrations er
                    JOIN events e
                        ON er.event_id = e.id
                    SET
                        er.checked_in_at = NOW(),
                        er.checked_in_by = :admin_id
                    WHERE er.id = :registration_id
                    AND er.event_id = :event_id
                    AND er.ticket_code = :code
                    AND er.checked_in_at IS NULL
                    AND e.archived_at IS NULL
                    AND NOW() BETWEEN
                        DATE_SUB(e.event_date, INTERVAL 1 HOUR)
                        AND
                        DATE_ADD(e.event_date, INTERVAL 6 HOUR)
                    AND (
                        :is_super_admin = 1
                        OR EXISTS (
                            SELECT 1
                            FROM event_admin_assignments a
                            INNER JOIN admin_roles ar
                                ON ar.user_id = a.admin_id
                            INNER JOIN users au
                                ON au.id = a.admin_id
                            WHERE a.event_id = er.event_id
                                AND a.admin_id = :permission_admin_id
                                AND ar.role = 'event_admin'
                                AND au.role = 'admin'
                        )
                    )"
                );


                
                try {
                    $pdo->beginTransaction();

                    
                        $update->execute([
                            "admin_id" => $admin["id"],
                            "registration_id" => $previewedId,
                            "event_id" => $eventId,
                            "code" => $ticketCode,
                            "is_super_admin" =>
                                $adminRole === "super_admin" ? 1 : 0,
                            "permission_admin_id" => $admin["id"]
                        ]);

                    if ($update->rowCount() !== 1) {
                        $pdo->rollBack();

                        $errors[] =
                            "Check-in was not completed. " .
                            "Refresh and verify the ticket.";

                    } else {

                        writeAudit(
                            $pdo,
                            (int)$admin["id"],
                            "attendance.check_in",
                            "event_registration",
                            (int)$previewedId,
                            [
                                "event_id" => (int)$eventId,
                                "registration_id" => (int)$previewedId
                            ]
                        );

                        // Get the student who successfully checked in.
                        $recipientStmt = $pdo->prepare(
                            "SELECT
                                er.user_id,
                                e.title AS event_title
                            FROM event_registrations er
                            JOIN events e
                                ON e.id = er.event_id
                            WHERE er.id = :registration_id
                            LIMIT 1"
                        );

                        $recipientStmt->execute([
                            "registration_id" => $previewedId
                        ]);

                        $recipient = $recipientStmt->fetch(PDO::FETCH_ASSOC);

                        if (!$recipient) {
                            throw new RuntimeException(
                                "Attendance registration not found."
                            );
                        }

                        // Create the attendance notification.
                        createNotification(
                            $pdo,
                            (int)$recipient["user_id"],
                            "Attendance Confirmed",
                            "Your attendance for " .
                                $recipient["event_title"] .
                                " has been recorded.",
                            "attendance_confirmed",
                            "/OneDolphins/my_events.php"
                        );

                        // Save attendance, audit log, and notification.
                        $pdo->commit();

                        $message =
                            "Attendance recorded successfully.";

                        $ticketCode = "";
                    }

                } catch (Throwable $ex) {

                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }

                    error_log($ex->getMessage());

                    $errors[] =
                        "Unable to record attendance. Please try again.";
                }
            }

        } else {
            $errors[] = "Invalid form action.";
        }
    }
}

// Recent check-ins for the selected event.
$recent = [];

if ($selectedEvent) {

    $recentStmt = $pdo->prepare(
        "SELECT
            u.student_number,
            u.first_name,
            u.last_name,
            e.title AS event_title,
            er.checked_in_at
         FROM event_registrations er
         JOIN users u ON er.user_id = u.id
         JOIN events e ON er.event_id = e.id
         WHERE er.event_id = :event_id
           AND er.checked_in_at IS NOT NULL
         ORDER BY er.checked_in_at DESC
         LIMIT 20"
    );

    $recentStmt->execute([
        "event_id" => $eventId
    ]);

    $recent = $recentStmt->fetchAll();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Attendance Monitoring | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "attendance.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <main class="dashboard-main">

        <section class="admin-welcome">
            <h1>Event Attendance Check-In</h1>

            <p>
                Select an event, scan a QR ticket,
                and verify the student before check-in.
            </p>
        </section>

        <?php if ($message !== ""): ?>
            <div class="alert-success">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- EVENT SELECTION -->

        <section class="admin-section">

            <h2>Select Event</h2>

            <form method="GET"
                  action="attendance.php"
                  class="registration-filter">

                <div class="form-group">

                    <label for="event_id">
                        Event Being Monitored
                    </label>

                    <select
                        id="event_id"
                        name="event_id"
                        required>

                        <option value="">
                            -- Select Event --
                        </option>

                        <?php foreach ($events as $event): ?>

                            <option
                                value="<?= (int)$event["id"] ?>"
                                <?= $eventId === (int)$event["id"]
                                    ? "selected" : "" ?>>

                                <?= e($event["title"]) ?>
                                -
                                <?= e($event["event_date"]) ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <button type="submit"
                        class="admin-primary-btn">
                    Select Event
                </button>

            </form>

        </section>

        <?php if ($selectedEvent): ?>

            <!-- QR SCANNER -->

            <section class="admin-section">

                <h2>2. Scan or Enter Ticket</h2>

                <p>
                    Selected event:
                    <strong>
                        <?= e($selectedEvent["title"]) ?>
                    </strong>
                </p>

                <div class="qr-scanner-section">

                    <h3>Scan Student QR Ticket</h3>

                    <p>
                        Use your camera or upload a
                        QR-code image to read the ticket.
                    </p>

                    <div id="qr-reader"></div>

                    <p id="scan-result"
                       role="status"
                       aria-live="polite">
                        Waiting for QR code...
                    </p>

                </div>

                <form method="POST" class="admin-form">

                    <input type="hidden"
                           name="action"
                           value="preview">

                    <input type="hidden"
                           name="event_id"
                           value="<?= (int)$eventId ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(
                               $_SESSION["attendance_csrf"]
                           ) ?>">

                    <div class="form-group">

                        <label for="ticket_code">
                            Ticket Code
                        </label>

                        <input
                            type="text"
                            id="ticket_code"
                            name="ticket_code"
                            maxlength="32"
                            pattern="[A-Fa-f0-9]{32}"
                            value="<?= e($ticketCode) ?>"
                            autocomplete="off"
                            required>

                    </div>

                    <button type="submit"
                            class="admin-primary-btn">
                        Find and Verify Ticket
                    </button>

                </form>

            </section>

        <?php endif; ?>

        <!-- STUDENT CONFIRMATION -->

        <?php if ($preview): ?>

            <section class="admin-section">

                <h2>3. Verify Student Identity</h2>

                <div class="checkin-preview">

                    <p>
                        <strong>Student:</strong>
                        <?= e(
                            $preview["first_name"] . " " .
                            $preview["last_name"]
                        ) ?>
                    </p>

                    <p>
                        <strong>Student Number:</strong>
                        <?= e($preview["student_number"]) ?>
                    </p>

                    <p>
                        <strong>Program:</strong>
                        <?= e($preview["program"]) ?>
                    </p>

                    <p>
                        <strong>Event:</strong>
                        <?= e($preview["event_title"]) ?>
                    </p>

                </div>

                <form method="POST" class="admin-form">

                    <input type="hidden"
                           name="action"
                           value="confirm">

                    <input type="hidden"
                           name="event_id"
                           value="<?= (int)$eventId ?>">

                    <input type="hidden"
                           name="registration_id"
                           value="<?= (int)$preview["registration_id"] ?>">

                    <input type="hidden"
                           name="ticket_code"
                           value="<?= e($ticketCode) ?>">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= e(
                               $_SESSION["attendance_csrf"]
                           ) ?>">

                    <label class="checkin-confirm-label">
                        <input
                            type="checkbox"
                            name="identity_confirmed"
                            value="yes"
                            required>

                        I have verified that this ticket
                        belongs to the student presenting it.
                    </label>

                    <button type="submit"
                            class="admin-primary-btn">
                        Confirm Student Attendance
                    </button>

                </form>

            </section>

        <?php endif; ?>

        <!-- RECENT CHECK-INS -->

        <?php if ($selectedEvent): ?>

            <section class="admin-section">

                <h2>Recent Check-Ins</h2>

                <div class="admin-table-wrap">

                    <table class="admin-table">

                        <thead>
                            <tr>
                                <th>Student Number</th>
                                <th>Student Name</th>
                                <th>Event</th>
                                <th>Checked In</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (empty($recent)): ?>

                            <tr>
                                <td colspan="4">
                                    No check-ins for this event.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($recent as $row): ?>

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
                                        <?= e($row["event_title"]) ?>
                                    </td>

                                    <td>
                                        <?= e($row["checked_in_at"]) ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                        </tbody>
                    </table>

                </div>

            </section>

        <?php endif; ?>

    </main>

</div>

<!-- QR scanner: optional locally installed copy, otherwise pinned CDN -->
<?php if (is_file(__DIR__.'/../assets/js/html5-qrcode.min.js')): ?>
<script src="/OneDolphins/assets/js/html5-qrcode.min.js"></script>
<?php else: ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html5-qrcode/2.3.8/html5-qrcode.min.js"></script>
<?php endif; ?>
<script src="/OneDolphins/assets/js/event-qr-scanner.js?v=2"></script>

</body>
</html>
