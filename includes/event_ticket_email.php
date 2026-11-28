<?php
/** Send the existing registration ticket to its authenticated owner. */
function odTicketEmailEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function odTicketEmailQr(string $code): string
{
    if (!preg_match('/\A[A-F0-9]{32}\z/', $code)) {
        throw new RuntimeException('Invalid event ticket format.');
    }
    if (!extension_loaded('gd')) {
        throw new RuntimeException('GD extension is required for ticket images.');
    }
    require_once __DIR__ . '/../vendor/autoload.php';
    if (!class_exists(\Endroid\QrCode\QrCode::class)) {
        throw new RuntimeException('Ticket QR library is not installed.');
    }
    $qr = \Endroid\QrCode\QrCode::create($code)
        ->setEncoding(new \Endroid\QrCode\Encoding\Encoding('ISO-8859-1'))
        ->setErrorCorrectionLevel(\Endroid\QrCode\ErrorCorrectionLevel::High)
        ->setSize(360)
        ->setMargin(48);
    return (new \Endroid\QrCode\Writer\PngWriter())->write($qr)->getString();
}

/** Build MIME content without sending; all event text is escaped for HTML. */
function odTicketEmailMessage(array $ticket, string $png, array $config): \PHPMailer\PHPMailer\PHPMailer
{
    require_once __DIR__ . '/../vendor/autoload.php';
    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $config['username'];
    $mail->Password = $config['password'];
    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int)$config['port'];
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($config['username'], $config['from_name']);
    $mail->addAddress($ticket['email']);
    $mail->isHTML(true);
    $mail->Subject = 'OneDolphins - Your event ticket';
    // Inline for mail clients that show images, and a separate attachment for offline use.
    $mail->addStringEmbeddedImage($png, 'onedolphins-ticket-qr', 'ticket-inline.png', 'base64', 'image/png');
    $mail->addStringAttachment($png, 'OneDolphins-Ticket-QR.png', 'base64', 'image/png');
    $date = new DateTimeImmutable($ticket['event_date'], new DateTimeZone('Asia/Manila'));
    $details = [
        'Student' => trim($ticket['first_name'] . ' ' . $ticket['last_name']),
        'Student number' => (string)$ticket['student_number'],
        'Organizer' => (string)$ticket['organizer'],
        'Date' => $date->format('F j, Y'),
        'Time' => $date->format('g:i A') . ' (Philippine time)',
        'Venue' => (string)$ticket['location'],
    ];
    $rows = ''; $plain = '';
    foreach ($details as $key => $value) {
        $rows .= '<tr><td style="padding:7px 12px;color:#52637a;font-weight:bold">' . odTicketEmailEscape($key)
            . '</td><td style="padding:7px 12px;color:#102642">' . odTicketEmailEscape($value) . '</td></tr>';
        $plain .= $key . ': ' . $value . "\n";
    }
    $title = odTicketEmailEscape($ticket['title']);
    $code = odTicketEmailEscape($ticket['ticket_code']);
    $mail->Body = '<div style="font-family:Arial,sans-serif;color:#102642;max-width:580px;margin:auto;border:1px solid #dce4ee;border-radius:12px;overflow:hidden">'
        . '<div style="background:#18365d;color:white;padding:24px;border-top:4px solid #b39a63"><h1 style="margin:0;font-size:24px">OneDolphins</h1><p style="margin:8px 0 0">Official Event Registration Ticket</p></div>'
        . '<div style="padding:24px"><p style="color:#17633a;font-weight:bold">Registration confirmed</p><h2 style="margin:0 0 16px">' . $title . '</h2>'
        . '<table style="width:100%;border-collapse:collapse;background:#f2f5fa">' . $rows . '</table>'
        . '<div style="text-align:center;margin:24px 0"><h3>Scan at attendance check-in</h3><img src="cid:onedolphins-ticket-qr" width="260" height="260" style="max-width:100%;height:auto" alt="Your event ticket QR code">'
        . '<p>Ticket code</p><p style="font-family:monospace;font-weight:bold;overflow-wrap:anywhere">' . $code . '</p></div>'
        . '<p>Save the attached QR image to your phone or show this email at the venue. You do not need to sign in to show your ticket. Bring your student ID for verification.</p>'
        . '<p style="color:#52637a;font-size:13px">This is your personal ticket. Do not share or forward it. Attendance is confirmed by the event administrator, not by receiving this email. Event details may change; check later event notices.</p></div></div>';
    $mail->AltBody = "OneDolphins - Official Event Registration Ticket\nRegistration confirmed\n" . $ticket['title'] . "\n\n" . $plain
        . "\nTicket code: " . $ticket['ticket_code'] . "\nSave the attached QR image or present this code with your student ID at check-in. Do not share this ticket. Event details may change.";
    return $mail;
}

function odSendEventTicket(PDO $pdo, int $registrationId, int $userId): bool
{
    try {
        // Never accept an email address or a ticket code supplied by the browser.
        $stmt = $pdo->prepare('SELECT er.ticket_code, e.title, e.event_date, e.location, e.organizer,
            u.email, u.first_name, u.last_name, u.student_number
            FROM event_registrations er JOIN events e ON e.id = er.event_id JOIN users u ON u.id = er.user_id
            WHERE er.id = :id AND er.user_id = :user_id AND u.role = \'student\' LIMIT 1');
        $stmt->execute(['id' => $registrationId, 'user_id' => $userId]);
        $ticket = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ticket || !filter_var($ticket['email'], FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Ticket owner or registered email unavailable.');
        }
        $configFile = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . 'onedolphins-mail.php';
        if (!is_file($configFile)) {
            throw new RuntimeException('Private SMTP configuration is missing.');
        }
        $config = require $configFile;
        $png = odTicketEmailQr((string)$ticket['ticket_code']);
        $mail = odTicketEmailMessage($ticket, $png, $config);
        return $mail->send();
    } catch (Throwable $e) {
        // Registration is already committed. Do not roll back or expose SMTP details.
        error_log('[OneDolphins event ticket email] registration=' . $registrationId . ' error=' . get_class($e));
        return false;
    }
}

/** Session-based manual resend throttling for the local demonstration. */
function odTicketResendAllowed(int $registrationId, int $now): bool
{
    $state = $_SESSION['event_ticket_resend'] ?? [];
    $recent = array_values(array_filter($state['attempts'] ?? [], static fn($t) => $t > $now - 3600));
    $last = $state['last'] ?? [];
    $last = array_filter($last, static fn($t) => $t > $now - 60);
    if (count($recent) >= 5 || isset($last[$registrationId])) {
        return false;
    }
    $recent[] = $now;
    $last[$registrationId] = $now;
    $_SESSION['event_ticket_resend'] = ['attempts' => $recent, 'last' => $last];
    return true;
}
