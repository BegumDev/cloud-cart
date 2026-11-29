<?php
require_once 'db.php';
require_once 'cosmos.php';

$cosmos = new CosmosClient();
$cosmos->seedSampleTechProducts();
$allProducts = $cosmos->getAllProducts();

$search   = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? 'All');
$isAdmin  = (($_SESSION['role'] ?? '') === 'admin');

$products = array_filter($allProducts, function ($p) use ($search, $category) {
    $matchesCat = ($category === 'All' || strcasecmp($p['category'] ?? '', $category) === 0);
    $matchesQ   = ($search === '' || stripos($p['name'] ?? '', $search) !== false || stripos($p['specs'] ?? '', $search) !== false);
    return $matchesCat && $matchesQ;
});

$wishlistIds = [];
if (isset($_SESSION['user_id']) && !$isAdmin) {
    $stmt = $pdo->prepare("SELECT product_id FROM Wishlist WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $wishlistIds = array_column($stmt->fetchAll(), 'product_id');
}

$pageTitle = 'CloudCart – Flagship Computing & Tech Store';
require_once 'header.php';
?>
<div class="container my-4 flex-grow-1">
    <div class="hero-banner p-4 p-md-5 mb-4 shadow-sm">
        <div class="row align-items-center">
            <div class="col-lg-8">
                <span class="badge bg-info text-dark mb-2 fw-semibold">OFFICIAL UK TECH RETAILER</span>
                <h1 class="display-6 fw-bold mb-2">Pro-Grade Hardware. Delivered Tomorrow.</h1>
                <p class="lead text-light opacity-75 mb-4">Explore flagship laptops, studio audio, OLED displays, and custom peripherals—with genuine UK warranties and VAT-inclusive pricing.</p>
                <form method="GET" class="d-flex gap-2" style="max-width: 520px;">
                    <input type="hidden" name="category" value="All">
                    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control form-control-lg" placeholder="Search MacBook, OLED monitors, Sony ANC...">
                    <button type="submit" class="btn btn-info btn-lg fw-semibold px-4"><i class="bi bi-search"></i></button>
                </form>
            </div>
            <div class="col-lg-4 d-none d-lg-block text-end">
                <div class="bg-white bg-opacity-10 rounded-4 p-3 text-start border border-light border-opacity-10">
                    <div class="small text-info fw-bold mb-1"><i class="bi bi-lightning-charge-fill me-1"></i>DISPATCHED FROM UK WAREHOUSE</div>
                    <div class="small text-light opacity-75">Order before 8:00 PM GMT for tracked next-working-day delivery across England, Wales, Scotland &amp; NI.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="fw-bold mb-0">
            <?= $category === 'All' ? 'Featured Hardware' : htmlspecialchars($category) ?>
            <?php if ($search !== ''): ?>
                <span class="text-muted fs-6 fw-normal">matching "<?= htmlspecialchars($search) ?>"</span>
            <?php endif; ?>
        </h4>
        <span class="text-muted small"><?= count($products) ?> product<?= count($products) === 1 ? '' : 's' ?> available</span>
    </div>

    <?php if (empty($products)): ?>
        <div class="card p-5 text-center shadow-sm border-0">
            <h5 class="fw-bold">No products matched your search.</h5>
            <p class="text-muted small">Try clearing your search term or browsing another department.</p>
            <a href="index.php" class="btn btn-dark btn-sm mx-auto" style="width: 160px;">View All Products</a>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($products as $p):
                $inWish  = in_array($p['id'], $wishlistIds, true);
                $stock   = (int)($p['stock'] ?? 0);
                $prodUrl = 'product.php?id=' . urlencode($p['id']) . '&category=' . urlencode($p['category']);
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="card product-card h-100 shadow-sm">
                    <div class="position-relative overflow-hidden">
                        <a href="<?= $prodUrl ?>">
                            <img src="<?= htmlspecialchars($p['image'] ?? '') ?>" class="card-img-top product-img" alt="<?= htmlspecialchars($p['name']) ?>">
                        </a>
                        <span class="badge bg-dark position-absolute top-0 start-0 m-3"><?= htmlspecialchars($p['category']) ?></span>
                        <?php if (isset($_SESSION['user_id']) && !$isAdmin): ?>
                            <form method="POST" action="wishlist_action.php" class="position-absolute top-0 end-0 m-2">
                                <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                <input type="hidden" name="category" value="<?= htmlspecialchars($p['category']) ?>">
                                <input type="hidden" name="redirect" value="index.php?category=<?= urlencode($category) ?>&q=<?= urlencode($search) ?>">
                                <button type="submit" class="btn btn-light btn-sm rounded-circle shadow-sm" title="Save to Wishlist">
                                    <i class="bi <?= $inWish ? 'bi-heart-fill text-danger' : 'bi-heart' ?>"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="card-body d-flex flex-column">
                        <h5 class="card-title fw-bold mb-1">
                            <a href="<?= $prodUrl ?>" class="product-link"><?= htmlspecialchars($p['name']) ?></a>
                        </h5>
                        <p class="text-muted small mb-3"><?= htmlspecialchars($p['specs'] ?? '') ?></p>

                        <div class="mt-auto pt-3 border-top">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <span class="fs-4 fw-bold text-dark">£<?= number_format((float)$p['price'], 2) ?></span>
                                    <span class="text-muted d-block" style="font-size: 0.72rem;">inc. VAT</span>
                                </div>
                                <?php if ($stock > 5): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle me-1"></i>In Stock (<?= $stock ?>)</span>
                                <?php elseif ($stock > 0): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Only <?= $stock ?> left</span>
                                <?php else: ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Out of Stock</span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex gap-2">
                                <a href="<?= $prodUrl ?>" class="btn btn-outline-secondary btn-sm fw-semibold px-3 d-flex align-items-center">
                                    Details
                                </a>
                                <?php if ($isAdmin): ?>
                                    <a href="admin.php" class="btn btn-outline-dark flex-grow-1 btn-sm fw-semibold">
                                        <i class="bi bi-pencil-square me-1"></i>Manage
                                    </a>
                                <?php elseif ($stock > 0): ?>
                                    <form method="POST" action="cart_action.php" class="flex-grow-1">
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                        <input type="hidden" name="redirect" value="index.php?category=<?= urlencode($category) ?>&q=<?= urlencode($search) ?>">
                                        <button type="submit" class="btn btn-dark w-100 btn-sm fw-semibold py-2">
                                            <i class="bi bi-bag-plus me-1"></i>Add to Basket
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <button class="btn btn-outline-secondary flex-grow-1 btn-sm" disabled>Unavailable</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
