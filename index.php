<?php
require_once 'db.php';
require_once 'cosmos.php';

$cosmos = new CosmosClient();
$allProducts = $cosmos->getAllProducts();
if (empty($allProducts) && $cosmos->lastError === null) {
    $cosmos->seedSampleTechProducts($allProducts);
    $allProducts = $cosmos->getAllProducts();
}

$search    = trim($_GET['q'] ?? '');
$category  = trim($_GET['category'] ?? 'All');
$sort      = trim($_GET['sort'] ?? 'featured');
$inStock   = (($_GET['in_stock'] ?? '') === '1');
$page      = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 12;
$isAdmin   = isset($_SESSION['user_id']) && (($_SESSION['role'] ?? '') === 'admin');

$filtered = array_values(array_filter($allProducts, function ($p) use ($search, $category, $inStock) {
    $matchesCat   = ($category === 'All' || strcasecmp($p['category'] ?? '', $category) === 0);
    $matchesQ     = ($search === '' || stripos($p['name'] ?? '', $search) !== false || stripos($p['specs'] ?? '', $search) !== false);
    $matchesStock = (!$inStock || (int)($p['stock'] ?? 0) > 0);
    return $matchesCat && $matchesQ && $matchesStock;
}));

if ($sort === 'price_asc') {
    usort($filtered, fn($a, $b) => (float)$a['price'] <=> (float)$b['price']);
} elseif ($sort === 'price_desc') {
    usort($filtered, fn($a, $b) => (float)$b['price'] <=> (float)$a['price']);
} elseif ($sort === 'name_asc') {
    usort($filtered, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));
}

$totalItems = count($filtered);
$totalPages = max(1, (int)ceil($totalItems / $perPage));
$page       = min($page, $totalPages);
$offset     = ($page - 1) * $perPage;
$products   = array_slice($filtered, $offset, $perPage);

$wishlistIds = [];
if (isset($_SESSION['user_id']) && !$isAdmin) {
    $stmt = $pdo->prepare("SELECT product_id FROM Wishlist WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $wishlistIds = array_column($stmt->fetchAll(), 'product_id');
}

$queryBase = [
    'category' => $category,
    'q'        => $search,
    'sort'     => $sort,
    'in_stock' => $inStock ? '1' : ''
];
$currentReturnUrl = 'index.php?' . http_build_query(array_merge($queryBase, ['page' => $page]));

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
                    <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
                    <input type="hidden" name="sort" value="<?= htmlspecialchars($sort) ?>">
                    <?php if ($inStock): ?><input type="hidden" name="in_stock" value="1"><?php endif; ?>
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

    <!-- Filter, Sort & Pagination Header Bar -->
    <div class="card border-0 shadow-sm rounded-4 p-3 mb-4 bg-white">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-0">
                    <?= $category === 'All' ? 'Featured Hardware' : htmlspecialchars($category) ?>
                    <?php if ($search !== ''): ?>
                        <span class="text-muted fs-6 fw-normal">matching "<?= htmlspecialchars($search) ?>"</span>
                    <?php endif; ?>
                </h5>
                <span class="text-muted small">
                    Showing <?= $totalItems === 0 ? 0 : ($offset + 1) ?>–<?= min($offset + $perPage, $totalItems) ?> of <?= $totalItems ?> products
                </span>
            </div>

            <form method="GET" class="d-flex flex-wrap align-items-center gap-3">
                <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
                <input type="hidden" name="q" value="<?= htmlspecialchars($search) ?>">

                <div class="form-check form-switch mb-0">
                    <input class="form-check-input" type="checkbox" id="inStockCheck" name="in_stock" value="1" <?= $inStock ? 'checked' : '' ?> onchange="this.form.submit()">
                    <label class="form-check-label small fw-semibold" for="inStockCheck">In Stock Only</label>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <label for="sortSelect" class="small text-muted text-nowrap mb-0">Sort by:</label>
                    <select id="sortSelect" name="sort" class="form-select form-select-sm" style="width: 185px;" onchange="this.form.submit()">
                        <option value="featured" <?= $sort === 'featured' ? 'selected' : '' ?>>Featured</option>
                        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
                        <option value="name_asc" <?= $sort === 'name_asc' ? 'selected' : '' ?>>Name: A to Z</option>
                    </select>
                </div>
            </form>
        </div>
    </div>

    <?php if (empty($products)): ?>
        <div class="card p-5 text-center shadow-sm border-0 rounded-4">
            <h5 class="fw-bold">No products matched your filters.</h5>
            <p class="text-muted small">Try clearing your search term, disabling In-Stock Only, or browsing another department.</p>
            <a href="index.php" class="btn btn-dark btn-sm mx-auto" style="width: 160px;">Reset Filters</a>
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
                                <?= csrfField() ?>
                                <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                <input type="hidden" name="category" value="<?= htmlspecialchars($p['category']) ?>">
                                <input type="hidden" name="redirect" value="<?= htmlspecialchars($currentReturnUrl) ?>">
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
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="add">
                                        <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                        <input type="hidden" name="redirect" value="<?= htmlspecialchars($currentReturnUrl) ?>">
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

        <!-- Pagination Controls -->
        <?php if ($totalPages > 1): ?>
        <nav aria-label="Catalogue pagination" class="mt-5">
            <ul class="pagination justify-content-center">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                    <a class="page-link text-dark" href="index.php?<?= http_build_query(array_merge($queryBase, ['page' => $page - 1])) ?>">Previous</a>
                </li>
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                        <a class="page-link <?= $i === $page ? 'bg-dark border-dark text-white' : 'text-dark' ?>"
                           href="index.php?<?= http_build_query(array_merge($queryBase, ['page' => $i])) ?>">
                            <?= $i ?>
                        </a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                    <a class="page-link text-dark" href="index.php?<?= http_build_query(array_merge($queryBase, ['page' => $page + 1])) ?>">Next</a>
                </li>
            </ul>
        </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
