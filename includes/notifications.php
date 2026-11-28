<?php

function createNotification(
    PDO $pdo,
    int $userId,
    string $title,
    string $message,
    string $type,
    ?string $relatedUrl = null
): void {

    $stmt = $pdo->prepare(
        "INSERT INTO notifications
            (user_id, title, message, type, related_url)
         VALUES
            (:user_id, :title, :message, :type, :related_url)"
    );

    $stmt->execute([
        "user_id" => $userId,
        "title" => $title,
        "message" => $message,
        "type" => $type,
        "related_url" => $relatedUrl
    ]);
}


function notifyStudentsAboutAnnouncement(
    PDO $pdo,
    int $announcementId,
    string $announcementTitle,
    string $category
): void {

    $message = "New announcement from " .
        $category . ": " . $announcementTitle;

    $relatedUrl =
        "/OneDolphins/announcement_details.php?id=" .
        $announcementId;

    // Notify active student accounts.
    $stmt = $pdo->prepare(
        "INSERT INTO notifications
            (
                user_id,
                title,
                message,
                type,
                related_url
            )
         SELECT
            u.id,
            :notification_title,
            :notification_message,
            'new_announcement',
            :related_url
         FROM users u
         WHERE u.role = 'student'"
    );

    $stmt->execute([
        "notification_title" => "New Announcement",
        "notification_message" => $message,
        "related_url" => $relatedUrl
    ]);
}


function notifyRegisteredStudentsAboutEventUpdate(
    PDO $pdo,
    int $eventId,
    string $eventTitle,
    array $changedFields
): void {

    if (empty($changedFields)) {
        return;
    }

    $changes = implode(
        ", ",
        $changedFields
    );

    $message =
        "An event you're registered for has changed: " .
        $eventTitle . ". Updated: " .
        $changes .
        ". Please review the latest event details.";

    $relatedUrl =
        "/OneDolphins/event_details.php?id=" .
        $eventId;

    $stmt = $pdo->prepare(
        "INSERT INTO notifications
            (
                user_id,
                title,
                message,
                type,
                related_url
            )
         SELECT DISTINCT
            er.user_id,
            'Event Details Updated',
            :notification_message,
            'event_updated',
            :related_url
         FROM event_registrations er
         JOIN users u ON u.id = er.user_id
         WHERE er.event_id = :event_id
           AND u.role = 'student'"
    );

    $stmt->execute([
        "notification_message" => $message,
        "related_url" => $relatedUrl,
        "event_id" => $eventId
    ]);
}

function notifyStudentsAboutNewEvent(PDO $pdo, int $eventId, string $title): void {
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id,title,message,type,related_url) SELECT id,'New Event',?,'new_event',? FROM users WHERE role='student'");
    $stmt->execute(['A new event is available: '.$title, '/OneDolphins/event_details.php?id='.$eventId]);
}
