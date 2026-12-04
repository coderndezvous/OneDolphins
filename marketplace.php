<?php
require_once __DIR__ . "/includes/auth.php";
require_once __DIR__ . "/config/database.php";
require_once __DIR__ . "/includes/product_images.php";

$activePage = "marketplace";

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

// Marketplace categories.
$categories = [
    "All",
    "University Store",
    "Organization Merchandise",
    "Preloved Items"
];

$category = $_GET["category"] ?? "All";

if (!in_array($category, $categories, true)) {
    $category = "All";
}

// Search keyword.
$search = $_GET["search"] ?? "";

$search = is_string($search)
    ? mb_substr(trim($search), 0, 100)
    : "";

// Retrieve approved and active products.
$sql = "SELECT p.*, u.first_name, u.last_name,
               o.name AS organization_name
        FROM marketplace_products p
        JOIN users u ON u.id = p.seller_id
        LEFT JOIN organizations o
            ON o.id = p.organization_id
        WHERE p.status = 'approved'
        AND p.archived_at IS NULL
        AND (p.category <> 'Organization Merchandise' OR (o.id IS NOT NULL AND o.archived_at IS NULL))";

$params = [];

// Category filter.
if ($category !== "All") {
    $sql .= " AND p.category = :category";

    $params["category"] = $category;
}

// Product search.
if ($search !== "") {
    $sql .= " AND (
        p.name LIKE :name_search
        OR p.description LIKE :description_search
    )";

    $params["name_search"] = "%" . $search . "%";
    $params["description_search"] = "%" . $search . "%";
}

$sql .= " ORDER BY p.created_at DESC, p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$products = $stmt->fetchAll();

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

    <title>Marketplace | OneDolphins</title>

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/style.css?v=10">

    <link rel="stylesheet"
          href="/OneDolphins/assets/css/dashboard.css?v=14">
    <link rel="stylesheet" href="/OneDolphins/assets/css/marketplace-images.css?v=15">
</head>

<body class="dashboard-page">

<div class="dashboard-layout">

    <?php include __DIR__ . "/includes/sidebar.php"; ?>

    <main class="dashboard-main">

        <h1 class="page-title">Marketplace</h1>

        <section class="module-banner">

            <h2>Shop the Dolphin Way!</h2>

            <p>
                Discover university essentials,
                organization merchandise, and
                preloved items.
            </p>

        </section>

        <!-- Search bar -->
        <form method="GET"
              action="marketplace.php"
              class="marketplace-search">


            <input type="hidden"
                   name="category"
                   value="<?= e($category) ?>">

            <input type="search"
                   name="search"
                   maxlength="100"
                   aria-label="Search products"
                   placeholder="Search for products..."
                   value="<?= e($search) ?>">

            <button type="submit"
                    class="event-register-btn">

                Search

            </button>

        </form>

        <!-- Category filters and selling buttons -->
        <div class="marketplace-controls">

            <div class="filter-tabs">

                <?php foreach ($categories as $item): ?>

                    <a href="marketplace.php?<?= e(
                        http_build_query([
                            "category" => $item,
                            "search" => $search
                        ])
                    ) ?>"

                    class="filter-btn
                    <?= $category === $item ? 'active' : '' ?>">

                        <?= e($item) ?>

                    </a>

                <?php endforeach; ?>

            </div>

            <div class="marketplace-toolbar">

                <a href="my_listings.php"
                class="event-register-btn">
                    + Sell an Item
                </a>

                <a href="my_listings.php#my-products"
                class="marketplace-secondary-btn">
                    My Listings
                </a>

            </div>

        </div>

        <!-- Product listing -->
        <?php if (!$products): ?>

            <div class="empty-state">

                <h3>No products found</h3>

                <p>
                    Try another category
                    or search keyword.
                </p>

            </div>

        <?php else: ?>

            <section class="marketplace-grid">

                <?php foreach ($products as $product): ?>

                    <?php
                    if ($product["category"] === "University Store") {

                        $seller = "University Store";

                    } elseif ($product["category"] === "Organization Merchandise") {

                        $seller = $product["organization_name"]
                            ?: "University Organization";

                    } else {

                        $seller = $product["first_name"]
                            . " " . $product["last_name"];

                    }
                    ?>

                    <article class="marketplace-card">

                        <div class="marketplace-placeholder">
                            <?php if ($photo = productImageUrl($product)): ?>
                                <img class="marketplace-product-image" src="<?= e($photo) ?>" alt="<?= e($product["name"]) ?>">
                            <?php else: ?>
                                OneDolphins Marketplace
                            <?php endif; ?>
                        </div>

                        <div class="marketplace-card-body">

                            <span class="organization-category">

                                <?= e($product["category"]) ?>

                            </span>

                            <h3><?= e($product["name"]) ?></h3>

                            <p>Seller: <?= e($seller) ?></p>

                            <p>
                                Condition:
                                <?= e($product["item_condition"]) ?>
                            </p>

                            <strong class="marketplace-price">

                                ₱<?= number_format(
                                    (float) $product["price"], 2
                                ) ?>

                            </strong>

                            <?php if ((int) $product["quantity"] > 0): ?>

                                <p class="marketplace-stock">

                                    <?= (int) $product["quantity"] ?>
                                    available

                                </p>

                            <?php else: ?>

                                <p class="marketplace-sold-out">

                                    Out of stock

                                </p>

                            <?php endif; ?>

                            <a class="event-register-btn marketplace-view-btn"
                                href="product_details.php?id=<?= (int) $product["id"] ?>">

                                    View Product

                            </a>

                        </div>

                    </article>

                <?php endforeach; ?>

            </section>

        <?php endif; ?>

    </main>

</div>

</body>
</html>