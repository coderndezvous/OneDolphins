<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reservations.php';
require_once __DIR__ . '/includes/notifications.php';
$buyer = reservationStudentId($pdo);
$activePage = 'myreservations';
$tab = ($_GET['tab'] ?? '') === 'orders' ? 'orders' : 'reservations';
function e($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyReservationCsrf();
    $id = reservationPositiveInt($_POST['id'] ?? null);
    if (!$id || ($_POST['action'] ?? '') !== 'cancel') { http_response_code(400); exit('Invalid request.'); }
    try {
        $pdo->beginTransaction();
        // Find the product using an ownership-filtered lookup, then lock product before reservation.
        $stmt = $pdo->prepare('SELECT product_id FROM marketplace_reservations WHERE id = :id AND buyer_id = :buyer');
        $stmt->execute(['id' => $id, 'buyer' => $buyer]);
        $productId = $stmt->fetchColumn();
        if (!$productId) { $pdo->rollBack(); http_response_code(404); exit('Reservation not found.'); }
        $stmt = $pdo->prepare('SELECT id FROM marketplace_products WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $productId]);
        if (!$stmt->fetchColumn()) { throw new DomainException('Product not found.'); }
        $stmt = $pdo->prepare('SELECT * FROM marketplace_reservations WHERE id = :id AND buyer_id = :buyer FOR UPDATE');
        $stmt->execute(['id' => $id, 'buyer' => $buyer]);
        $reservation = $stmt->fetch();
        if (!$reservation || $reservation['status'] !== 'pending') { throw new DomainException('Only pending reservations can be cancelled here.'); }
        $stmt = $pdo->prepare("UPDATE marketplace_reservations SET status = 'cancelled', cancelled_at = NOW() WHERE id = :id AND status = 'pending'");
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() !== 1) { throw new DomainException('Reservation status has changed.'); }
        $stmt = $pdo->prepare('UPDATE marketplace_products SET quantity = quantity + :qty WHERE id = :id');
        $stmt->execute(['qty' => $reservation['quantity'], 'id' => $productId]);
        createNotification($pdo, $buyer, 'Reservation Cancelled', 'Your reservation for ' . $reservation['product_name'] . ' was cancelled.', 'reservation_cancelled', '/OneDolphins/my_reservations.php');
        $pdo->commit();
        reservationRedirect('my_reservations.php', 'Reservation cancelled. Stock has been returned.');
    } catch (DomainException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        reservationRedirect('my_reservations.php', $ex->getMessage(), true);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log($ex->getMessage());
        reservationRedirect('my_reservations.php', 'Could not cancel your reservation. Please try again.', true);
    }
}
$flash = takeReservationFlash();
$stmt = $pdo->prepare("SELECT * FROM marketplace_reservations WHERE buyer_id = :buyer AND status <> 'completed' ORDER BY created_at DESC, id DESC");
$stmt->execute(['buyer' => $buyer]);
$reservations = $stmt->fetchAll();
function orderEscape($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function orderMoney($value): string {
    $parts = explode('.', (string)$value, 2);
    $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $parts[0]);
    return $whole . '.' . str_pad($parts[1] ?? '', 2, '0');
}
function orderDate($value): string {
    if (!$value) return 'Not recorded';
    try { return (new DateTimeImmutable((string)$value))->format('M j, Y · g:i A'); }
    catch (Exception $e) { return (string)$value; }
}

// Only completed transactions belonging to the authenticated student.
$stmt = $pdo->prepare("SELECT id, product_name, quantity, unit_price,
    total_price, reservation_code, created_at, completed_at
    FROM marketplace_reservations
    WHERE buyer_id = :buyer AND status = 'completed'
    ORDER BY completed_at DESC, id DESC");
$stmt->execute(['buyer' => $buyer]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
$itemCount = array_sum(array_column($orders, 'quantity'));

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Purchases | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=10">
    <link rel="stylesheet" href="/OneDolphins/assets/css/dashboard.css?v=14">
    <link rel="stylesheet" href="/OneDolphins/assets/css/reservations.css?v=1">
    <link rel="stylesheet" href="/OneDolphins/assets/css/my-orders.css?v=1">
</head>
<body class="dashboard-page <?= $tab === 'orders' ? 'orders-page' : '' ?>">
<div class="dashboard-layout">
    <?php include __DIR__ . '/includes/sidebar.php'; ?>
    <main class="dashboard-main <?= $tab === 'orders' ? 'orders-main' : '' ?>">
        <h1 class="page-title">My Purchases</h1>
        <section class="module-banner"><h2>Reservations &amp; Orders</h2><p>Track your reservations and completed purchases in one place.</p></section>
        <?php if ($flash): ?>
            <div class="reservation-message <?= $flash['error'] ? 'reservation-error' : '' ?>" role="status"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <nav class="filter-tabs" aria-label="Purchase history tabs">
            <a class="filter-btn <?= $tab === 'reservations' ? 'active' : '' ?>" href="my_reservations.php">Reservations</a>
            <a class="filter-btn <?= $tab === 'orders' ? 'active' : '' ?>" href="my_reservations.php?tab=orders">Completed Orders (<?= count($orders) ?>)</a>
        </nav>
        <?php if ($tab === 'orders'): ?>
        <section class="orders-stats" aria-label="Purchase summary">
            <article class="orders-stat"><span class="orders-stat-label">Completed orders</span><strong><?= orderEscape(number_format(count($orders))) ?></strong><span>Successfully fulfilled transactions</span></article>
            <article class="orders-stat"><span class="orders-stat-label">Items purchased</span><strong><?= orderEscape(number_format($itemCount)) ?></strong><span>Total quantity across completed orders</span></article>
        </section>
        <section class="orders-history" aria-labelledby="orders-history-title">
            <div class="orders-section-heading">
                <div><h2 id="orders-history-title">Order history <span class="orders-count"><?= count($orders) ?></span></h2><p>Completed reservations, newest first.</p></div>
                <a class="orders-text-link" href="my_reservations.php">View reservations &rarr;</a>
            </div>
            <?php if (!$orders): ?>
                <div class="orders-empty">
                    <svg viewBox="0 0 48 48" fill="none" aria-hidden="true"><rect x="10" y="14" width="28" height="27" rx="5" stroke="currentColor" stroke-width="2"/><path d="M18 17V11a6 6 0 0 1 12 0v6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/><path d="m19 27 4 4 7-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <h3>No completed orders yet</h3>
                    <p>When a seller or authorized administrator completes your reservation, your purchase details will appear here.</p>
                    <a class="orders-button" href="marketplace.php">Explore Marketplace</a>
                </div>
            <?php else: ?>
                <div class="orders-list">
                    <?php foreach ($orders as $order): ?>
                        <article class="orders-card">
                            <header class="orders-card-header">
                                <div><p class="orders-reference">REFERENCE <span><?= orderEscape($order['reservation_code']) ?></span></p><h3><?= orderEscape($order['product_name']) ?></h3></div>
                                <span class="orders-status"><svg viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="m3 8 3 3 7-7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>Completed</span>
                            </header>
                            <div class="orders-card-body">
                                <dl class="orders-details">
                                    <div><dt>Quantity</dt><dd><?= (int)$order['quantity'] ?></dd></div>
                                    <div><dt>Unit price</dt><dd>₱<?= orderEscape(orderMoney($order['unit_price'])) ?></dd></div>
                                    <div><dt>Reserved on</dt><dd><?= orderEscape(orderDate($order['created_at'])) ?></dd></div>
                                    <div><dt>Completed on</dt><dd><?= orderEscape(orderDate($order['completed_at'])) ?></dd></div>
                                </dl>
                                <div class="orders-total"><span>Order total</span><strong>₱<?= orderEscape(orderMoney($order['total_price'])) ?></strong></div>
                            </div>
                            <footer class="orders-card-footer">In-person transaction · No online payment was processed by OneDolphins.</footer>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php else: ?>
        <section class="dashboard-content">
            <h2>Reservation History</h2>
            <?php if (!$reservations): ?>
                <p>No reservations yet.</p><a class="event-register-btn" href="marketplace.php">Browse Marketplace</a>
            <?php else: ?>
                <div class="reservation-list">
                <?php foreach ($reservations as $r): ?>
                    <article class="reservation-item">
                        <div class="reservation-info">
                            <span class="reservation-state state-<?= e($r['status']) ?>"><?= e(ucfirst($r['status'])) ?></span>
                            <h3><?= e($r['product_name']) ?></h3>
                            <p>Reference: <?= e($r['reservation_code']) ?></p>
                            <p>Quantity: <?= (int)$r['quantity'] ?> · Unit price: ₱<?= number_format((float)$r['unit_price'], 2) ?></p>
                            <p><strong>Total: ₱<?= number_format((float)$r['total_price'], 2) ?></strong></p>
                            <p>Submitted: <?= e($r['created_at']) ?></p>
                            <?php if ($r['status'] === 'declined' && $r['decline_reason']): ?><p>Reason: <?= e($r['decline_reason']) ?></p><?php endif; ?>
                            <?php if ($r['status'] === 'pending'): ?><p>Awaiting confirmation. No online payment has been collected.</p><?php endif; ?>
                        </div>
                        <?php if ($r['status'] === 'pending'): ?>
                            <form method="POST" onsubmit="return confirm('Cancel this reservation?');">
                                <input type="hidden" name="csrf_token" value="<?= e(reservationCsrf()) ?>">
                                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                                <input type="hidden" name="action" value="cancel">
                                <button class="reservation-cancel" type="submit">Cancel Reservation</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
