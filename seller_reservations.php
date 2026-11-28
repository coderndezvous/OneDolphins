<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/reservation_management.php';
$official = false;
$actor = reservationStudentId($pdo);
$activePage = 'seller_reservations';
$back = 'seller_reservations.php';
handleManagedReservation($pdo, $actor, $official, $back);
require __DIR__ . '/includes/reservation_management_view.php';
