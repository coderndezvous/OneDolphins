<?php
require_once __DIR__ . '/auth.php';
requireAdminRole(['super_admin']);
require_once __DIR__ . '/../includes/reservation_management.php';
$official = true;
$actor = (int)$admin['id'];
$back = 'reservations.php';
handleManagedReservation($pdo, $actor, $official, $back);
require __DIR__ . '/../includes/reservation_management_view.php';
