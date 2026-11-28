<?php
require_once __DIR__ . "/auth.php";
require_once __DIR__ . "/../includes/audit.php";
require_once __DIR__ . "/../includes/notifications.php";
requireAdminRole(["super_admin"]);
require_once __DIR__ . "/../includes/product_images.php";
require_once __DIR__ . "/../includes/reservations.php";

if (empty($_SESSION["admin_csrf"])) {
    $_SESSION["admin_csrf"] = bin2hex(random_bytes(32));
}
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
function postText($key) {
    $v = $_POST[$key] ?? "";
    return is_string($v) ? trim($v) : "";
}
function positiveId($v) {
    return filter_var($v, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
}
function loadProduct($pdo, $id, $lock = false) {
    $stmt = $pdo->prepare("SELECT * FROM marketplace_products WHERE id = :id" . ($lock ? " FOR UPDATE" : ""));
    $stmt->execute(["id" => $id]);
    return $stmt->fetch();
}
// Detect edits made after a review form was opened.
function productVersion($p) {
     $fields = array_intersect_key($p, array_flip([
        "id", "seller_id", "organization_id", "name", "description", "category", "price", "quantity",
        "image", "item_condition", "status", "reviewed_by", "reviewed_at", "decline_reason", "updated_at", "archived_at"
    ]));
    ksort($fields);
    return hash("sha256", serialize($fields));
}
$officialCategories = ["University Store", "Organization Merchandise"];
$conditions = ["New", "Like New", "Good", "Fair"];
$errors = [];
$editing = false;
$product = ["id" => "", "name" => "", "description" => "", "category" => "University Store",
    "organization_id" => "", "price" => "", "quantity" => 1, "item_condition" => "New"];
$version = "";
$orgs = $pdo->query("SELECT id, name FROM organizations WHERE archived_at IS NULL ORDER BY name")->fetchAll();
if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["edit"])) {
    $id = positiveId($_GET["edit"]);
    $row = $id ? loadProduct($pdo, $id) : false;
    if (!$row || !in_array($row["category"], $officialCategories, true) || $row["archived_at"] !== null) {
        http_response_code(404); exit("Official product not found.");
    }
    $product = $row;
    $version = productVersion($row);
    $editing = true;
}
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    if (!is_string($token) || !hash_equals($_SESSION["admin_csrf"], $token)) {
        http_response_code(403); exit("Invalid request token.");
    }
    $action = postText("action");
    $rawId = $_POST["id"] ?? null;
    $id = positiveId($rawId);
    if (!in_array($action, ["save", "approve", "decline", "archive", "restore"], true) ||
        ($rawId !== "" && !$id) || ($action !== "save" && !$id)) {
        http_response_code(400); exit("Invalid request.");
    }
    $version = postText("version");
    $reason = postText("reason");
    if ($action === "save") {
        $editing = (bool)$id;
        $product = ["id" => $id ?: "", "name" => postText("name"), "description" => postText("description"),
            "category" => postText("category"), "organization_id" => postText("organization_id"),
            "price" => postText("price"), "quantity" => postText("quantity"), "item_condition" => postText("item_condition")];
        if ($product["name"] === "" || mb_strlen($product["name"], "UTF-8") > 150) { $errors[] = "Enter a name of up to 150 characters."; }
        if ($product["description"] === "" || mb_strlen($product["description"], "UTF-8") > 5000) { $errors[] = "Enter a description of up to 5,000 characters."; }
        if (!in_array($product["category"], $officialCategories, true)) { $errors[] = "Invalid official product category."; }
        if (!in_array($product["item_condition"], $conditions, true)) { $errors[] = "Invalid item condition."; }
        if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $product["price"]) || (float)$product["price"] <= 0) { $errors[] = "Enter a positive price with up to two decimal places."; }
        $quantity = filter_var($product["quantity"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 9999]]);
        if ($quantity === false) { $errors[] = "Quantity must be a whole number from 0 to 9,999."; }
        $orgId = $product["category"] === "Organization Merchandise" ? positiveId($product["organization_id"]) : null;
        if ($product["category"] === "Organization Merchandise" && !$orgId) { $errors[] = "Select an active organization."; }
    } elseif ($action === "decline" && ($reason === "" || mb_strlen($reason, "UTF-8") > 500)) {
        $errors[] = "A decline reason of 1 to 500 characters is required.";
    }
    if (!$errors) {
        $newImage = null;
        $oldImage = null;
        try {
            $pdo->beginTransaction();
            $existing = $id ? loadProduct($pdo, $id, true) : false;
            if ($id && (!$existing || !hash_equals(productVersion($existing), $version))) {
                throw new DomainException("The listing has changed or no longer exists. Reload the page before trying again.");
            }
            if ($existing && in_array($action, ["save", "archive", "decline"], true)) {
                ensureNoActiveReservations($pdo, (int)$id);
            }
            $adminId = (int)$admin["id"];
            if ($action === "save") {
                if ($existing && (!in_array($existing["category"], $officialCategories, true) || $existing["archived_at"] !== null)) {
                    throw new DomainException("Only active official products can be edited here.");
                }
                if ($orgId !== null) {
                    $stmt = $pdo->prepare("SELECT id FROM organizations WHERE id = :id AND archived_at IS NULL FOR UPDATE");
                    $stmt->execute(["id" => $orgId]);
                    if (!$stmt->fetchColumn()) { throw new DomainException("Choose an active organization."); }
                }
                $oldImage = $existing["image"] ?? null;
                $newImage = storeProductImage();
                $data = ["image" => $newImage ?? $oldImage, "name" => $product["name"], "description" => $product["description"], "category" => $product["category"],
                    "organization_id" => $orgId, "price" => $product["price"], "quantity" => $quantity,
                    "condition" => $product["item_condition"], "reviewer" => $adminId];
                if ($existing) {
                    $data["id"] = $id;
                    $sql = "UPDATE marketplace_products SET name=:name, description=:description, category=:category,
                        organization_id=:organization_id, price=:price, quantity=:quantity, item_condition=:condition, image=:image,
                        status='approved', reviewed_by=:reviewer, reviewed_at=NOW(), decline_reason=NULL WHERE id=:id";
                } else {
                    $data["seller"] = $adminId;
                    $sql = "INSERT INTO marketplace_products (seller_id, organization_id, name, description, category, price, quantity,
                        item_condition, image, status, reviewed_by, reviewed_at) VALUES (:seller, :organization_id, :name, :description, :category,
                        :price, :quantity, :condition, :image, 'approved', :reviewer, NOW())";
                }
                $pdo->prepare($sql)->execute($data);
                if (!$existing) { $id = (int)$pdo->lastInsertId(); }
                $auditAction = $existing ? "marketplace.update" : "marketplace.create";
                $details = ["name" => $product["name"], "category" => $product["category"], "quantity" => $quantity, "price" => $product["price"]];
                $notice = "saved";
            } elseif (in_array($action, ["approve", "decline"], true)) {
                if ($existing["category"] !== "Preloved Items" || $existing["archived_at"] !== null ||
                    ($action === "approve" && $existing["status"] !== "pending") ||
                    ($action === "decline" && !in_array($existing["status"], ["pending", "approved"], true))) {
                    throw new DomainException("This listing is not eligible for that review action.");
                }
                $stmt = $pdo->prepare("SELECT role FROM users WHERE id = :id FOR UPDATE");
                $stmt->execute(["id" => $existing["seller_id"]]);
                if ($stmt->fetchColumn() !== "student") { throw new DomainException("The seller is no longer a student account."); }
                $status = $action === "approve" ? "approved" : "declined";
                $stmt = $pdo->prepare("UPDATE marketplace_products SET status=:status, reviewed_by=:reviewer,
                    reviewed_at=NOW(), decline_reason=:reason WHERE id=:id");
                $stmt->execute(["status" => $status, "reviewer" => $adminId, "reason" => $action === "decline" ? $reason : null, "id" => $id]);
                $message = "Your listing '" . $existing["name"] . "' was " . $status . ".";
                if ($action === "decline") { $message .= " Reason: " . $reason; }
                createNotification($pdo, (int)$existing["seller_id"], "Marketplace Listing " . ucfirst($status), $message,
                    "marketplace_" . $status, "/OneDolphins/my_listings.php");
                $auditAction = "marketplace." . $action;
                $details = ["name" => $existing["name"], "seller_id" => (int)$existing["seller_id"], "status" => $status];
                if ($action === "decline") { $details["reason"] = $reason; }
                $notice = $status;
            } else {
                if (!in_array($existing["category"], $officialCategories, true)) {
                    throw new DomainException("Student withdrawals cannot be restored by administrators.");
                }
                $archiving = $action === "archive";
                if ($archiving === ($existing["archived_at"] !== null)) { throw new DomainException("The product already has that visibility status."); }
                if (!$archiving && $existing["category"] === "Organization Merchandise") {
                    $stmt = $pdo->prepare("SELECT id FROM organizations WHERE id=:id AND archived_at IS NULL FOR UPDATE");
                    $stmt->execute(["id" => $existing["organization_id"]]);
                    if (!$stmt->fetchColumn()) { throw new DomainException("Restore the associated organization first."); }
                }
                $pdo->prepare($archiving ? "UPDATE marketplace_products SET archived_at=NOW() WHERE id=:id" :
                    "UPDATE marketplace_products SET archived_at=NULL WHERE id=:id")->execute(["id" => $id]);
                $auditAction = "marketplace." . $action;
                $details = ["name" => $existing["name"]];
                $notice = $archiving ? "archived" : "restored";
            }
            writeAudit($pdo, $adminId, $auditAction, "marketplace_product", (int)$id, $details);
            $pdo->commit();
            if ($newImage !== null && $oldImage !== $newImage) { deleteProductImage($oldImage); }
            header("Location: marketplace.php?notice=" . $notice, true, 303);
            exit;
        } catch (DomainException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            deleteProductImage($newImage);
            $errors[] = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            deleteProductImage($newImage);
            error_log($ex->getMessage());
            $errors[] = "Could not complete the marketplace change. Please try again.";
        }
    }
}
$products = $pdo->query("SELECT p.*, u.first_name, u.last_name, o.name AS organization_name
    FROM marketplace_products p JOIN users u ON u.id=p.seller_id LEFT JOIN organizations o ON o.id=p.organization_id
    ORDER BY (p.status='pending' AND p.archived_at IS NULL) DESC, p.created_at DESC, p.id DESC")->fetchAll();
$messages = ["saved" => "Official product saved successfully.", "approved" => "Listing approved. The seller has been notified.",
    "declined" => "Listing declined. The seller has been notified.", "archived" => "Product archived.", "restored" => "Product restored."];
$notice = $_GET["notice"] ?? "";
$pending = array_filter($products, fn($p) => $p["category"] === "Preloved Items" && $p["status"] === "pending" && $p["archived_at"] === null);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Marketplace | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=13">
    <link rel="stylesheet" href="/OneDolphins/assets/css/dashboard.css?v=13">
    <style>
        .market-admin-message { padding:14px; margin:16px 0; border-radius:8px; background:#ecfdf5; color:#166534; }
        .market-admin-error { background:#fef2f2; color:#991b1b; }
        .market-admin-note { color:#475569; margin:10px 0 18px; line-height:1.6; }
        .market-admin-list { display:grid; gap:16px; }
        .market-admin-item { border:1px solid #dbe3ef; border-radius:10px; padding:20px; overflow-wrap:anywhere; }
        .market-admin-item h3 { color:#07138a; margin:8px 0; }
        .market-admin-item p { line-height:1.6; margin:7px 0; }
        .market-admin-item .admin-form { margin:12px 0 0; }
        .market-admin-item .admin-form-actions { flex-wrap:wrap; }
        .market-admin-status { font-weight:700; color:#475569; }
        .market-admin-status.pending { color:#92400e; }
        .market-admin-status.approved { color:#15803d; }
        .market-admin-status.declined { color:#b91c1c; }
    </style>
    <link rel="stylesheet" href="/OneDolphins/assets/css/marketplace-images.css?v=1">
</head>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php
    $adminSidebarPage = "marketplace.php";
    require __DIR__ . "/../includes/admin_sidebar.php";
    ?>
    <main class="dashboard-main">
        <section class="admin-welcome"><h1>Manage Marketplace</h1><p>Manage official merchandise and review student listings.</p></section>
        <?php if (is_string($notice) && isset($messages[$notice])): ?>
            <div class="market-admin-message" role="status"><?= e($messages[$notice]) ?></div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="market-admin-message market-admin-error" role="alert"><?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?></div>
        <?php endif; ?>
        <section class="admin-section" id="review">
            <h2>Student Listings for Review (<?= count($pending) ?>)</h2>
            <p class="market-admin-note">Review pending products below. Approved student listings can also be declined if they violate the rules.</p>
            <?php if (!$pending): ?><p>No pending student listings.</p><?php else: ?><div class="market-admin-list">
                <?php foreach ($pending as $p): ?>
                    <article class="market-admin-item">
                        <span class="market-admin-status pending">Pending</span>
                        <h3><?= e($p["name"]) ?></h3>
                        <?php if ($photo = productImageUrl($p)): ?><img class="product-image-preview" src="<?= e($photo) ?>" alt="<?= e($p["name"]) ?>"><?php endif; ?>
                        <p>Seller: <?= e($p["first_name"] . " " . $p["last_name"]) ?></p>
                        <p>₱<?= number_format((float)$p["price"],2) ?> · Quantity: <?= (int)$p["quantity"] ?> · <?= e($p["item_condition"]) ?></p>
                        <p><?= nl2br(e($p["description"])) ?></p>
                        <form method="POST" class="admin-form">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["admin_csrf"]) ?>">
                            <input type="hidden" name="id" value="<?= (int)$p["id"] ?>">
                            <input type="hidden" name="version" value="<?= e(productVersion($p)) ?>">
                            <div class="form-group"><label for="reason-<?= (int)$p["id"] ?>">Decline reason (required only when declining)</label><textarea id="reason-<?= (int)$p["id"] ?>" name="reason" maxlength="500" rows="2"></textarea></div>
                            <div class="admin-form-actions"><button name="action" value="approve" class="admin-primary-btn" type="submit">Approve</button><button name="action" value="decline" class="admin-secondary-btn" type="submit">Decline</button></div>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div><?php endif; ?>
        </section>
        <section class="admin-section" id="official-form">
            <h2><?= $editing ? "Edit Official Product" : "Create Official Product" ?></h2>
            <p class="market-admin-note">Official products are approved immediately. Select an active organization for organization merchandise.</p>
            <form method="POST" enctype="multipart/form-data" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["admin_csrf"]) ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= e($product["id"]) ?>">
                <input type="hidden" name="version" value="<?= e($version) ?>">
                <div class="form-group"><label for="name">Product Name *</label><input id="name" name="name" required maxlength="150" value="<?= e($product["name"]) ?>"></div>
                <div class="form-row">
                    <div class="form-group"><label for="category">Category *</label><select id="category" name="category" required><?php foreach ($officialCategories as $cat): ?><option value="<?= e($cat) ?>" <?= $product["category"] === $cat ? "selected" : "" ?>><?= e($cat) ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label for="organization_id">Organization (merchandise only)</label><select id="organization_id" name="organization_id"><option value="">Select organization</option><?php foreach ($orgs as $org): ?><option value="<?= (int)$org["id"] ?>" <?= (string)$product["organization_id"] === (string)$org["id"] ? "selected" : "" ?>><?= e($org["name"]) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="form-group"><label for="description">Description *</label><textarea id="description" name="description" rows="5" maxlength="5000" required><?= e($product["description"]) ?></textarea></div>
                <div class="form-row">
                    <div class="form-group"><label for="price">Price (PHP) *</label><input type="number" id="price" name="price" min="0.01" max="99999999.99" step="0.01" required value="<?= e($product["price"]) ?>"></div>
                    <div class="form-group"><label for="quantity">Available Quantity *</label><input type="number" id="quantity" name="quantity" min="0" max="9999" step="1" required value="<?= e($product["quantity"]) ?>"></div>
                </div>
                <div class="form-group"><label for="item_condition">Condition *</label><select id="item_condition" name="item_condition" required><?php foreach ($conditions as $condition): ?><option value="<?= e($condition) ?>" <?= $product["item_condition"] === $condition ? "selected" : "" ?>><?= e($condition) ?></option><?php endforeach; ?></select></div>
                <div class="form-group">
                    <label for="image">Product Image</label>
                    <?php if ($editing && ($preview = productImageUrl($product))): ?>
                        <img class="product-image-preview" src="<?= e($preview) ?>" alt="Current product image">
                    <?php endif; ?>
                    <input type="file" id="image" name="image" accept="image/png,image/jpeg">
                    <small class="product-image-note">PNG or JPEG, up to 2 MB and 2048 × 2048 pixels. Leave blank to keep the existing image.</small>
                </div>
                <div class="admin-form-actions"><button class="admin-primary-btn" type="submit"><?= $editing ? "Update Product" : "Create Product" ?></button><?php if ($editing): ?><a class="admin-secondary-btn" href="marketplace.php#official-form">Cancel</a><?php endif; ?></div>
            </form>
        </section>
        <section class="admin-section">
            <h2>All Products (<?= count($products) ?>)</h2>
            <div class="admin-table-wrap"><table class="admin-table">
                <thead><tr><th>Product</th><th>Category / Seller</th><th>Price / Stock</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($products as $p): ?>
                    <?php $official = in_array($p["category"], $officialCategories, true); $archived = $p["archived_at"] !== null; ?>
                    <tr>
                        <td><?php if ($photo = productImageUrl($p)): ?><img class="product-image-preview" src="<?= e($photo) ?>" alt="<?= e($p["name"]) ?>"><?php endif; ?><?= e($p["name"]) ?><br><small><?= e($p["item_condition"]) ?></small></td>
                        <td><?= e($p["category"]) ?><br><small><?= e($p["category"] === "University Store" ? "University Store" : ($official ? ($p["organization_name"] ?: "Organization") : $p["first_name"] . " " . $p["last_name"])) ?></small></td>
                        <td>₱<?= number_format((float)$p["price"],2) ?><br><?= (int)$p["quantity"] ?> available</td>
                        <td><span class="market-admin-status <?= e($p["status"]) ?>"><?= e($archived ? ($official ? "Archived" : "Withdrawn") : ucfirst($p["status"])) ?></span><?php if ($p["status"] === "declined"): ?><br><small><?= e($p["decline_reason"]) ?></small><?php endif; ?></td>
                        <td>
                            <?php if ($official): ?>
                                <div class="admin-actions">
                                    <?php if (!$archived): ?><a class="admin-secondary-btn" href="marketplace.php?edit=<?= (int)$p["id"] ?>#official-form">Edit</a><?php endif; ?>
                                    <form method="POST" onsubmit="return confirm('Change product visibility?');">
                                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION["admin_csrf"]) ?>"><input type="hidden" name="id" value="<?= (int)$p["id"] ?>"><input type="hidden" name="version" value="<?= e(productVersion($p)) ?>"><input type="hidden" name="action" value="<?= $archived ? "restore" : "archive" ?>">
                                        <button type="submit" class="admin-secondary-btn"><?= $archived ? "Restore" : "Archive" ?></button>
                                    </form>
                                </div>
                            <?php elseif (!$archived && $p["status"] === "pending"): ?>
                                <a class="admin-secondary-btn" href="#review">Review above</a>
                            <?php elseif (!$archived && $p["status"] === "approved"): ?>
                                <details><summary>Decline listing</summary><form method="POST" class="admin-form">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION["admin_csrf"]) ?>"><input type="hidden" name="id" value="<?= (int)$p["id"] ?>"><input type="hidden" name="version" value="<?= e(productVersion($p)) ?>"><input type="hidden" name="action" value="decline">
                                    <div class="form-group"><label for="remove-<?= (int)$p["id"] ?>">Reason *</label><textarea id="remove-<?= (int)$p["id"] ?>" name="reason" required maxlength="500" rows="2"></textarea></div><button class="admin-secondary-btn" type="submit">Decline</button>
                                </form></details>
                            <?php else: ?><span>No action</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$products): ?><tr><td colspan="5">No products found.</td></tr><?php endif; ?>
                </tbody>
            </table></div>
        </section>
    </main>
</div>
</body>
</html>
