<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/product_images.php";

require_once __DIR__ . "/includes/reservations.php";
$activePage = "marketplace";
$flash = takeReservationFlash();

// Verify student access.
$userStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = :id"
);

$userStmt->execute([
    "id" => (int) $_SESSION["user_id"]
]);

if ($userStmt->fetchColumn() !== "student") {
    http_response_code(403);
    exit("Access Denied.");
}

// Validate product ID.
$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if (!$id) {
    http_response_code(404);
    exit("Product not found.");
}

// Retrieve approved product information.
$stmt = $pdo->prepare(
    "SELECT p.*, u.first_name, u.last_name,
            o.name AS organization_name
     FROM marketplace_products p
     JOIN users u ON u.id = p.seller_id
     LEFT JOIN organizations o
         ON o.id = p.organization_id
     WHERE p.id = :id
     AND p.status = 'approved'
     AND p.archived_at IS NULL
        AND (p.category <> 'Organization Merchandise' OR (o.id IS NOT NULL AND o.archived_at IS NULL))
     LIMIT 1"
);

$stmt->execute([
    "id" => $id
]);

$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    exit("Product not found.");
}

// Determine the seller name.
if ($product["category"] === "University Store") {

    $seller = "University Store";

} elseif ($product["category"] === "Organization Merchandise") {

    $seller = $product["organization_name"]
        ?: "University Organization";

} else {

    $seller = $product["first_name"]
        . " " . $product["last_name"];

}

// Escape HTML output.
function e($value) {
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= e($product["name"]) ?> | OneDolphins
    </title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=10">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css?v=14">
    <link rel="stylesheet" href="/OneDolphins/assets/css/marketplace-images.css?v=1">
    <link rel="stylesheet" href="/OneDolphins/assets/css/reservations.css?v=1">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <a href="marketplace.php" class="back-link">

            &larr; Back to Marketplace

        </a>

        <?php if ($flash): ?>
            <div class="reservation-message <?= $flash['error'] ? 'reservation-error' : '' ?>" role="status"><?= e($flash['message']) ?></div>
        <?php endif; ?>
        <article class="details-card product-details-card">

            <div class="marketplace-placeholder
                        product-details-placeholder">
                <?php if ($photo = productImageUrl($product)): ?>
                    <img class="marketplace-product-image" src="<?= e($photo) ?>" alt="<?= e($product["name"]) ?>">
                <?php else: ?>
                    OneDolphins Marketplace
                <?php endif; ?>
            </div>

            <div class="details-body">

                <span class="details-category">

                    <?= e($product["category"]) ?>

                </span>

                <h1><?= e($product["name"]) ?></h1>

                <strong class="marketplace-price">

                    ₱<?= number_format(
                        (float) $product["price"], 2
                    ) ?>

                </strong>

                <div class="details-meta">

                    <p>
                        <strong>Seller:</strong>
                        <?= e($seller) ?>
                    </p>

                    <p>
                        <strong>Condition:</strong>
                        <?= e($product["item_condition"]) ?>
                    </p>

                    <p>
                        <strong>Availability:</strong>

                        <?php if ((int) $product["quantity"] > 0): ?>

                            <span class="marketplace-stock">

                                <?= (int) $product["quantity"] ?>
                                available

                            </span>

                        <?php else: ?>

                            <span class="marketplace-sold-out">

                                Out of stock

                            </span>

                        <?php endif; ?>

                    </p>

                </div>

                <hr class="details-divider">

                <h2>Product Description</h2>

                <div class="details-description">

                    <?= nl2br(e($product["description"])) ?>

                </div>
                <hr class="details-divider">
                <?php if ((int)$product['seller_id'] === (int)$_SESSION['user_id']): ?>
                    <p>You cannot reserve your own product.</p>
                <?php elseif ((int)$product['quantity'] < 1): ?>
                    <p class="marketplace-sold-out">Out of stock. Reservations are unavailable.</p>
                <?php else: ?>
                    <form method="POST" action="reserve_product.php" class="reservation-form" id="reservation-form">
                        <input type="hidden" name="csrf_token" value="<?= e(reservationCsrf()) ?>">
                        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                        <input type="hidden" name="reservation_code" value="<?= e(bin2hex(random_bytes(16))) ?>">
                        <input type="hidden" name="expected_price" value="<?= e($product['price']) ?>">
                        <label for="reservation-quantity">Reservation Quantity</label>
                        <input type="number" name="quantity" id="reservation-quantity" min="1" max="<?= min(9999, (int)$product['quantity']) ?>" value="1" step="1" required>
                        <div class="reservation-total">Total: <strong id="reservation-total" aria-live="polite">₱<?= number_format((float)$product['price'], 2) ?></strong></div>
                        <button type="submit" class="event-register-btn">Reserve Product</button>
                        <small>Payment upon pickup. Reservation is subject to confirmation.</small>
                    </form>
                    <script>
                        const quantity = document.getElementById('reservation-quantity');
                        const total = document.getElementById('reservation-total');
                        const price = <?= json_encode((float)$product['price']) ?>;
                        quantity.addEventListener('input', () => {
                            const value = Number(quantity.value);
                            total.textContent = quantity.validity.valid && Number.isInteger(value)
                                ? new Intl.NumberFormat('en-PH', {style: 'currency', currency: 'PHP'}).format(price * value)
                                : '—';
                        });
                    </script>
                <?php endif; ?>

            </div>

        </article>

    </main>

</div>

</body>
</html>