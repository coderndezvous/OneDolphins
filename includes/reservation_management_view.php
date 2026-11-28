<?php
// This template is included only by the two authenticated entry pages.
if (!isset($official, $actor, $back, $pdo)) { http_response_code(404); exit; }
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$statuses = ['all','pending','confirmed','declined','cancelled','completed'];
$status = $_GET['status'] ?? 'all';
if (!in_array($status, $statuses, true)) $status = 'all';
$rows = listManagedReservations($pdo, $actor, $official, $status);
$flash = takeReservationFlash();
$title = $official ? 'Manage Reservations' : 'Incoming Reservations';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($title) ?> | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=10">
    <link rel="stylesheet" href="/OneDolphins/assets/css/dashboard.css?v=14">
    <link rel="stylesheet" href="/OneDolphins/assets/css/reservations.css?v=1">
    <style>
        .manage-reservation-actions { display: grid; gap: 12px; width: 260px; max-width: 100%; flex-shrink: 0; }
        .manage-reservation-actions form { display: grid; gap: 8px; margin: 0; }
        .manage-reservation-actions textarea { width: 100%; box-sizing: border-box; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font: inherit; resize: vertical; }
        .manage-reservation-actions button { cursor: pointer; margin: 0; width: 100%; }
        .manage-reservation-filters { display: flex; flex-wrap: wrap; gap: 8px; margin: 18px 0; }
        .manage-reservation-filters a { display: inline-block; padding: 8px 12px; border-radius: 8px; color: #07138a; background: #eff6ff; text-decoration: none; }
        .manage-reservation-filters a.active { background: #0738e7; color: white; }
        @media (max-width: 900px) { .reservation-item { flex-direction: column; } .manage-reservation-actions { width: 100%; } }
    </style>
</head>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php if ($official): ?>
        <?php
        $adminSidebarPage = 'reservations.php';
        require __DIR__ . '/admin_sidebar.php';
        ?>
    <?php else: ?>
        <?php include __DIR__ . '/sidebar.php'; ?>
    <?php endif; ?>
    <main class="dashboard-main">
        <a class="back-link" href="<?= $official ? 'marketplace.php' : 'my_listings.php' ?>">&larr; Back to <?= $official ? 'Manage Marketplace' : 'My Listings' ?></a>
        <h1 class="page-title"><?= e($title) ?></h1>
        <section class="module-banner">
            <h2><?= $official ? 'Official Product Reservations' : 'Manage Your Sales' ?></h2>
            <p><?= $official ? 'Review reservations for university and organization merchandise.' : 'Review reservation requests for your own preloved items.' ?> Confirm requests and mark completed only after pickup and any agreed payment.</p>
        </section>
        <?php if ($flash): ?><div class="reservation-message <?= !empty($flash['error']) ? 'reservation-error' : '' ?>" role="status"><?= e($flash['message']) ?></div><?php endif; ?>
        <section class="dashboard-content">
            <h2>Reservation Requests</h2>
            <nav class="manage-reservation-filters" aria-label="Reservation status">
                <?php foreach ($statuses as $item): ?>
                    <a href="<?= e($back) ?>?status=<?= e($item) ?>" class="<?= $item === $status ? 'active' : '' ?>" <?= $item === $status ? 'aria-current="page"' : '' ?>><?= e(ucfirst($item)) ?></a>
                <?php endforeach; ?>
            </nav>
            <?php if (!$rows): ?><p>No reservations found.</p><?php endif; ?>
            <div class="reservation-list">
            <?php foreach ($rows as $r): ?>
                <article class="reservation-item">
                    <div class="reservation-info">
                        <span class="reservation-state state-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span>
                        <h3><?= e($r['product_name']) ?></h3>
                        <p>Buyer: <?= e($r['first_name'] . ' ' . $r['last_name']) ?></p>
                        <p>Reference: <?= e($r['reservation_code']) ?></p>
                        <p>Quantity: <?= (int)$r['quantity'] ?> &middot; Unit price: ₱<?= number_format((float)$r['unit_price'], 2) ?></p>
                        <p><strong>Total: ₱<?= number_format((float)$r['total_price'], 2) ?></strong></p>
                        <p>Submitted: <?= e($r['created_at']) ?></p>
                        <?php if ($r['decline_reason']): ?><p>Reason: <?= e($r['decline_reason']) ?></p><?php endif; ?>
                        <?php if ($r['completed_at']): ?><p>Completed: <?= e($r['completed_at']) ?></p><?php endif; ?>
                    </div>
                    <?php if (in_array($r['status'], ['pending','confirmed'], true)): ?>
                        <div class="manage-reservation-actions">
                            <form method="POST" onsubmit="return confirm('<?= $r['status'] === 'pending' ? 'Confirm this reservation?' : 'Has the buyer received the item and settled any agreed payment?' ?>');">
                                <input type="hidden" name="csrf_token" value="<?= e(reservationCsrf()) ?>">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <input type="hidden" name="expected_status" value="<?= e($r['status']) ?>">
                                <input type="hidden" name="action" value="<?= $r['status'] === 'pending' ? 'confirm' : 'complete' ?>">
                                <button type="submit" class="event-register-btn"><?= $r['status'] === 'pending' ? 'Confirm Reservation' : 'Mark Completed' ?></button>
                            </form>
                            <form method="POST" onsubmit="return confirm('Decline this reservation and return stock?');">
                                <input type="hidden" name="csrf_token" value="<?= e(reservationCsrf()) ?>">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <input type="hidden" name="expected_status" value="<?= e($r['status']) ?>">
                                <input type="hidden" name="action" value="decline">
                                <label for="reason-<?= (int)$r['id'] ?>">Reason (required)</label>
                                <textarea id="reason-<?= (int)$r['id'] ?>" name="decline_reason" maxlength="500" rows="2" required></textarea>
                                <button type="submit" class="reservation-cancel"><?= $r['status'] === 'pending' ? 'Decline Reservation' : 'Revoke Confirmation' ?></button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            </div>
        </section>
    </main>
</div>
</body>
</html>
