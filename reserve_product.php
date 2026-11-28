<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reservations.php';
require_once __DIR__ . '/includes/notifications.php';
$buyer = reservationStudentId($pdo);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); header('Allow: POST'); exit('POST required.');
}
verifyReservationCsrf();
$id = reservationPositiveInt($_POST['product_id'] ?? null);
$quantity = reservationPositiveInt($_POST['quantity'] ?? null, 9999);
$code = $_POST['reservation_code'] ?? '';
$expectedPrice = $_POST['expected_price'] ?? '';
if (!$id) { http_response_code(400); exit('Invalid product ID.'); }
$back = 'product_details.php?id=' . $id;
if (!$quantity || !is_string($code) || !preg_match('/\A[a-f0-9]{32}\z/', $code)
    || !is_string($expectedPrice)) {
    reservationRedirect($back, 'Invalid reservation details. Please try again.', true);
}
try {
    $pdo->beginTransaction();
    // Serialize reservations and listing edits for this product.
    $stmt = $pdo->prepare('SELECT * FROM marketplace_products WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $id]);
    $product = $stmt->fetch();
    // The unique form reference also makes repeated submissions idempotent.
    $stmt = $pdo->prepare('SELECT buyer_id, product_id FROM marketplace_reservations WHERE reservation_code = :code');
    $stmt->execute(['code' => $code]);
    if ($previous = $stmt->fetch()) {
        if ((int)$previous['buyer_id'] !== $buyer || (int)$previous['product_id'] !== $id) {
            throw new DomainException('Invalid reservation reference.');
        }
        $pdo->commit();
        reservationRedirect('my_reservations.php', 'This reservation was already submitted.');
    }
    if (!$product || $product['status'] !== 'approved' || $product['archived_at'] !== null) {
        throw new DomainException('This product is no longer available.');
    }
    if ((int)$product['seller_id'] === $buyer) { throw new DomainException('You cannot reserve your own product.'); }
    if ($product['category'] === 'Organization Merchandise') {
        $stmt = $pdo->prepare('SELECT id FROM organizations WHERE id = :id AND archived_at IS NULL FOR UPDATE');
        $stmt->execute(['id' => $product['organization_id']]);
        if (!$stmt->fetchColumn()) { throw new DomainException('The organization is no longer active.'); }
    }
    if ((int)$product['quantity'] < $quantity) { throw new DomainException('Not enough stock is available.'); }
    if ((string)$product['price'] !== $expectedPrice) { throw new DomainException('The price has changed. Review the latest price before reserving.'); }
    // SQL DECIMAL arithmetic preserves exact monetary values.
    $stmt = $pdo->prepare("INSERT INTO marketplace_reservations
        (product_id, buyer_id, seller_id, product_name, quantity, unit_price, total_price, reservation_code, status)
        SELECT id, :buyer, seller_id, name, :qty, price, price * :total_qty, :code, 'pending'
        FROM marketplace_products WHERE id = :id");
    $stmt->execute(['buyer' => $buyer, 'qty' => $quantity, 'total_qty' => $quantity, 'code' => $code, 'id' => $id]);
    $stmt = $pdo->prepare('UPDATE marketplace_products SET quantity = quantity - :qty WHERE id = :id AND quantity >= :minimum');
    $stmt->execute(['qty' => $quantity, 'id' => $id, 'minimum' => $quantity]);
    if ($stmt->rowCount() !== 1) { throw new DomainException('Not enough stock is available.'); }
    createNotification($pdo, $buyer, 'Reservation Submitted',
        'Your reservation for ' . $product['name'] . ' (quantity: ' . $quantity . ') is pending confirmation.',
        'reservation_submitted', '/OneDolphins/my_reservations.php');
    $pdo->commit();
    reservationRedirect('my_reservations.php', 'Reservation submitted successfully. Awaiting confirmation.');
} catch (DomainException $ex) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    reservationRedirect($back, $ex->getMessage(), true);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log($ex->getMessage());
    reservationRedirect($back, 'Could not submit your reservation. Please try again.', true);
}
