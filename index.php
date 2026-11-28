<?php
require_once 'db.php';
require_once 'cosmos.php';

$cosmos = new CosmosClient();
$cosmos->seedSampleTechProducts();
$allProducts = $cosmos->getAllProducts();

$search   = trim($_GET['q'] ?? '');
$category = trim($_GET['category'] ?? 'All');

$categories = ['All', 'Laptops', 'Audio', 'Monitors', 'Accessories'];
$products = array_filter($allProducts, function ($p) use ($search, $category) {
    $matchesCat = ($category === 'All' || strcasecmp($p['category'] ?? '', $category) === 0);
    $matchesQ   = ($search === '' || stripos($p['name'] ?? '', $search) !== false || stripos($p['specs'] ?? '', $search) !== false);
    return $matchesCat && $matchesQ;
});

$wishlistIds = [];
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT product_id FROM Wishlist WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $wishlistIds = array_column($stmt->fetchAll(), 'product_id');
}

$cartCount = array_sum($_SESSION['cart'] ?? []);
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CloudCart UK – Flagship Computing & Tech Store</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background-color: #f8fafc; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; color: #0f172a; }
        .top-promo { background: #0284c7; color: #fff; font-size: 0.82rem; letter-spacing: 0.2px; }
        .hero-banner { background: linear-gradient(125deg, #0f172a 0%, #1e293b 55%, #0369a1 100%); color: white; border-radius: 16px; }
        .product-card { border: 1px solid #e2e8f0; border-radius: 14px; transition: transform 0.2s, box-shadow 0.2s; overflow: hidden; background: #fff; }
        .product-card:hover { transform: translateY(-4px); box-shadow: 0 14px 28px rgba(15, 23, 42, 0.09); }
        .product-img { height: 210px; object-fit: cover; background: #f1f5f9; }
        .nav-cat-link { font-weight: 500; color: #cbd5e1 !important; padding: 0.5rem 0.85rem !important; border-radius: 8px; }
        .nav-cat-link:hover, .nav-cat-link.active { color: #fff !important; background: rgba(255,255,255,0.1); }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

<!-- UK Delivery & Warranty Promo Bar -->
<div class="top-promo py-1 text-center fw-medium">
    <i class="bi bi-truck me-1"></i> Free Next-Day UK Delivery on orders over £50 &nbsp;|&nbsp;
    <i class="bi bi-shield-check me-1"></i> 2-Year UK Hardware Warranty &nbsp;|&nbsp; All prices include UK VAT
</div>

<!-- Main Store Navigation Bar -->
<nav class="navbar navbar-expand-lg navbar-dark bg-dark px-3 px-lg-5 py-3 sticky-top shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold fs-4 me-4" href="index.php">
            <i class="bi bi-cpu text-info me-2"></i>CloudCart <span class="badge bg-secondary fs-6 fw-normal">UK</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#storeNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="storeNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0 gap-1">
                <?php foreach ($categories as $cat): ?>
                    <li class="nav-item">
                        <a class="nav-link nav-cat-link <?= $category === $cat ? 'active' : '' ?>" href="?category=<?= urlencode($cat) ?>">
                            <?= $cat === 'All' ? 'Shop All' : htmlspecialchars($cat) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 mt-2 mt-lg-0">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="wishlist.php" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-heart-fill text-danger me-1"></i>Wishlist
                        <?php if (count($wishlistIds) > 0): ?>
                            <span class="badge bg-light text-dark ms-1"><?= count($wishlistIds) ?></span>
                        <?php endif; ?>
                    </a>
                <?php endif; ?>

                <a href="cart.php" class="btn btn-outline-info btn-sm">
                    <i class="bi bi-bag-fill me-1"></i>Basket
                    <span class="badge bg-info text-dark ms-1"><?= $cartCount ?></span>
                </a>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="admin.php" class="btn btn-warning btn-sm fw-semibold"><i class="bi bi-sliders me-1"></i>Admin</a>
                    <?php endif; ?>
                    <div class="dropdown">
                        <button class="btn btn-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($_SESSION['full_name']) ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="wishlist.php"><i class="bi bi-heart me-2"></i>My Wishlist</a></li>
                            <li><a class="dropdown-item" href="cart.php"><i class="bi bi-bag me-2"></i>My Basket</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
                        </ul>
                    </div>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline-light btn-sm">Sign In</a>
                    <a href="register.php" class="btn btn-info btn-sm fw-semibold">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<div class="container my-4 flex-grow-1">
    <!-- Retail Hero Banner -->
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
                    <div class="small text-light opacity-75">Order before 8:00 PM GMT for tracked next-working-day delivery across England, Wales, Scotland & NI.</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Breadcrumb / Active Filter Bar -->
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
                $inWish = in_array($p['id'], $wishlistIds, true);
                $stock  = (int)($p['stock'] ?? 0);
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="card product-card h-100 shadow-sm">
                    <div class="position-relative">
                        <img src="<?= htmlspecialchars($p['image'] ?? '') ?>" class="card-img-top product-img" alt="<?= htmlspecialchars($p['name']) ?>">
                        <span class="badge bg-dark position-absolute top-0 start-0 m-3"><?= htmlspecialchars($p['category']) ?></span>
                        <?php if (isset($_SESSION['user_id'])): ?>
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
                        <h5 class="card-title fw-bold mb-1"><?= htmlspecialchars($p['name']) ?></h5>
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

                            <?php if ($stock > 0): ?>
                                <form method="POST" action="cart_action.php">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                    <input type="hidden" name="redirect" value="index.php?category=<?= urlencode($category) ?>&q=<?= urlencode($search) ?>">
                                    <button type="submit" class="btn btn-dark w-100 fw-semibold">
                                        <i class="bi bi-bag-plus me-1"></i>Add to Basket
                                    </button>
                                </form>
                            <?php else: ?>
                                <button class="btn btn-outline-secondary w-100" disabled>Currently Unavailable</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<footer class="bg-dark text-light py-4 mt-5">
    <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center small text-secondary">
        <div>&copy; <?= date('Y') ?> CloudCart UK Ltd. Registered in England & Wales.</div>
        <div class="mt-2 mt-md-0">Secure 2FA Protected Storefront &bull; GBP (£) Pricing &bull; Next-Day UK Dispatch</div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
