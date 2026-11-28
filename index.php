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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – Next-Gen Tech Store</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; font-family: 'Segoe UI', system-ui, sans-serif; }
        .hero-banner { background: linear-gradient(135deg, #0f172a 0%, #1e293b 60%, #0284c7 100%); color: white; border-radius: 16px; }
        .product-card { border: none; border-radius: 14px; transition: transform 0.2s, box-shadow 0.2s; overflow: hidden; }
        .product-card:hover { transform: translateY(-4px); box-shadow: 0 12px 24px rgba(15, 23, 42, 0.12); }
        .product-img { height: 210px; object-fit: cover; background: #e2e8f0; }
        .cat-pill { border-radius: 50px; padding: 6px 18px; font-weight: 500; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark px-4 py-3 sticky-top shadow-sm">
    <a class="navbar-brand fw-bold fs-4" href="index.php"><i class="bi bi-cpu text-info me-2"></i>CloudCart</a>
    <div class="ms-auto d-flex align-items-center gap-2">
        <?php if (isset($_SESSION['user_id'])): ?>
            <a href="wishlist.php" class="btn btn-outline-info btn-sm position-relative">
                <i class="bi bi-heart-fill me-1"></i>Wishlist
                <?php if (count($wishlistIds) > 0): ?>
                    <span class="badge bg-info text-dark ms-1"><?= count($wishlistIds) ?></span>
                <?php endif; ?>
            </a>
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <a href="admin.php" class="btn btn-warning btn-sm fw-semibold"><i class="bi bi-shield-lock me-1"></i>Admin Inventory</a>
            <?php endif; ?>
            <span class="text-light small mx-2 d-none d-md-inline">Hi, <strong><?= htmlspecialchars($_SESSION['full_name']) ?></strong></span>
            <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-outline-light btn-sm">Sign In</a>
            <a href="register.php" class="btn btn-info btn-sm fw-semibold">Create Account</a>
        <?php endif; ?>
    </div>
</nav>

<div class="container my-4">
    <div class="hero-banner p-4 p-md-5 mb-4 shadow-sm">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <span class="badge bg-info text-dark mb-2">AZURE COSMOS DB POWERED CATALOGUE</span>
                <h1 class="display-6 fw-bold mb-2">Flagship Hardware. Zero Latency.</h1>
                <p class="lead text-light opacity-75 mb-4">Engineered for developers, creators, and gamers—backed by globally distributed cloud architecture.</p>
                <form method="GET" class="d-flex gap-2" style="max-width: 500px;">
                    <input type="hidden" name="category" value="<?= htmlspecialchars($category) ?>">
                    <input type="text" name="q" value="<?= htmlspecialchars($search) ?>" class="form-control form-control-lg" placeholder="Search laptops, OLED monitors, audio...">
                    <button type="submit" class="btn btn-info btn-lg fw-semibold px-4"><i class="bi bi-search"></i></button>
                </form>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4">
        <?php foreach ($categories as $cat): ?>
            <a href="?category=<?= urlencode($cat) ?>"
               class="btn cat-pill <?= $category === $cat ? 'btn-dark' : 'btn-white bg-white border' ?>">
                <?= htmlspecialchars($cat) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (!$cosmos->isConfigured()): ?>
        <div class="alert alert-warning">
            <strong>Cosmos DB Not Connected:</strong> Please add <code>COSMOS_ENDPOINT</code> and <code>COSMOS_KEY</code> in Azure App Service Environment Variables.
        </div>
    <?php elseif ($cosmos->lastError): ?><div class="alert alert-danger"><strong>Cosmos DB Error:</strong> <?= htmlspecialchars($cosmos->lastError) ?></div><?php elseif (empty($products)): ?>
        <div class="alert alert-secondary text-center py-5">
            <h5>No tech products matched your filter.</h5>
            <a href="index.php" class="btn btn-outline-dark btn-sm mt-2">Reset Filters</a>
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
                                <button type="submit" class="btn btn-light btn-sm rounded-circle shadow-sm" title="Toggle Wishlist">
                                    <i class="bi <?= $inWish ? 'bi-heart-fill text-danger' : 'bi-heart' ?>"></i>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="card-body d-flex flex-column">
                        <h5 class="card-title fw-bold mb-1"><?= htmlspecialchars($p['name']) ?></h5>
                        <p class="text-muted small mb-3"><?= htmlspecialchars($p['specs'] ?? '') ?></p>
                        <div class="mt-auto d-flex justify-content-between align-items-center pt-2 border-top">
                            <span class="fs-5 fw-bold text-primary">$<?= number_format((float)$p['price'], 2) ?></span>
                            <?php if ($stock > 5): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle">In Stock (<?= $stock ?>)</span>
                            <?php elseif ($stock > 0): ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Low Stock (<?= $stock ?> left)</span>
                            <?php else: ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Out of Stock</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
