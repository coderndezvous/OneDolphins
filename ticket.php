<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/event_ticket_email.php";

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(404);
    exit("Invalid registration.");
}

$stmt = $pdo->prepare(
    "SELECT
        er.id,
        er.ticket_code,
        er.checked_in_at,
        e.title,
        e.event_date,
        e.location,
        e.organizer,
        u.first_name,
        u.last_name,
        u.student_number
     FROM event_registrations er
     JOIN events e ON er.event_id = e.id
     JOIN users u ON er.user_id = u.id
     WHERE er.id = :id
       AND er.user_id = :user_id
     LIMIT 1"
);

$stmt->execute([
    "id" => $id,
    "user_id" => $_SESSION["user_id"]
]);

$ticket = $stmt->fetch();

if (!$ticket) {
    http_response_code(404);
    exit("Ticket not found.");
}

if (empty($ticket["ticket_code"])) {

    $newCode = strtoupper(
        bin2hex(random_bytes(16))
    );

    try {
        $update = $pdo->prepare(
            "UPDATE event_registrations
             SET ticket_code = :code
             WHERE id = :id
               AND user_id = :user_id
               AND ticket_code IS NULL"
        );

        $update->execute([
            "code" => $newCode,
            "id" => $id,
            "user_id" => $_SESSION["user_id"]
        ]);

    } catch (PDOException $ex) {
        error_log($ex->getMessage());

        http_response_code(500);
        exit("Unable to generate ticket.");
    }

    $stmt->execute([
        "id" => $id,
        "user_id" => $_SESSION["user_id"]
    ]);

    $ticket = $stmt->fetch();
}

if (!$ticket || empty($ticket["ticket_code"])) {
    http_response_code(500);
    exit("Unable to load ticket.");
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token) || ($_POST['action'] ?? '') !== 'email_ticket') {
        http_response_code(403);
        exit('Invalid request.');
    }
    if (!odTicketResendAllowed((int)$id, time())) {
        $status = 'limited';
    } else {
        $status = odSendEventTicket($pdo, (int)$id, (int)$_SESSION['user_id']) ? 'sent' : 'failed';
    }
    $_SESSION['event_ticket_resend_flash'][$id] = $status;
    header('Location: ticket.php?id=' . (int)$id);
    exit;
}
$resendStatus = $_SESSION['event_ticket_resend_flash'][$id] ?? null;
unset($_SESSION['event_ticket_resend_flash'][$id]);
header("Cache-Control: no-store, private");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Event Ticket | OneDolphins</title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $activePage = "my_events";
    include __DIR__ . "/includes/sidebar.php";
    ?>

    <main class="dashboard-main">

        <a href="my_events.php" class="back-link">
            ← Back to My Events
        </a>

        <section class="student-ticket">

            <div class="ticket-header">
                <h2>OneDolphins</h2>
                <p>Official Event Registration Ticket</p>
            </div>

            <div class="ticket-content">

                <h1><?= e($ticket["title"]) ?></h1>

                <p>
                    Organized by
                    <?= e($ticket["organizer"]) ?>
                </p>

                <div class="ticket-details">

                    <p>
                        <strong>Student:</strong>
                        <?= e(
                            $ticket["first_name"] . " " .
                            $ticket["last_name"]
                        ) ?>
                    </p>

                    <p>
                        <strong>Student Number:</strong>
                        <?= e($ticket["student_number"]) ?>
                    </p>

                    <p>
                        <strong>Date:</strong>
                        <?= date(
                            "F j, Y",
                            strtotime($ticket["event_date"])
                        ) ?>
                    </p>

                    <p>
                        <strong>Time:</strong>
                        <?= date(
                            "g:i A",
                            strtotime($ticket["event_date"])
                        ) ?>
                    </p>

                    <p>
                        <strong>Location:</strong>
                        <?= e($ticket["location"]) ?>
                    </p>

                </div>

                
                <div class="ticket-code-section">

                    <h3>Your Event QR Ticket</h3>

                    <p>
                        Present this QR code during
                        event registration check-in.
                    </p>

                    <!-- QR CODE APPEARS HERE -->
                    <div id="ticket-qrcode"></div>

                    <p>Your Ticket Code</p>

                    <strong class="ticket-code">
                        <?= e($ticket["ticket_code"]) ?>
                    </strong>

                </div>


                <?php if ($ticket["checked_in_at"]): ?>

                    <div class="alert-success">
                        Attendance Confirmed

                        <p>
                            Checked in:
                            <?= e($ticket["checked_in_at"]) ?>
                        </p>
                    </div>

                <?php else: ?>

                    <div class="ticket-pending">
                        Registered — Not Yet Checked In
                    </div>

                <?php endif; ?>

                <?php if ($resendStatus === 'sent'): ?>
                    <div class="alert-success" role="status">Your ticket was sent to your registered email address.</div>
                <?php elseif ($resendStatus === 'failed'): ?>
                    <div class="alert-error" role="alert">Unable to send the ticket email. Your ticket is still valid. Please try again later.</div>
                <?php elseif ($resendStatus === 'limited'): ?>
                    <div class="alert-error" role="alert">Please wait before requesting another ticket email (one per minute, up to five manual requests per hour).</div>
                <?php endif; ?>
                <form method="POST" action="ticket.php?id=<?= (int)$id ?>">
                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_token']) ?>">
                    <button type="submit" name="action" value="email_ticket" class="event-register-btn">Email My Ticket</button>
                </form>
                <p class="ticket-instructions">
                    Present this ticket code to an
                    authorized event administrator
                    during check-in.
                </p>

            </div>

        </section>

    </main>

</div>

<!-- QR CODE GENERATOR -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {

    const ticketCode = <?= json_encode(
        $ticket["ticket_code"],
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ) ?>;

    const qrContainer =
        document.getElementById("ticket-qrcode");

    if (qrContainer && typeof QRCode !== "undefined") {

        new QRCode(qrContainer, {
            text: ticketCode,
            width: 220,
            height: 220,
            colorDark: "#07138a",
            colorLight: "#ffffff",
            correctLevel: QRCode.CorrectLevel.H
        });

    } else if (qrContainer) {
        qrContainer.textContent =
            "QR library unavailable. Use your ticket code.";
    }

});
</script>

</body>
</html>