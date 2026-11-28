<?php
require_once __DIR__ . "/auth.php";

switch ($adminRole) {
    case "super_admin":
        header("Location: dashboard.php");
        break;

    case "event_admin":
        header("Location: attendance.php");
        break;

    case "announcement_admin":
        header("Location: announcements.php");
        break;

    default:
        http_response_code(403);
        exit("Access denied.");
}

exit;
