<?php
require_once __DIR__ . '/reservations.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/audit.php';

// Official listings are managed by Super Admins; preloved listings by their own seller.
function managedReservationScope(bool $official, int $actor): array {
    if ($official) {
        return ["p.category IN ('University Store', 'Organization Merchandise')", []];
    }
    return ["p.category = 'Preloved Items' AND r.seller_id = :actor AND p.seller_id = :owner",
        ['actor' => $actor, 'owner' => $actor]];
}

function managedReservationNextStatus(string $status, string $action): ?string {
    if ($status === 'pending' && $action === 'confirm') return 'confirmed';
    if (in_array($status, ['pending', 'confirmed'], true) && $action === 'decline') return 'declined';
    if ($status === 'confirmed' && $action === 'complete') return 'completed';
    return null;
}

function handleManagedReservation(PDO $pdo, int $actor, bool $official, string $back): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return;
    verifyReservationCsrf();
    $id = reservationPositiveInt($_POST['id'] ?? null);
    $action = $_POST['action'] ?? '';
    $reason = $_POST['decline_reason'] ?? '';
    $expectedStatus = $_POST['expected_status'] ?? '';
    if (!$id || !is_string($action) || !in_array($action, ['confirm','decline','complete'], true) || !is_string($reason) || !in_array($expectedStatus, ['pending','confirmed'], true)) {
        http_response_code(400); exit('Invalid request.');
    }
    $reason = trim($reason);
    if ($action === 'decline' && ($reason === '' || mb_strlen($reason, 'UTF-8') > 500)) {
        reservationRedirect($back, 'Enter a decline reason of 1 to 500 characters.', true);
    }
    [$scope, $params] = managedReservationScope($official, $actor);
    $params['id'] = $id;
    try {
        $pdo->beginTransaction();
        // Match the existing create/cancel lock order: product first, reservation second.
        $stmt = $pdo->prepare("SELECT r.product_id FROM marketplace_reservations r
            JOIN marketplace_products p ON p.id = r.product_id WHERE r.id = :id AND $scope");
        $stmt->execute($params);
        $productId = $stmt->fetchColumn();
        if (!$productId) { $pdo->rollBack(); http_response_code(404); exit('Reservation not found.'); }
        $stmt = $pdo->prepare('SELECT * FROM marketplace_products WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $productId]);
        $product = $stmt->fetch();
        if (!$product) throw new DomainException('Product not found.');
        $stmt = $pdo->prepare('SELECT * FROM marketplace_reservations WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        $r = $stmt->fetch();
        // Recheck authorization on the locked current rows; never trust form ownership or category.
        $allowed = $r && (int)$r['product_id'] === (int)$productId && ($official
            ? in_array($product['category'], ['University Store','Organization Merchandise'], true)
            : ($product['category'] === 'Preloved Items' && (int)$r['seller_id'] === $actor && (int)$product['seller_id'] === $actor));
        if (!$allowed) { $pdo->rollBack(); http_response_code(404); exit('Reservation not found.'); }
        if ($r['status'] !== $expectedStatus) throw new DomainException('Reservation status has changed. Review the current request before continuing.');
        $next = managedReservationNextStatus($r['status'], $action);
        if ($next === null) throw new DomainException('This action is no longer available for the current reservation status.');
        if ($action === 'confirm') {
            if ($product['status'] !== 'approved' || $product['archived_at'] !== null) {
                throw new DomainException('The product is no longer active. Decline the request to release stock.');
            }
            if ($product['category'] === 'Organization Merchandise') {
                $stmt = $pdo->prepare('SELECT id FROM organizations WHERE id = :id AND archived_at IS NULL FOR UPDATE');
                $stmt->execute(['id' => $product['organization_id']]);
                if (!$stmt->fetchColumn()) throw new DomainException('The organization is archived. Decline the request to release stock.');
            }
            $stmt = $pdo->prepare("UPDATE marketplace_reservations SET status = 'confirmed', reviewed_by = :actor,
                reviewed_at = NOW(), decline_reason = NULL WHERE id = :id AND status = 'pending'");
            $stmt->execute(['actor' => $actor, 'id' => $id]);
        } elseif ($action === 'decline') {
            $stmt = $pdo->prepare("UPDATE marketplace_reservations SET status = 'declined', reviewed_by = :actor,
                reviewed_at = NOW(), decline_reason = :reason WHERE id = :id AND status IN ('pending','confirmed')");
            $stmt->execute(['actor' => $actor, 'reason' => $reason, 'id' => $id]);
        } else {
            $stmt = $pdo->prepare("UPDATE marketplace_reservations SET status = 'completed', completed_at = NOW()
                WHERE id = :id AND status = 'confirmed'");
            $stmt->execute(['id' => $id]);
        }
        if ($stmt->rowCount() !== 1) throw new DomainException('Reservation status has changed.');
        if ($action === 'decline') {
            $stmt = $pdo->prepare('UPDATE marketplace_products SET quantity = quantity + :qty WHERE id = :id');
            $stmt->execute(['qty' => $r['quantity'], 'id' => $productId]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Could not restore stock.');
        }
        $title = 'Reservation ' . ucfirst($next);
        $message = 'Your reservation for ' . $r['product_name'] . ' (quantity: ' . $r['quantity'] . ') has been ' . $next . '.';
        if ($action === 'confirm') $message .= ' Arrange pickup with the seller. Payment is in person.';
        if ($action === 'decline') $message .= ' Reason: ' . $reason;
        createNotification($pdo, (int)$r['buyer_id'], $title, $message, 'reservation_' . $next, '/OneDolphins/my_reservations.php');
        if ($official) {
            writeAudit($pdo, $actor, 'reservation.' . $action, 'reservation', (int)$id,
                ['product_id' => (int)$productId, 'previous_status' => $r['status'], 'status' => $next,
                 'quantity' => (int)$r['quantity'], 'reason' => $action === 'decline' ? $reason : null]);
        }
        $pdo->commit();
        reservationRedirect($back, 'Reservation ' . $next . ($action === 'decline' ? '. Stock has been returned.' : ' successfully.'));
    } catch (DomainException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        reservationRedirect($back, $ex->getMessage(), true);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log($ex->getMessage());
        reservationRedirect($back, 'Could not update the reservation. Please try again.', true);
    }
}

function listManagedReservations(PDO $pdo, int $actor, bool $official, string $status): array {
    [$scope, $params] = managedReservationScope($official, $actor);
    $sql = "SELECT r.*, u.first_name, u.last_name FROM marketplace_reservations r
        JOIN marketplace_products p ON p.id = r.product_id JOIN users u ON u.id = r.buyer_id WHERE $scope";
    if ($status !== 'all') { $sql .= ' AND r.status = :status'; $params['status'] = $status; }
    $sql .= " ORDER BY CASE r.status WHEN 'pending' THEN 0 WHEN 'confirmed' THEN 1 ELSE 2 END, r.created_at DESC, r.id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}
