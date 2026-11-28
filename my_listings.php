<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/product_images.php";
require_once __DIR__ . "/includes/reservations.php";

$activePage = "marketplace";
$userId = (int) $_SESSION["user_id"];
$stmt = $pdo->prepare("SELECT role FROM users WHERE id = :id");
$stmt->execute(["id" => $userId]);
if ($stmt->fetchColumn() !== "student") {
    http_response_code(403);
    exit("Access Denied.");
}
if (empty($_SESSION["marketplace_csrf"])) {
    $_SESSION["marketplace_csrf"] = bin2hex(random_bytes(32));
}
function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}
function postText($key) {
    $value = $_POST[$key] ?? "";
    return is_string($value) ? trim($value) : "";
}
function listingId($value) {
    return filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
}
function ownedListing($pdo, $id, $userId, $lock = false) {
    $sql = "SELECT * FROM marketplace_products
            WHERE id = :id AND seller_id = :seller
            AND category = 'Preloved Items' AND archived_at IS NULL";
    if ($lock) { $sql .= " FOR UPDATE"; }
    $stmt = $pdo->prepare($sql);
    $stmt->execute(["id" => $id, "seller" => $userId]);
    return $stmt->fetch();
}
$conditions = ["New", "Like New", "Good", "Fair"];
$errors = [];
$editing = false;
$listingVersion = "";
$product = ["id" => "", "name" => "", "description" => "", "price" => "", "quantity" => 1, "item_condition" => "Good"];

if ($_SERVER["REQUEST_METHOD"] === "GET" && isset($_GET["edit"])) {
    $id = listingId($_GET["edit"]);
    $record = $id ? ownedListing($pdo, $id, $userId) : false;
    if (!$record) { http_response_code(404); exit("Listing not found."); }
    $product = $record;
    $listingVersion = hash("sha256", serialize($record));
    $editing = true;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    if (!is_string($token) || !hash_equals($_SESSION["marketplace_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid request token.");
    }
    $action = postText("action");
    $rawId = $_POST["id"] ?? null;
    $id = listingId($rawId);
    if (!in_array($action, ["save", "withdraw"], true) ||
        ($rawId !== "" && !$id) || ($action === "withdraw" && !$id)) {
        http_response_code(400);
        exit("Invalid request.");
    }
    if ($action === "save") {
        $editing = (bool) $id;
        $listingVersion = postText("listing_version");
        $product = [
            "id" => $id ?: "", "name" => postText("name"),
            "description" => postText("description"), "price" => postText("price"),
            "quantity" => postText("quantity"), "item_condition" => postText("item_condition")
        ];
        if ($editing && !ownedListing($pdo, $id, $userId)) {
            http_response_code(404); exit("Listing not found.");
        }
        if ($product["name"] === "" || mb_strlen($product["name"], "UTF-8") > 150) {
            $errors[] = "Enter a product name of up to 150 characters.";
        }
        if ($product["description"] === "" || mb_strlen($product["description"], "UTF-8") > 5000) {
            $errors[] = "Enter a description of up to 5,000 characters.";
        }
        if (!preg_match('/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/', $product["price"]) || (float) $product["price"] <= 0) {
            $errors[] = "Enter a positive price with at most two decimal places.";
        }
        $quantity = filter_var($product["quantity"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 9999]]);
        if ($quantity === false) { $errors[] = "Quantity must be a whole number from 1 to 9,999."; }
        if (!in_array($product["item_condition"], $conditions, true)) { $errors[] = "Select a valid item condition."; }
    }
    if (!$errors) {
        $newImage = null;
        $oldImage = null;
        try {
            $pdo->beginTransaction();
            $existing = $id ? ownedListing($pdo, $id, $userId, true) : false;
            if ($id && !$existing) {
                $pdo->rollBack(); http_response_code(404); exit("Listing not found.");
            }
            if ($existing) {
                ensureNoActiveReservations($pdo, (int)$id);
                if ($action === "save" && !hash_equals(hash("sha256", serialize($existing)), $listingVersion)) {
                    throw new DomainException("This listing has changed. Reopen Edit before saving.");
                }
            }
            if ($action === "withdraw") {
                $stmt = $pdo->prepare("UPDATE marketplace_products SET archived_at = NOW()
                    WHERE id = :id AND seller_id = :seller AND category = 'Preloved Items' AND archived_at IS NULL");
                $stmt->execute(["id" => $id, "seller" => $userId]);
                $notice = "withdrawn";
            } else {
                $oldImage = $existing["image"] ?? null;
                $newImage = storeProductImage();
                $params = ["image" => $newImage ?? $oldImage, "seller" => $userId, "name" => $product["name"], "description" => $product["description"],
                    "price" => $product["price"], "quantity" => $quantity, "condition" => $product["item_condition"]];
                if ($editing) {
                    $params["id"] = $id;
                    $sql = "UPDATE marketplace_products SET name = :name, description = :description,
                        price = :price, quantity = :quantity, item_condition = :condition, image = :image,
                        status = 'pending', reviewed_by = NULL, reviewed_at = NULL, decline_reason = NULL
                        WHERE id = :id AND seller_id = :seller AND category = 'Preloved Items' AND archived_at IS NULL";
                } else {
                    $sql = "INSERT INTO marketplace_products (seller_id, name, description, category, price, quantity, item_condition, image, status)
                        VALUES (:seller, :name, :description, 'Preloved Items', :price, :quantity, :condition, :image, 'pending')";
                }
                $pdo->prepare($sql)->execute($params);
                $notice = "submitted";
            }
            $pdo->commit();
            if ($newImage !== null && $oldImage !== $newImage) { deleteProductImage($oldImage); }
            header("Location: my_listings.php?notice=" . $notice, true, 303);
            exit;
        } catch (DomainException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            deleteProductImage($newImage);
            $errors[] = $ex->getMessage();
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            deleteProductImage($newImage);
            error_log($ex->getMessage());
            $errors[] = "Could not save your listing. Please try again.";
        }
    }
}
$stmt = $pdo->prepare("SELECT * FROM marketplace_products WHERE seller_id = :seller AND category = 'Preloved Items' ORDER BY created_at DESC, id DESC");
$stmt->execute(["seller" => $userId]);
$listings = $stmt->fetchAll();
$messages = ["submitted" => "Listing submitted for administrator approval.", "withdrawn" => "Listing withdrawn successfully."];
$notice = $_GET["notice"] ?? "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Listings | OneDolphins</title>
    <link rel="stylesheet" href="/OneDolphins/assets/css/style.css?v=12">
    <link rel="stylesheet" href="/OneDolphins/assets/css/dashboard.css?v=12">
    <style>
        .listing-message { padding: 14px; border-radius: 8px; margin: 15px 0; background: #ecfdf5; color: #166534; }
        .listing-error { background: #fef2f2; color: #991b1b; }
        .listing-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-top: auto; }
        .listing-actions form { margin: 0; }
        .listing-actions button { cursor: pointer; }
        .listing-state { font-weight: 700; }
        .listing-state.pending { color: #92400e; }
        .listing-state.approved { color: #15803d; }
        .listing-state.declined { color: #b91c1c; }
        .listing-state.withdrawn { color: #64748b; }
        .listing-note { margin: 10px 0 18px; line-height: 1.6; color: #475569; }
    </style>
    <link rel="stylesheet" href="/OneDolphins/assets/css/marketplace-images.css?v=1">
</head>
<body class="dashboard-page">
<div class="dashboard-layout">
    <?php include __DIR__ . "/includes/sidebar.php"; ?>
    <main class="dashboard-main">
        <a class="back-link" href="marketplace.php">&larr; Back to Marketplace</a>
        <section class="module-banner">
            <h2>My Listings</h2>
            <p>Sell preloved items to fellow students and track your submissions.</p>
        </section>
        <div class="marketplace-toolbar">

            <a href="/OneDolphins/seller_reservations.php"
            class="event-register-btn">

                Incoming Reservations

            </a>

        </div>
        <?php if (is_string($notice) && isset($messages[$notice])): ?>
            <div class="listing-message" role="status"><?= e($messages[$notice]) ?></div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="listing-message listing-error" role="alert">
                <?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?>
            </div>
        <?php endif; ?>
        <section class="admin-section">
            <h2><?= $editing ? "Edit Product" : "Post a Product" ?></h2>
            <p class="listing-note">Category: Preloved Items. All new and edited listings require administrator approval.</p>
            <form method="POST" enctype="multipart/form-data" class="admin-form">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION["marketplace_csrf"]) ?>">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="<?= e($product["id"]) ?>">
                <input type="hidden" name="listing_version" value="<?= e($listingVersion) ?>">
                <div class="form-group">
                    <label for="name">Product Name *</label>
                    <input id="name" name="name" maxlength="150" required value="<?= e($product["name"]) ?>">
                </div>
                <div class="form-group">
                    <label for="description">Description *</label>
                    <textarea id="description" name="description" maxlength="5000" rows="5" required><?= e($product["description"]) ?></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="price">Price (PHP) *</label>
                        <input type="number" id="price" name="price" min="0.01" max="99999999.99" step="0.01" required value="<?= e($product["price"]) ?>">
                    </div>
                    <div class="form-group">
                        <label for="quantity">Quantity *</label>
                        <input type="number" id="quantity" name="quantity" min="1" max="9999" required value="<?= e($product["quantity"]) ?>">
                    </div>
                </div>
                <div class="form-group">
                    <label for="item_condition">Item Condition *</label>
                    <select id="item_condition" name="item_condition" required>
                        <?php foreach ($conditions as $condition): ?>
                            <option value="<?= e($condition) ?>" <?= $product["item_condition"] === $condition ? "selected" : "" ?>><?= e($condition) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="image">Product Image</label>
                    <?php if ($editing && ($preview = productImageUrl($product))): ?>
                        <img class="product-image-preview" src="<?= e($preview) ?>" alt="Current product image">
                    <?php endif; ?>
                    <input type="file" id="image" name="image" accept="image/png,image/jpeg">
                    <small class="product-image-note">PNG or JPEG, up to 2 MB and 2048 × 2048 pixels. Leave blank to keep the existing image.</small>
                </div>
                <div class="admin-form-actions">
                    <button type="submit" class="admin-primary-btn"><?= $editing ? "Resubmit for Approval" : "Submit for Approval" ?></button>
                    <?php if ($editing): ?><a href="my_listings.php" class="admin-secondary-btn">Cancel</a><?php endif; ?>
                </div>
            </form>
        </section>
        <section class="dashboard-content" id="my-products">
            <h2>My Products</h2>
            <?php if (!$listings): ?>
                <p>You have not posted any products yet.</p>
            <?php else: ?>
                <div class="marketplace-grid">
                    <?php foreach ($listings as $listing): ?>
                        <?php $state = $listing["archived_at"] !== null ? "withdrawn" : $listing["status"]; ?>
                        <article class="marketplace-card">
                            <div class="marketplace-placeholder">
                            <?php if ($photo = productImageUrl($listing)): ?>
                                <img class="marketplace-product-image" src="<?= e($photo) ?>" alt="<?= e($listing["name"]) ?>">
                            <?php else: ?>
                                OneDolphins Marketplace
                            <?php endif; ?>
                        </div>
                            <div class="marketplace-card-body">
                                <span class="listing-state <?= e($state) ?>"><?= e(ucfirst($state)) ?></span>
                                <h3><?= e($listing["name"]) ?></h3>
                                <strong class="marketplace-price">₱<?= number_format((float) $listing["price"], 2) ?></strong>
                                <p>Quantity: <?= (int) $listing["quantity"] ?></p>
                                <p>Condition: <?= e($listing["item_condition"]) ?></p>
                                <?php if ($state === "declined"): ?>
                                    <p>Reason: <?= e($listing["decline_reason"] ?: "No reason provided.") ?></p>
                                <?php endif; ?>
                                <?php if ($state !== "withdrawn"): ?>
                                    <div class="listing-actions">
                                        <a class="admin-secondary-btn" href="my_listings.php?edit=<?= (int) $listing["id"] ?>">Edit</a>
                                        <form method="POST" onsubmit="return confirm('Withdraw this listing?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["marketplace_csrf"]) ?>">
                                            <input type="hidden" name="action" value="withdraw">
                                            <input type="hidden" name="id" value="<?= (int) $listing["id"] ?>">
                                            <button type="submit" class="admin-secondary-btn">Withdraw</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>
</div>
</body>
</html>
