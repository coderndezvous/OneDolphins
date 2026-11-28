<?php
session_start();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

$orgSession = isset($_SESSION['org_user_id']);
if ($orgSession && !isset($_SESSION['user_id'])) {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || empty($_SESSION['org_csrf']) || !hash_equals($_SESSION['org_csrf'], $token)) {
        http_response_code(403);
        exit('Invalid logout request.');
    }
}
$logoutDestination = ($orgSession || isset($_SESSION['portal_pending_id']) || ($_SESSION["user_role"] ?? "") === "admin")
    ? "/OneDolphins/admin/login.php"
    : "/OneDolphins/login.php";

$_SESSION = [];

if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        "",
        [
            "expires" => time() - 42000,
            "path" => $params["path"],
            "domain" => $params["domain"],
            "secure" => $params["secure"],
            "httponly" => $params["httponly"],
            "samesite" => $params["samesite"] ?? "Lax"
        ]
    );
}

session_destroy();

header("Location: " . $logoutDestination);
exit;
