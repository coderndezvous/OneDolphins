<?php
// Included by the shared student sidebar; no access for unauthenticated visitors.
if (!isset($_SESSION['user_id'], $pdo) || !($pdo instanceof PDO)) { return; }

(static function (PDO $pdo, int $studentId): void {
    require_once __DIR__ . '/profile_images.php';
    $stmt = $pdo->prepare("SELECT first_name, last_name, profile_picture FROM users WHERE id = :id AND role = 'student' LIMIT 1");
    $stmt->execute(['id' => $studentId]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$student) { return; }
    $first = trim((string) $student['first_name']);
    $last = trim((string) $student['last_name']);
    $name = trim($last . ($last !== '' && $first !== '' ? ', ' : '') . $first);
    if ($name === '') { $name = 'Student'; }
    $initial = static function (string $part): string {
        return function_exists('mb_substr') ? mb_substr($part, 0, 1, 'UTF-8') : (preg_match('/^./us', $part, $match) ? $match[0] : '');
    };
    $initials = $initial($first) . $initial($last);
    $initials = $initials !== '' ? $initials : 'S';
    $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $photo = $student['profile_picture'] ?? null;
    $hasPhoto = validStudentPhotoName($photo) && is_readable(studentPhotoDirectory() . '/' . $photo);
?>
<link rel="stylesheet" href="/OneDolphins/assets/css/student-topbar.css?v=1">
<header class="od-student-topbar" aria-label="University header">
    <a class="od-topbar-university" href="/OneDolphins/dashboard.php">
        <img src="/OneDolphins/assets/images/PCULogo.png" width="42" height="42" alt="">
        <span class="od-university-full">Philippine Christian University - Dasma Campus</span>
        <span class="od-university-short">PCU - Dasma Campus</span>
    </a>
    <details class="od-account-dropdown" data-od-account>
        <summary class="od-account-trigger" aria-label="Student account options">
            <span class="od-account-avatar" aria-hidden="true">
                <span class="od-account-initials"><?= $escape($initials) ?></span>
                <?php if ($hasPhoto): ?>
                    <img src="/OneDolphins/profile_image.php" width="34" height="34" alt="" data-od-avatar>
                <?php endif; ?>
            </span>
            <span class="od-account-name"><?= $escape($name) ?></span>
            <svg class="od-account-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </summary>
        <div class="od-account-popup">
            <div class="od-account-info"><strong><?= $escape($name) ?></strong><span>Student account</span></div>
            <a class="od-account-action" href="/OneDolphins/profile.php">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg> My Profile
            </a>
            <form action="/OneDolphins/logout.php" method="POST">
                <button class="od-account-action od-account-logout" type="submit">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 17l5-5-5-5m5 5H3m9-9h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/></svg> Logout
                </button>
            </form>
        </div>
    </details>
</header>
<script src="/OneDolphins/assets/js/student-topbar.js?v=1" defer></script>
<?php
})($pdo, (int) $_SESSION['user_id']);
