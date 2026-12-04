<?php
require_once __DIR__ . '/profile_images.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/audit.php';

function latestProfilePictureRequest(PDO $pdo, int $studentId): ?array {
    $q = $pdo->prepare('SELECT * FROM profile_picture_requests WHERE student_id = ?');
    $q->execute([$studentId]);
    return $q->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Both submission and review lock the student first, then the request.
function lockProfileStudent(PDO $pdo, int $studentId): array {
    $q = $pdo->prepare("SELECT id, profile_picture FROM users WHERE id = ? AND role = 'student' FOR UPDATE");
    $q->execute([$studentId]);
    $student = $q->fetch(PDO::FETCH_ASSOC);
    if (!$student) { throw new DomainException('Student account no longer exists.'); }
    return $student;
}

function submitProfilePictureRequest(PDO $pdo, int $studentId): void {
    $photo = null;
    $committing = false;
    $pdo->beginTransaction();
    try {
        lockProfileStudent($pdo, $studentId);
        $request = latestProfilePictureRequest($pdo, $studentId);
        if ($request && $request['status'] === 'pending') {
            throw new DomainException('Your previous picture is still awaiting approval.');
        }
        $photo = storeStudentPhoto();
        if ($photo === null) { throw new DomainException('Choose a PNG or JPEG picture first.'); }
        $token = bin2hex(random_bytes(16));
        if ($request) {
            $q = $pdo->prepare("UPDATE profile_picture_requests SET request_token = ?, photo_filename = ?, status = 'pending', submitted_at = CURRENT_TIMESTAMP, reviewed_by = NULL, reviewed_at = NULL, decline_reason = NULL WHERE student_id = ?");
            $q->execute([$token, $photo, $studentId]);
        } else {
            $q = $pdo->prepare("INSERT INTO profile_picture_requests (student_id, request_token, photo_filename, status, submitted_at) VALUES (?, ?, ?, 'pending', CURRENT_TIMESTAMP)");
            $q->execute([$studentId, $token, $photo]);
        }
        $committing = true;
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        // Keep a file if the commit outcome is uncertain rather than breaking a valid request.
        if (!$committing && $photo !== null) { deleteStudentPhoto($photo); }
        throw $e;
    }
}

function reviewProfilePictureRequest(PDO $pdo, int $adminId, int $studentId, string $token, string $decision, string $reason): void {
    if (!in_array($decision, ['approve', 'decline'], true) || !preg_match('/\A[a-f0-9]{32}\z/', $token)) {
        throw new DomainException('Invalid review request.');
    }
    if ($decision === 'decline' && ($reason === '' || !preg_match('//u', $reason) || strlen($reason) > 500)) {
        throw new DomainException('Enter a decline reason of up to 500 bytes.');
    }
    $pdo->beginTransaction();
    try {
        // Recheck the acting administrator within the transaction, not just the session.
        $q = $pdo->prepare("SELECT u.id FROM users u JOIN admin_roles ar ON ar.user_id = u.id WHERE u.id = ? AND u.role = 'admin' AND ar.role = 'super_admin' FOR UPDATE");
        $q->execute([$adminId]);
        if (!$q->fetchColumn()) { throw new DomainException('You no longer have permission to review pictures.'); }
        $student = lockProfileStudent($pdo, $studentId);
        $q = $pdo->prepare('SELECT * FROM profile_picture_requests WHERE student_id = ? FOR UPDATE');
        $q->execute([$studentId]);
        $request = $q->fetch(PDO::FETCH_ASSOC);
        if (!$request || $request['status'] !== 'pending' || !hash_equals($request['request_token'], $token)) {
            throw new DomainException('This request is no longer pending. Refresh the page.');
        }
        $photo = $request['photo_filename'];
        $approved = $decision === 'approve';
        if ($approved) {
            if (!validStudentPhotoName($photo) || !is_readable(studentPhotoDirectory() . '/' . $photo)) {
                throw new DomainException('The submitted photo is unavailable. Decline the request so the student can upload again.');
            }
        }
        $status = $approved ? 'approved' : 'declined';
        // Persist the verified filename before changing users. The database trigger
        // only permits a photo matching a recorded Super Admin approval.
        $q = $pdo->prepare('UPDATE profile_picture_requests SET status = ?, photo_filename = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP, decline_reason = ? WHERE student_id = ? AND request_token = ? AND status = \'pending\'');
        $q->execute([$status, $approved ? $photo : null, $adminId, $approved ? null : $reason, $studentId, $token]);
        if ($q->rowCount() !== 1) { throw new DomainException('The request has changed. Refresh the page.'); }
        if ($approved) {
            $q = $pdo->prepare("UPDATE users SET profile_picture = ? WHERE id = ? AND role = 'student'");
            $q->execute([$photo, $studentId]);
            if ($q->rowCount() !== 1) { throw new DomainException('The profile picture could not be updated.'); }
        }
        createNotification($pdo, $studentId, $approved ? 'Profile Picture Approved' : 'Profile Picture Declined',
            $approved ? 'Your new profile picture has been approved and is now visible.' : 'Your profile picture request was declined. Reason: ' . $reason,
            'profile_picture_' . $status, '/OneDolphins/profile.php');
        writeAudit($pdo, $adminId, 'profile_picture_' . $status, 'user', $studentId, ['request_token' => $token, 'reason' => $approved ? null : $reason]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
    // File cleanup must never occur before the database transaction is committed.
    $old = $approved ? $student['profile_picture'] : $photo;
    if ($old !== ($approved ? $photo : $student['profile_picture'])) { deleteStudentPhoto($old); }
}
