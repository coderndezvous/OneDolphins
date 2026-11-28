
<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/notifications.php";
require_once __DIR__ . "/includes/event_ticket_email.php";

$activePage = "events";

$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(404);
    exit("Event not found.");
}

$stmt = $pdo->prepare(
    "SELECT * FROM events WHERE id = :id LIMIT 1"
);
$stmt->execute(["id" => $id]);
$event = $stmt->fetch();

if (!$event) {
    http_response_code(404);
    exit("Event not found.");
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$error = "";
$ticketEmailStatus = $_SESSION["event_ticket_flash"][$id] ?? null;
unset($_SESSION["event_ticket_flash"][$id]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (!is_string($token) ||
        !hash_equals($_SESSION["csrf_token"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    
    if ($event["archived_at"] !== null) {

        $error = "Registration is unavailable because this event has been archived.";

    } elseif (strtotime($event["event_date"]) <= time()) {

        $error = "Registration is closed for this event.";

    } else {

try {
    $pdo->beginTransaction();

    // Save the student's event registration.
    $stmt = $pdo->prepare(
        "INSERT INTO event_registrations
         (event_id, user_id, ticket_code)
         VALUES (:event_id, :user_id, :ticket_code)"
    );

    $stmt->execute([
        "event_id" => $id,
        "user_id" => $_SESSION["user_id"],
        "ticket_code" => strtoupper(bin2hex(random_bytes(16)))
    ]);
    $registrationId = (int)$pdo->lastInsertId();

    // Create a notification after registration.
    createNotification(
        $pdo,
        (int)$_SESSION["user_id"],
        "Event Registration Confirmed",
        "You successfully registered for: " . $event["title"],
        "event_registration",
        "/OneDolphins/my_events.php"
    );

    // Save both changes together.
    $pdo->commit();


} catch (PDOException $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e->getCode() === "23000") {
        $error = "You are already registered for this event.";
    } else {
        error_log($e->getMessage());
        $error = "Unable to register. Please try again.";
    }

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log($e->getMessage());
    $error = "Unable to register. Please try again.";
}

        // SMTP is intentionally outside the registration transaction and its catch blocks.
        if ($error === "" && isset($registrationId)) {
            $sent = odSendEventTicket($pdo, $registrationId, (int)$_SESSION["user_id"]);
            $_SESSION["event_ticket_flash"][$id] = $sent ? "sent" : "failed";
            if ($sent) {
                $_SESSION["event_ticket_resend"]["last"][$registrationId] = time();
            }
            header("Location: event_details.php?id=$id&registered=1");
            exit;
        }
    }
}

$stmt = $pdo->prepare(
    "SELECT id FROM event_registrations
     WHERE event_id = :event_id
     AND user_id = :user_id
     LIMIT 1"
);

$stmt->execute([
    "event_id" => $id,
    "user_id" => $_SESSION["user_id"]
]);

$registration = $stmt->fetch();
$isRegistered = (bool)$registration;
$isUpcoming = strtotime($event["event_date"]) > time();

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
    <title><?= e($event["title"]) ?> | OneDolphins</title>
    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=6">
</head>
<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <a href="events.php" class="back-link">
            ← Back to Events
        </a>

        <article class="details-card">

            <?php if (!empty($event["image"])): ?>
                <img class="details-image"
                     src="/OneDolphins/<?= e($event["image"]) ?>"
                     alt="<?= e($event["title"]) ?>">
            <?php endif; ?>

            <div class="details-body">

                <span class="details-category">
                    <?= e($event["category"]) ?> Event
                </span>

                <h1><?= e($event["title"]) ?></h1>

                <p class="details-organizer">
                    Organized by <?= e($event["organizer"]) ?>
                </p>

                <div class="details-meta">
                    <p>
                        📅
                        <?= date(
                            "F j, Y",
                            strtotime($event["event_date"])
                        ) ?>
                    </p>

                    <p>
                        🕘
                        <?= date(
                            "g:i A",
                            strtotime($event["event_date"])
                        ) ?>
                    </p>

                    <p>📍 <?= e($event["location"]) ?></p>
                </div>

                <h2>About This Event</h2>

                <p class="details-description">
                    <?= nl2br(e($event["description"])) ?>
                </p>

                <?php if ($error !== ""): ?>
                    <div class="alert-error">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                
                <?php if ($event["archived_at"] !== null): ?>

                    <div class="alert-error">
                        This event has been archived.
                        New registrations are unavailable.
                    </div>

                <?php elseif ($isRegistered): ?>


                    <div class="alert-success">
                        You are registered for this event.
                        <?php if ($ticketEmailStatus === "sent"): ?>
                            Your ticket was sent to your registered email address.
                        <?php endif; ?>
                    </div>
                    <?php if ($ticketEmailStatus === "failed"): ?>
                        <div class="alert-error">Your registration is saved, but the ticket email could not be sent. Open your ticket to try again.</div>
                    <?php endif; ?>
                    <a class="event-register-btn" href="ticket.php?id=<?= (int)$registration['id'] ?>">View My Ticket</a>

                <?php elseif (!$isUpcoming): ?>

                    <div class="alert-error">
                        This event has already ended.
                    </div>

                <?php else: ?>

                    <form method="POST"
                          action="event_details.php?id=<?= $id ?>">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION["csrf_token"]) ?>">

                        <button class="event-register-btn"
                                type="submit">
                            Register Now
                        </button>

                    </form>

                <?php endif; ?>

            </div>
        </article>

    </main>

</div>

</body>
</html>
