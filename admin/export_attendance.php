<?php
require_once __DIR__ . "/auth.php";

requireAdminRole(["super_admin"]);

function csvSafe($value) {
    $value = (string)($value ?? "");

    if (preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value)) {
        $value = "'" . $value;
    }

    return $value;
}

$eventId = null;

if (isset($_GET["event_id"]) &&
    $_GET["event_id"] !== "" &&
    $_GET["event_id"] !== "0") {

    $eventId = filter_var(
        $_GET["event_id"],
        FILTER_VALIDATE_INT
    );

    if (!$eventId || $eventId < 1) {
        http_response_code(400);
        exit("Invalid event ID.");
    }

    $check = $pdo->prepare(
        "SELECT id FROM events WHERE id = :id"
    );
    $check->execute(["id" => $eventId]);

    if (!$check->fetch()) {
        http_response_code(404);
        exit("Event not found.");
    }
}

$sql = "
    SELECT
        u.student_number,
        u.first_name,
        u.last_name,
        u.program,
        u.year_level,
        e.title AS event_title,
        er.registered_at,
        er.checked_in_at
    FROM event_registrations er
    INNER JOIN users u
        ON er.user_id = u.id
    INNER JOIN events e
        ON er.event_id = e.id
";

$params = [];

if ($eventId !== null) {
    $sql .= " WHERE e.id = :event_id";
    $params["event_id"] = $eventId;
}

$sql .= " ORDER BY e.event_date DESC,
                 u.last_name ASC,
                 u.first_name ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

header("Content-Type: text/csv; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"onedolphins_attendance_" .
    date("Ymd_His") . ".csv\"");
header("Cache-Control: no-store, private");
header("X-Content-Type-Options: nosniff");

$output = fopen("php://output", "w");

if ($output === false) {
    http_response_code(500);
    exit;
}

fwrite($output, "\xEF\xBB\xBF");

fputcsv($output, [
    "Student Number",
    "Student Name",
    "Program",
    "Year Level",
    "Event",
    "Registered At",
    "Checked In At",
    "Attendance Status"
]);

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

    $status = $row["checked_in_at"] !== null
        ? "Attended"
        : "Not Checked In";

    $studentName = $row["first_name"] . " " .
                   $row["last_name"];

    fputcsv($output, [
        csvSafe($row["student_number"]),
        csvSafe($studentName),
        csvSafe($row["program"]),
        csvSafe($row["year_level"]),
        csvSafe($row["event_title"]),
        csvSafe($row["registered_at"]),
        csvSafe($row["checked_in_at"] ?? ""),
        $status
    ]);
}

fclose($output);
exit;
