<?php
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../includes/audit.php";

requireAdminRole(["super_admin"]);

if (empty($_SESSION["admin_csrf"])) {
    $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function postText(string $key): string {
    $value = $_POST[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}

function positiveId($value) {
    return filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
}

// Only server-generated filenames are accepted as stored logo paths.
function validLogoName($name): bool {
    return is_string($name) && preg_match('/\A[a-f0-9]{32}\.(?:png|jpg)\z/', $name) === 1;
}

function storeOrganizationLogo(string $directory): ?string {
    $file = $_FILES["logo"] ?? null;
    if ($file === null) {
        return null;
    }
    if (!is_array($file) || !isset($file["error"]) || !is_int($file["error"])) {
        throw new RuntimeException("Invalid logo upload.");
    }
    if ($file["error"] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file["error"] !== UPLOAD_ERR_OK || !is_string($file["tmp_name"] ?? null)
        || !is_uploaded_file($file["tmp_name"])) {
        throw new RuntimeException("Logo upload failed. Check the file size and try again.");
    }
    $tmp = $file["tmp_name"];
    $size = filesize($tmp);
    if ($size === false || $size < 1 || $size > 2 * 1024 * 1024) {
        throw new RuntimeException("Logo must be no larger than 2 MB.");
    }
    $info = @getimagesize($tmp);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $types = ["image/png" => [IMAGETYPE_PNG, "png"], "image/jpeg" => [IMAGETYPE_JPEG, "jpg"]];
    if (!$info || !isset($types[$mime]) || $info[2] !== $types[$mime][0]) {
        throw new RuntimeException("Only valid PNG and JPEG images are accepted.");
    }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] > 2048 || $info[1] > 2048) {
        throw new RuntimeException("Logo dimensions must not exceed 2048 × 2048 pixels.");
    }
    if (!extension_loaded("gd")) {
        throw new RuntimeException("Enable the PHP GD extension in XAMPP before uploading logos.");
    }
    if (!is_dir($directory) || !is_writable($directory) || !is_file($directory . "/.htaccess")) {
        throw new RuntimeException("Logo storage folder or its protection file is missing or not writable.");
    }
    // Decode and re-encode rather than serving the original uploaded bytes.
    $image = $mime === "image/png" ? @imagecreatefrompng($tmp) : @imagecreatefromjpeg($tmp);
    if ($image === false) {
        throw new RuntimeException("The logo could not be decoded as an image.");
    }
    $name = bin2hex(random_bytes(16)) . "." . $types[$mime][1];
    $path = $directory . "/" . $name;
    $stream = @fopen($path, "xb");
    if (!$stream) {
        throw new RuntimeException("Could not save the logo.");
    }
    $written = false;
    try {
        if ($mime === "image/png") {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $written = @imagepng($image, $stream, 6);
        } else {
            $written = @imagejpeg($image, $stream, 90);
        }
    } finally {
        fclose($stream);
        if (!$written) {
            @unlink($path);
        }
    }
    if (!$written || !is_file($path) || filesize($path) < 1) {
        @unlink($path);
        throw new RuntimeException("Could not write the logo image.");
    }
    return $name;
}

$logoDirectory = __DIR__ . "/../assets/uploads/organizations";
$categories = ["Academic", "Non-Academic"];
$errors = [];
$editing = false;
$organization = [
    "id" => "", "name" => "", "acronym" => "",
    "category" => "Academic", "description" => "",
    "email" => "", "facebook_url" => ""
];

if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["edit"])) {
    $id = positiveId($_GET["edit"]);
    $stmt = $pdo->prepare("SELECT * FROM organizations WHERE id = :id");
    $stmt->execute(["id" => $id ?: 0]);
    $record = $stmt->fetch();
    if (!$record) {
        http_response_code(404);
        exit("Organization not found.");
    }
    $organization = $record;
    $editing = true;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    if (!is_string($token) || !hash_equals($_SESSION["admin_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }

    $action = postText("action");
    $id = positiveId($_POST["id"] ?? null);

    if ($action === "save") {
        $editing = !isset($_POST["id"]) || $_POST["id"] !== "";
        $organization = [
            "id" => $id ?: "",
            "name" => postText("name"),
            "acronym" => postText("acronym"),
            "category" => postText("category"),
            "description" => postText("description"),
            "email" => postText("email"),
            "facebook_url" => postText("facebook_url")
        ];
        if ($editing && !$id) {
            http_response_code(400);
            exit("Invalid organization ID.");
        }
        if ($organization["name"] === "" || $organization["description"] === "") {
            $errors[] = "Name and description are required.";
        }
        if (!in_array($organization["category"], $categories, true)) {
            $errors[] = "Invalid category.";
        }
        foreach (["name" => 150, "acronym" => 30, "email" => 190, "facebook_url" => 255] as $field => $limit) {
            if (mb_strlen($organization[$field], "UTF-8") > $limit) {
                $errors[] = "$field is too long.";
            }
        }
        if (strlen($organization["description"]) > 60000) {
            $errors[] = "Description is too long.";
        }
        if ($organization["email"] !== "" && !filter_var($organization["email"], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Enter a valid email address.";
        }
        $url = $organization["facebook_url"];
        if ($url !== "" && (!filter_var($url, FILTER_VALIDATE_URL) ||
            !in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ""), ["http", "https"], true))) {
            $errors[] = "Enter a valid HTTP or HTTPS Facebook URL.";
        }
    } elseif (in_array($action, ["archive", "restore"], true)) {
        if (!$id) {
            http_response_code(400);
            exit("Invalid organization ID.");
        }
    } else {
        http_response_code(400);
        exit("Invalid form action.");
    }

    $newLogo = null;
    $oldLogo = null;
    if (!$errors && $action === "save") {
        try {
            $newLogo = storeOrganizationLogo($logoDirectory);
        } catch (Throwable $ex) {
            $errors[] = $ex instanceof RuntimeException ? $ex->getMessage() : "Could not process the logo.";
            if (!($ex instanceof RuntimeException)) {
                error_log($ex->getMessage());
            }
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            // Lock existing rows until the change and audit record are committed.
            if ($action !== "save" || $editing) {
                $stmt = $pdo->prepare("SELECT * FROM organizations WHERE id = :id FOR UPDATE");
                $stmt->execute(["id" => $id]);
                $existing = $stmt->fetch();
                if (!$existing) {
                    $pdo->rollBack();
                    if ($newLogo !== null) {
                        @unlink($logoDirectory . "/" . $newLogo);
                    }
                    http_response_code(404);
                    exit("Organization not found.");
                }
            }

            if ($action === "save") {
                $data = $organization;
                unset($data["id"]);
                foreach (["acronym", "email", "facebook_url"] as $field) {
                    if ($data[$field] === "") {
                        $data[$field] = null;
                    }
                }
                if ($editing) {
                    $data["id"] = $id;
                    $oldLogo = $existing["logo"];
                    $data["logo"] = $newLogo ?? $oldLogo;
                    $sql = "UPDATE organizations SET name = :name, acronym = :acronym,
                            category = :category, description = :description, email = :email,
                            facebook_url = :facebook_url, logo = :logo WHERE id = :id";
                } else {
                    $data["logo"] = $newLogo;
                    $sql = "INSERT INTO organizations (name, acronym, category, description, email, facebook_url, logo)
                            VALUES (:name, :acronym, :category, :description, :email, :facebook_url, :logo)";
                }
                $pdo->prepare($sql)->execute($data);
                if (!$editing) {
                    $id = (int)$pdo->lastInsertId();
                }
                $auditAction = $editing ? "organization.update" : "organization.create";
                $auditDetails = ["name" => $organization["name"], "category" => $organization["category"], "logo_changed" => $newLogo !== null];
                $notice = "saved";
            } else {
                $archiving = $action === "archive";
                $isArchived = $existing["archived_at"] !== null;
                if ($archiving === $isArchived) {
                    $pdo->rollBack();
                    header("Location: organizations.php?notice=unchanged");
                    exit;
                }
                $sql = $archiving
                    ? "UPDATE organizations SET archived_at = NOW() WHERE id = :id"
                    : "UPDATE organizations SET archived_at = NULL WHERE id = :id";
                $pdo->prepare($sql)->execute(["id" => $id]);
                $auditAction = "organization." . $action;
                $auditDetails = ["name" => $existing["name"]];
                $notice = $archiving ? "archived" : "restored";
            }

            writeAudit($pdo, (int)$admin["id"], $auditAction, "organization", (int)$id, $auditDetails);
            $pdo->commit();
            // Remove a superseded image only after the database change commits.
            if ($newLogo !== null && validLogoName($oldLogo) && $oldLogo !== $newLogo) {
                @unlink($logoDirectory . "/" . $oldLogo);
            }
            header("Location: organizations.php?notice=" . $notice);
            exit;
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($newLogo !== null) {
                @unlink($logoDirectory . "/" . $newLogo);
            }
            error_log($ex->getMessage());
            $errors[] = ($ex instanceof PDOException && ($ex->errorInfo[1] ?? null) === 1062)
                ? "An organization with that name already exists."
                : "Could not complete the organization change.";
        }
    }
}

$organizations = $pdo->query("SELECT * FROM organizations ORDER BY archived_at IS NOT NULL, name ASC")->fetchAll();
$messages = [
    "saved" => "Organization saved successfully.",
    "archived" => "Organization archived successfully.",
    "restored" => "Organization restored successfully.",
    "unchanged" => "Organization already has the requested status."
];
$notice = $_GET["notice"] ?? "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Organizations | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=9">
    <link rel="stylesheet" href="/OneDolphins/assets/css/dashboard.css?v=9">
    <link rel="stylesheet" href="/OneDolphins/assets/css/admin-organizations.css?v=1">
</head>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php
    $adminSidebarPage = "organizations.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>
    <main class="dashboard-main org-admin">
        <?php
        $orgTotal = count($organizations);
        $orgActive = count(array_filter($organizations, static fn($org) => $org["archived_at"] === null));
        $orgArchived = $orgTotal - $orgActive;
        ?>
        <section class="admin-welcome org-hero">
            <div class="org-hero-copy">
                <span class="org-eyebrow">ADMINISTRATION / ORGANIZATIONS</span>
                <h1>Manage Organizations</h1>
                <p>Build your university community. Manage organization profiles, visibility and leadership access.</p>
            </div>
            <a class="admin-secondary-btn org-setup-link" href="organization_access.php">
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z"/><path d="m9 12 2 2 4-4"/></svg>
                <span>President &amp; Program Setup</span>
                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
            </a>
        </section>
        <div class="org-metrics" aria-label="Organization overview">
            <div class="org-metric"><span>Total organizations</span><strong><?= $orgTotal ?></strong><small>All directory records</small></div>
            <div class="org-metric org-metric-active"><span>Active organizations</span><strong><?= $orgActive ?></strong><small>Visible to students</small></div>
            <div class="org-metric org-metric-archived"><span>Archived organizations</span><strong><?= $orgArchived ?></strong><small>Hidden from the directory</small></div>
        </div>
        <?php if (is_string($notice) && isset($messages[$notice])): ?>
            <div class="alert-success"><?= e($messages[$notice]) ?></div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="alert-error">
                <?php foreach ($errors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <section class="admin-section org-editor" id="organization-form">
            <div class="admin-section-heading org-section-head">
                <div><span class="org-kicker">ORGANIZATION PROFILE</span>
                    <h2><?= $editing ? "Edit Organization" : "Create Organization" ?></h2>
                    <p><?= $editing ? "Update the profile and contact information." : "Add a new organization to the student directory." ?></p></div>
                <span class="org-required">* Required fields</span>
            </div>
            <form method="POST" enctype="multipart/form-data" class="admin-form">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= e($organization["id"]) ?>">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["admin_csrf"]) ?>">
                <div class="org-editor-grid">
                <div class="org-fields">
                <div class="form-group">
                    <label for="name">Organization Name *</label>
                    <input id="name" name="name" maxlength="150" required value="<?= e($organization["name"]) ?>">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="acronym">Acronym</label>
                        <input id="acronym" name="acronym" maxlength="30" value="<?= e($organization["acronym"]) ?>">
                    </div>
                    <div class="form-group">
                        <label for="category">Category *</label>
                        <select id="category" name="category" required>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= e($category) ?>" <?= $organization["category"] === $category ? "selected" : "" ?>><?= e($category) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="description">Description *</label>
                    <textarea id="description" name="description" rows="4" required><?= e($organization["description"]) ?></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Contact Email</label>
                        <input type="email" id="email" name="email" maxlength="190" value="<?= e($organization["email"]) ?>">
                    </div>
                    <div class="form-group">
                        <label for="facebook_url">Facebook URL</label>
                        <input type="url" id="facebook_url" name="facebook_url" maxlength="255" value="<?= e($organization["facebook_url"]) ?>">
                    </div>
                </div>
                </div>
                <div class="form-group org-logo-panel">
                    <label for="logo">Organization Logo</label>
                    <div class="org-logo-preview">
                    <?php if (validLogoName($organization["logo"] ?? null) && is_file($logoDirectory . "/" . $organization["logo"])): ?>
                        <img src="/OneDolphins/assets/uploads/organizations/<?= e($organization["logo"]) ?>" alt="Current organization logo" width="96" height="96">
                    <?php else: ?>
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="9" cy="9" r="2"/><path d="m21 16-5-5L6 21"/></svg>
                    <?php endif; ?>
                    </div>
                    <strong><?= $editing ? "Upload a replacement logo" : "Upload an organization logo" ?></strong>
                    <input type="file" id="logo" name="logo" accept="image/png,image/jpeg">
                    <small>PNG or JPEG · Max 2 MB<br>Up to 2048 × 2048 pixels.</small>
                    <?php if ($editing): ?><small>Leave blank to keep the existing logo.</small><?php endif; ?>
                </div>
                </div>
                <div class="admin-form-actions">
                    <button type="submit" class="admin-primary-btn"><?= $editing ? "Update Organization" : "Create Organization" ?></button>
                    <?php if ($editing): ?>
                        <a href="organizations.php" class="admin-secondary-btn">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>
        <section class="admin-section org-directory">
            <div class="admin-section-heading org-section-head">
                <div><span class="org-kicker">DIRECTORY</span><h2>All Organizations</h2><p>Review profiles and manage their visibility.</p></div>
                <span class="org-record-count"><?= $orgTotal ?> <?= $orgTotal === 1 ? "record" : "records" ?></span>
            </div>
            <div class="admin-table-wrap">
                <table class="admin-table">
                    <thead><tr><th>Name</th><th>Acronym</th><th>Category</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody>
                    <?php foreach ($organizations as $org): ?>
                        <?php $archived = $org["archived_at"] !== null; ?>
                        <tr>
                            <td><div class="org-name-cell">
                                <div class="org-table-logo">
                                    <?php if (validLogoName($org["logo"] ?? null) && is_file($logoDirectory . "/" . $org["logo"])): ?>
                                        <img src="/OneDolphins/assets/uploads/organizations/<?= e($org["logo"]) ?>" alt="" loading="lazy" width="40" height="40">
                                    <?php else: ?>
                                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/></svg>
                                    <?php endif; ?>
                                </div>
                                <strong><?= e($org["name"]) ?></strong>
                            </div></td>
                            <td><?= e($org["acronym"] ?: "—") ?></td>
                            <td><?= e($org["category"]) ?></td>
                            <td><span class="org-status <?= $archived ? "is-archived" : "is-active" ?>"><?= $archived ? "Archived" : "Active" ?></span></td>
                            <td>
                                <div class="admin-actions">
                                    <a class="admin-secondary-btn" href="organizations.php?edit=<?= (int)$org["id"] ?>">Edit</a>
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION["admin_csrf"]) ?>">
                                        <input type="hidden" name="id" value="<?= (int)$org["id"] ?>">
                                        <input type="hidden" name="action" value="<?= $archived ? "restore" : "archive" ?>">
                                        <button type="submit" class="admin-secondary-btn <?= $archived ? "org-restore-btn" : "org-archive-btn" ?>" onclick="return confirm('Change this organization’s visibility?');"><?= $archived ? "Restore" : "Archive" ?></button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$organizations): ?>
                        <tr><td colspan="5"><div class="org-empty">
                            <div class="org-empty-icon"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/></svg></div>
                            <strong>No organizations yet</strong><p>Create your first organization using the form above.</p>
                            <a class="admin-secondary-btn" href="#organization-form">Create an organization</a>
                        </div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
