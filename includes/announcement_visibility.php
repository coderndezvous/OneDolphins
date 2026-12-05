<?php
/**
 * A new_announcement notification points to the actual published announcement.
 * Retain the stored notification for history, but do not show broken links or
 * count deleted announcements as unread. Other notification types are unchanged.
 * Use with queries selecting FROM notifications (without a table alias).
 */
function odVisibleStudentNotificationSql(): string
{
    return " AND (
        notifications.type <> 'new_announcement'
        OR EXISTS (
            SELECT 1 FROM announcements AS od_announcement
            WHERE notifications.related_url = CONCAT(
                '/OneDolphins/announcement_details.php?id=', od_announcement.id
            )
        )
    )";
}
