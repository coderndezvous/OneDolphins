
<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";

$activePage = "my_events";

function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}

$stmt = $pdo->prepare(
    "SELECT
        er.id AS registration_id,
        e.id,
        e.title,
        e.organizer,
        e.category,
        e.event_date,   
        e.location,
        e.image,
        e.archived_at,
        er.registered_at
     FROM event_registrations er
     INNER JOIN events e
        ON er.event_id = e.id
     WHERE er.user_id = :user_id
     ORDER BY e.event_date ASC"
);

$stmt->execute([
    "user_id" => $_SESSION["user_id"]
]);

$myEvents = $stmt->fetchAll();

$totalRegistered = count($myEvents);

$upcomingCount = 0;

foreach ($myEvents as $event) {

    if (
        $event["archived_at"] === null &&
        strtotime($event["event_date"]) >= time()
    ) {
        $upcomingCount++;
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Events | OneDolphins</title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <h1 class="page-title">My Registered Events</h1>

        <section class="module-banner">
            <h2>My Events</h2>
            <p>
                View the university and organization
                events you've registered for.
            </p>
        </section>

        <section class="my-events-stats">

            <div class="admin-stat-card">
                <h3>Total Registered Events</h3>
                <p><?= $totalRegistered ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Upcoming Events</h3>
                <p><?= $upcomingCount ?></p>
            </div>

        </section>

        <section class="my-events-list">

            <?php if (empty($myEvents)): ?>

                <div class="empty-state">
                    <h3>No Registered Events Yet</h3>

                    <p>
                        You haven't registered for any
                        university events yet.
                    </p>

                    <a href="events.php"
                       class="event-register-btn">
                        Browse Events
                    </a>
                </div>

            <?php else: ?>

                <?php foreach ($myEvents as $event): ?>

                    
                    <?php
                    $isArchived = $event["archived_at"] !== null;

                    $isUpcoming =
                        !$isArchived &&
                        strtotime($event["event_date"]) >= time();
                    ?>

                    <article class="my-event-card">

                        <div class="my-event-content">

                            <div class="my-event-heading">

                                <h2><?= e($event["title"]) ?></h2>

                                
                                <?php if ($isArchived): ?>

                                    <span class="event-archived-label">
                                        Archived
                                    </span>

                                <?php else: ?>

                                    <span class="my-event-status
                                        <?= $isUpcoming
                                            ? 'status-upcoming'
                                            : 'status-completed' ?>">

                                        <?= $isUpcoming
                                            ? "Upcoming"
                                            : "Completed" ?>

                                    </span>

                                <?php endif; ?>


                            </div>

                            <p class="my-event-organizer">
                                Organized by
                                <?= e($event["organizer"]) ?>
                            </p>

                            <div class="my-event-information">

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

                                <p>
                                    📍 <?= e($event["location"]) ?>
                                </p>

                                <p>
                                    Registered on:
                                    <?= date(
                                        "F j, Y",
                                        strtotime($event["registered_at"])
                                    ) ?>
                                </p>

                            </div>

                            <a href="event_details.php?id=<?= (int)$event["id"] ?>"
                               class="event-register-btn">
                                View Event Details
                            </a>

                            
                            <a href="ticket.php?id=<?= (int)$event["registration_id"] ?>"
                            class="event-register-btn">
                                View Ticket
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