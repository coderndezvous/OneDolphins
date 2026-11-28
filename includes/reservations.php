<?php
// Call only while holding the marketplace_products row lock.
function ensureNoActiveReservations(PDO $pdo, int $productId): void {
    $stmt = $pdo->prepare("SELECT id FROM marketplace_reservations
        WHERE product_id = :id AND status IN ('pending','confirmed') LIMIT 1 FOR UPDATE");
    $stmt->execute(['id' => $productId]);
    if ($stmt->fetchColumn()) {
        throw new DomainException('This product has active reservations. Resolve them before changing the listing.');
    }
}
function reservationStudentId(PDO $pdo): int {
    $id = (int) ($_SESSION['user_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = :id');
    $stmt->execute(['id' => $id]);
    if ($stmt->fetchColumn() !== 'student') {
        http_response_code(403); exit('Access Denied.');
    }
    return $id;
}
function reservationCsrf(): string {
    if (empty($_SESSION['reservation_csrf'])) {
        $_SESSION['reservation_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['reservation_csrf'];
}
function verifyReservationCsrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(reservationCsrf(), $token)) {
        http_response_code(403); exit('Invalid request token.');
    }
}
function reservationPositiveInt($value, int $max = 4294967295) {
    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $max]]);
}
function reservationRedirect(string $url, string $message, bool $error = false): void {
    $_SESSION['reservation_flash'] = ['message' => $message, 'error' => $error];
    header('Location: ' . $url, true, 303); exit;
}
function takeReservationFlash(): array {
    $flash = $_SESSION['reservation_flash'] ?? [];
    unset($_SESSION['reservation_flash']);
    return $flash;
}
