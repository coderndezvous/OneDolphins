<?php

require_once __DIR__ . "/auth.php";
requireAdminRole(["super_admin"]);

$totalEvents = (int) $pdo->query(
    "SELECT COUNT(*) FROM events"
)->fetchColumn();

$totalAnnouncements = (int) $pdo->query(
    "SELECT COUNT(*) FROM announcements"
)->fetchColumn();

$totalStudents = (int) $pdo->query(
    "SELECT COUNT(*) FROM users
     WHERE role = 'student'"
)->fetchColumn();

$totalRegistrations = (int) $pdo->query(
    "SELECT COUNT(*) FROM event_registrations"
)->fetchColumn();


$recentEvents = $pdo->query(
    "SELECT id, title, organizer, event_date
     FROM events
     ORDER BY created_at DESC, id DESC
     LIMIT 5"
)->fetchAll();

$recentAnnouncements = $pdo->query(
    "SELECT id, title, author, created_at
     FROM announcements
     ORDER BY created_at DESC, id DESC
     LIMIT 5"
)->fetchAll();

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

    <title>Admin Dashboard | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "dashboard.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <main class="dashboard-main">

        <header class="admin-welcome">
            <h1>
                Welcome, Admin
                <?= e($admin["first_name"]) ?>!
            </h1>

            <p>
                Manage university events,
                announcements, and student activities.
            </p>
        </header>

        <section class="admin-stat-grid">

            <div class="admin-stat-card">
                <h3>Total Events</h3>
                <p><?= $totalEvents ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Announcements</h3>
                <p><?= $totalAnnouncements ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Students</h3>
                <p><?= $totalStudents ?></p>
            </div>

            <div class="admin-stat-card">
                <h3>Event Registrations</h3>
                <p><?= $totalRegistrations ?></p>
            </div>

        </section>

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>Recent Events</h2>
            </div>

            <?php if (empty($recentEvents)): ?>

                <p>No events available.</p>

            <?php else: ?>

                <div class="admin-table-wrap">
                    <table class="admin-table">

                        <thead>
                            <tr>
                                <th>Event Name</th>
                                <th>Organizer</th>
                                <th>Event Date</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($recentEvents as $event): ?>

                            <tr>
                                <td>
                                    <?= e($event["title"]) ?>
                                </td>

                                <td>
                                    <?= e($event["organizer"]) ?>
                                </td>

                                <td>
                                    <?= date(
                                        "M d, Y",
                                        strtotime($event["event_date"])
                                    ) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>Recent Announcements</h2>
            </div>

            <?php if (empty($recentAnnouncements)): ?>

                <p>No announcements available.</p>

            <?php else: ?>

                <div class="admin-table-wrap">
                    <table class="admin-table">

                        <thead>
                            <tr>
                                <th>Title</th>
                                <th>Posted By</th>
                                <th>Date Posted</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($recentAnnouncements as $announcement): ?>

                            <tr>
                                <td>
                                    <?= e($announcement["title"]) ?>
                                </td>

                                <td>
                                    <?= e($announcement["author"]) ?>
                                </td>

                                <td>
                                    <?= date(
                                        "M d, Y",
                                        strtotime($announcement["created_at"])
                                    ) ?>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                        </tbody>
                    </table>
                </div>

            <?php endif; ?>

        </section>

    </main>

</div>

</body>
</html>