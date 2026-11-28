<?php
// Additive error boundary. Loaded by the ADBS module; other pages are unchanged.
function adbsInstallErrorHandler(): void {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_exception_handler(static function (Throwable $error): void {
        // Do not log SQL text, values, credentials, or stack trace.
        $reference = bin2hex(random_bytes(6));
        error_log('OneDolphins error ' . $reference . ' (' . get_class($error) . ', code ' . $error->getCode() . ')');
        $database = $error instanceof PDOException;
        if (!headers_sent()) {
            http_response_code($database ? 503 : 500);
            header('Cache-Control: no-store');
            $json = basename($_SERVER['SCRIPT_NAME'] ?? '') === 'verify_email.php'
                || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
            if ($json) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok'=>false, 'message'=>'Service temporarily unavailable. Please try again later.', 'reference'=>$reference]);
                return;
            }
            header('Content-Type: text/html; charset=UTF-8');
        } else {
            // Avoid appending markup to an already-started CSV, image or JSON response.
            return;
        }
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>OneDolphins | Service unavailable</title><body style="font:16px system-ui;background:#f2f5fa;color:#18365d;margin:0;padding:48px 24px"><main style="max-width:600px;margin:auto;background:white;padding:32px;border:1px solid #dce4ee;border-radius:16px"><h1>Service temporarily unavailable</h1><p>'
            . ($database ? 'OneDolphins could not complete a database operation.' : 'OneDolphins could not complete your request.')
            . ' Please try again later. If you were submitting a change, check its status before retrying.</p><p>Reference: ' . $reference . '</p><a href="/OneDolphins/">Return to OneDolphins</a></main></body></html>';
    });
}
