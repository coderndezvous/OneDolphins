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

$logs = $pdo->query(
    "SELECT
        al.id,
        al.admin_id,
        al.action,
        al.entity_type,
        al.entity_id,
        al.details,
        al.created_at,
        u.first_name,
        u.last_name
     FROM audit_logs al
     LEFT JOIN users u
        ON al.admin_id = u.id
     ORDER BY al.created_at DESC, al.id DESC
     LIMIT 100"
)->fetchAll();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Audit Logs | OneDolphins</title>

    <link rel="stylesheet"
          href="../assets/css/style.css">

    <link rel="stylesheet"
          href="../assets/css/dashboard.css">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php
    $adminSidebarPage = "audit_logs.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>

    <main class="dashboard-main">

        <section class="admin-welcome">
            <h1>Administrator Audit Logs</h1>

            <p>
                Review recorded administrative
                actions in OneDolphins.
            </p>
        </section>

        <section class="admin-section">

            <div class="admin-section-heading">
                <h2>Recent Activity</h2>

                <span>
                    Latest <?= count($logs) ?> records
                </span>
            </div>

            <div class="admin-table-wrap">

                <table class="admin-table">

                    <thead>
                        <tr>
                            <th>Log ID</th>
                            <th>Administrator</th>
                            <th>Action</th>
                            <th>Record Type</th>
                            <th>Record ID</th>
                            <th>Date / Time</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($logs)): ?>

                        <tr>
                            <td colspan="6">
                                No audit records yet.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($logs as $log): ?>

                            <tr>

                                <td>
                                    <?= (int)$log["id"] ?>
                                </td>

                                <td>
                                    <?php if ($log["first_name"] !== null): ?>
                                        <?= e(
                                            $log["first_name"] . " " .
                                            $log["last_name"]
                                        ) ?>
                                    <?php else: ?>
                                        Former/Unknown Admin
                                        (ID:
                                        <?= e($log["admin_id"] ?? "N/A") ?>)
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= e($log["action"]) ?>
                                </td>

                                <td>
                                    <?= e($log["entity_type"]) ?>
                                </td>

                                <td>
                                    <?= e($log["entity_id"] ?? "—") ?>
                                </td>

                                <td>
                                    <?= e($log["created_at"]) ?>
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
