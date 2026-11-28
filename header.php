<?php
require_once 'db.php';
$pageTitle   = $pageTitle ?? 'CloudCart UK – Flagship Computing & Tech Store';
$activeCat   = $category ?? '';
$categories  = ['All', 'Laptops', 'Audio', 'Monitors', 'Accessories'];
$cartCount   = array_sum($_SESSION['cart'] ?? []);

$wishlistCount = 0;
if (isset($_SESSION['user_id']) && isset($pdo)) {
    try {
        $wStmt = $pdo->prepare("SELECT COUNT(*) FROM Wishlist WHERE user_id = ?");
        $wStmt->execute([$_SESSION['user_id']]);
        $wishlistCount = (int)$wStmt->fetchColumn();
    } catch (Throwable $e) {
        $wishlistCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body { background-color: #f8fafc; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; color: #0f172a; }
        .top-promo { background: #0284c7; color: #fff; font-size: 0.82rem; letter-spacing: 0.2px; }
        .hero-banner { background: linear-gradient(125deg, #0f172a 0%, #1e293b 55%, #0369a1 100%); color: white; border-radius: 16px; }
        .auth-banner { background: linear-gradient(125deg, #0f172a 0%, #0369a1 100%); color: white; }
        .product-card { border: 1px solid #e2e8f0; border-radius: 14px; transition: transform 0.2s, box-shadow 0.2s; overflow: hidden; background: #fff; }
        .product-card:hover { transform: translateY(-4px); box-shadow: 0 14px 28px rgba(15, 23, 42, 0.09); }
        .product-img { height: 210px; object-fit: cover; background: #f1f5f9; }
        .nav-cat-link { font-weight: 500; color: #cbd5e1 !important; padding: 0.5rem 0.85rem !important; border-radius: 8px; }
        .nav-cat-link:hover, .nav-cat-link.active { color: #fff !important; background: rgba(255,255,255,0.12); }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

<div class="top-promo py-1 text-center fw-medium">
    <i class="bi bi-truck me-1"></i> Free Next-Day UK Delivery on orders over £50 &nbsp;|&nbsp;
    <i class="bi bi-shield-check me-1"></i> 2-Year UK Hardware Warranty &nbsp;|&nbsp; All prices include UK VAT
</div>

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
                        <a class="nav-link nav-cat-link <?= $activeCat === $cat ? 'active' : '' ?>" href="index.php?category=<?= urlencode($cat) ?>">
                            <?= $cat === 'All' ? 'Shop All' : htmlspecialchars($cat) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="d-flex align-items-center gap-2 mt-2 mt-lg-0">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="wishlist.php" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-heart-fill text-danger me-1"></i>Wishlist
                        <?php if ($wishlistCount > 0): ?>
                            <span class="badge bg-light text-dark ms-1"><?= $wishlistCount ?></span>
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
                            <?php if ($_SESSION['role'] === 'admin'): ?>
                                <li><a class="dropdown-item" href="admin.php"><i class="bi bi-sliders me-2"></i>Inventory Admin</a></li>
                            <?php endif; ?>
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
