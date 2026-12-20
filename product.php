<?php
require_once 'db.php';
require_once 'cosmos.php';

$cosmos   = new CosmosClient();
$id       = trim($_GET['id'] ?? '');
$catHint  = trim($_GET['category'] ?? '');
$isAdmin  = isset($_SESSION['user_id']) && (($_SESSION['role'] ?? '') === 'admin');

if ($id === '') {
    header("Location: index.php");
    exit();
}

$product = $cosmos->getProductById($id, $catHint !== '' ? $catHint : null);
if (!$product) {
    header("Location: index.php");
    exit();
}

$stock = (int)($product['stock'] ?? 0);
$price = (float)($product['price'] ?? 0);
$exVat = $price / 1.20;

// Check wishlist status
$inWishlist = false;
if (isset($_SESSION['user_id']) && !$isAdmin) {
    $wStmt = $pdo->prepare("SELECT 1 FROM Wishlist WHERE user_id = ? AND product_id = ?");
    $wStmt->execute([$_SESSION['user_id'], $product['id']]);
    $inWishlist = (bool)$wStmt->fetchColumn();
}

// Fetch up to 3 related products in the same department
$allProducts = $cosmos->getProductsByCategory($product['category']);
$related = array_values(array_filter($allProducts, function ($p) use ($product) {
    return ($p['id'] !== $product['id']) && strcasecmp($p['category'] ?? '', $product['category'] ?? '') === 0;
}));
$related = array_slice($related, 0, 3);

// Parse bullet specs
$specLines = array_filter(array_map('trim', explode('•', $product['specs'] ?? '')));

$pageTitle = $product['name'] . ' – CloudCart';
require_once 'header.php';
?>
<div class="container my-4 flex-grow-1">
    <!-- Breadcrumb Navigation -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb small">
            <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Storefront</a></li>
            <li class="breadcrumb-item"><a href="index.php?category=<?= urlencode($product['category']) ?>" class="text-decoration-none"><?= htmlspecialchars($product['category']) ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= htmlspecialchars($product['name']) ?></li>
        </ol>
    </nav>

    <!-- Main Product Showcase Card -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-5">
        <div class="row g-0">
            <div class="col-lg-6 bg-light d-flex align-items-center justify-content-center p-4 p-lg-5 position-relative">
                <span class="badge bg-dark position-absolute top-0 start-0 m-4 fs-6"><?= htmlspecialchars($product['category']) ?></span>
                <img src="<?= htmlspecialchars($product['image'] ?? '') ?>"
                     alt="<?= htmlspecialchars($product['name']) ?>"
                     class="img-fluid rounded-4 shadow-sm"
                     style="max-height: 430px; width: 100%; object-fit: cover;">
            </div>

            <div class="col-lg-6 p-4 p-lg-5 d-flex flex-column">
                <div class="text-muted small mb-1">SKU: <code><?= htmlspecialchars($product['id']) ?></code></div>
                <h2 class="fw-bold mb-2"><?= htmlspecialchars($product['name']) ?></h2>

                <div class="d-flex align-items-center gap-3 mb-4">
                    <?php if ($stock > 5): ?>
                        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                            <i class="bi bi-check-circle-fill me-1"></i>In Stock – <?= $stock ?> units ready for UK dispatch
                        </span>
                    <?php elseif ($stock > 0): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-3 py-2">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>Low Stock – Only <?= $stock ?> left
                        </span>
                    <?php else: ?>
                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2">
                            <i class="bi bi-x-circle-fill me-1"></i>Currently Out of Stock
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Pricing Block -->
                <div class="bg-light rounded-4 p-3 mb-4 border">
                    <div class="d-flex align-items-baseline gap-2">
                        <span class="display-6 fw-bold text-dark">£<?= number_format($price, 2) ?></span>
                        <span class="text-muted small">inc. UK VAT (20%)</span>
                    </div>
                    <div class="text-muted small">£<?= number_format($exVat, 2) ?> ex. VAT &bull; <?= $price >= 50 ? '<span class="text-success fw-semibold">Qualifies for FREE Next-Day UK Delivery</span>' : '£4.99 Royal Mail Tracked 24' ?></div>
                </div>

                <!-- Technical Specifications -->
                <h6 class="fw-bold text-uppercase small text-muted mb-2">Key Hardware Specifications</h6>
                <ul class="list-group list-group-flush mb-4">
                    <?php foreach ($specLines as $line): ?>
                        <li class="list-group-item px-0 py-2 d-flex align-items-center gap-2 border-light">
                            <i class="bi bi-cpu text-info"></i>
                            <span><?= htmlspecialchars($line) ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <!-- Purchase & Wishlist Actions -->
                <div class="mt-auto pt-3 border-top">
                    <?php if ($isAdmin): ?>
                        <a href="admin.php?dept=<?= urlencode($product['category']) ?>" class="btn btn-warning w-100 fw-semibold py-2">
                            <i class="bi bi-pencil-square me-1"></i>Edit Product in Admin Portal
                        </a>
                    <?php elseif ($stock > 0): ?>
                        <div class="d-flex gap-2">
                            <form method="POST" action="cart_action.php" class="flex-grow-1 d-flex gap-2">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="set_add">
                                <input type="hidden" name="product_id" value="<?= htmlspecialchars($product['id']) ?>">
                                <input type="hidden" name="redirect" value="cart.php">
                                <input type="number" name="qty" value="1" min="1" max="<?= $stock ?>" class="form-control" style="width: 85px;" aria-label="Quantity">
                                <button type="submit" class="btn btn-dark flex-grow-1 fw-semibold py-2">
                                    <i class="bi bi-bag-plus-fill me-2"></i>Add to Basket
                                </button>
                            </form>

                            <?php if (isset($_SESSION['user_id'])): ?>
                                <form method="POST" action="wishlist_action.php">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="product_id" value="<?= htmlspecialchars($product['id']) ?>">
                                    <input type="hidden" name="category" value="<?= htmlspecialchars($product['category']) ?>">
                                    <input type="hidden" name="redirect" value="product.php?id=<?= urlencode($product['id']) ?>&category=<?= urlencode($product['category']) ?>">
                                    <button type="submit" class="btn btn-outline-secondary h-100 px-3" title="<?= $inWishlist ? 'Remove from Wishlist' : 'Save to Wishlist' ?>">
                                        <i class="bi <?= $inWishlist ? 'bi-heart-fill text-danger' : 'bi-heart' ?> fs-5"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-secondary flex-grow-1 py-2" disabled>Currently Unavailable</button>
                            <?php if (isset($_SESSION['user_id'])): ?>
                                <form method="POST" action="wishlist_action.php">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="product_id" value="<?= htmlspecialchars($product['id']) ?>">
                                    <input type="hidden" name="category" value="<?= htmlspecialchars($product['category']) ?>">
                                    <input type="hidden" name="redirect" value="product.php?id=<?= urlencode($product['id']) ?>&category=<?= urlencode($product['category']) ?>">
                                    <button type="submit" class="btn btn-outline-secondary h-100 px-3" title="<?= $inWishlist ? 'Remove from Wishlist' : 'Save to Wishlist' ?>">
                                        <i class="bi <?= $inWishlist ? 'bi-heart-fill text-danger' : 'bi-heart' ?> fs-5"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- UK Retail Guarantees -->
                <div class="row g-2 mt-4 pt-3 border-top small text-muted">
                    <div class="col-4"><i class="bi bi-truck text-info me-1"></i>Next-Day UK Courier</div>
                    <div class="col-4"><i class="bi bi-shield-check text-info me-1"></i>2-Year UK Warranty</div>
                    <div class="col-4"><i class="bi bi-arrow-return-left text-info me-1"></i>30-Day UK Returns</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Related Products in Same Department -->
    <?php if (!empty($related)): ?>
        <h4 class="fw-bold mb-3">More in <?= htmlspecialchars($product['category']) ?></h4>
        <div class="row g-4">
            <?php foreach ($related as $rel): ?>
            <div class="col-md-4">
                <div class="card product-card h-100 shadow-sm">
                    <a href="product.php?id=<?= urlencode($rel['id']) ?>&category=<?= urlencode($rel['category']) ?>" class="product-link">
                        <img src="<?= htmlspecialchars($rel['image'] ?? '') ?>" class="card-img-top product-img" alt="<?= htmlspecialchars($rel['name']) ?>">
                    </a>
                    <div class="card-body d-flex flex-column">
                        <h6 class="fw-bold mb-1">
                            <a href="product.php?id=<?= urlencode($rel['id']) ?>&category=<?= urlencode($rel['category']) ?>" class="product-link">
                                <?= htmlspecialchars($rel['name']) ?>
                            </a>
                        </h6>
                        <p class="text-muted small mb-3"><?= htmlspecialchars($rel['specs'] ?? '') ?></p>
                        <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">
                            <span class="fw-bold fs-5">£<?= number_format((float)$rel['price'], 2) ?></span>
                            <a href="product.php?id=<?= urlencode($rel['id']) ?>&category=<?= urlencode($rel['category']) ?>" class="btn btn-outline-dark btn-sm">View Details</a>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
