<?php
require_once 'db.php';
$pageTitle   = $pageTitle ?? 'CloudCart – Flagship Computing & Tech Store';
$activeCat   = $category ?? '';
$categories  = ['All', 'Laptops', 'Audio', 'Monitors', 'Accessories'];
$isAdmin     = isset($_SESSION['user_id']) && (($_SESSION['role'] ?? '') === 'admin');
$onAdminPage = (basename($_SERVER['PHP_SELF']) === 'admin.php');
$cartCount   = array_sum($_SESSION['cart'] ?? []);

$wishlistCount = 0;
if (isset($_SESSION['user_id']) && !$isAdmin && isset($pdo)) {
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
        .main-header { background: #0f172a; }
        .brand-logo { font-size: 1.75rem; font-weight: 800; letter-spacing: -0.6px; color: #fff; text-decoration: none; display: inline-flex; align-items: center; gap: 0.65rem; }
        .brand-logo:hover { color: #f8fafc; }
        .brand-icon-box { width: 42px; height: 42px; border-radius: 11px; background: linear-gradient(135deg, #0ea5e9 0%, #2563eb 100%); display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 4px 14px rgba(14, 165, 233, 0.35); }
        .brand-accent { color: #38bdf8; }
        .sub-nav { background: #1e293b; border-top: 1px solid rgba(255,255,255,0.08); border-bottom: 1px solid rgba(255,255,255,0.08); }
        .sub-nav .nav-link { color: #cbd5e1; font-weight: 500; font-size: 0.92rem; padding: 0.55rem 1rem; border-radius: 6px; white-space: nowrap; }
        .sub-nav .nav-link:hover, .sub-nav .nav-link.active { color: #fff; background: rgba(255,255,255,0.12); }
        .hero-banner { background: linear-gradient(125deg, #0f172a 0%, #1e293b 55%, #0369a1 100%); color: white; border-radius: 16px; }
        .auth-banner { background: linear-gradient(125deg, #0f172a 0%, #0369a1 100%); color: white; }
        .product-card { border: 1px solid #e2e8f0; border-radius: 14px; transition: transform 0.2s, box-shadow 0.2s; overflow: hidden; background: #fff; }
        .product-card:hover { transform: translateY(-4px); box-shadow: 0 14px 28px rgba(15, 23, 42, 0.09); }
        .product-img { height: 210px; object-fit: cover; background: #f1f5f9; transition: transform 0.25s ease; }
        .product-card:hover .product-img { transform: scale(1.03); }
        .product-link { color: inherit; text-decoration: none; }
        .product-link:hover { color: #0284c7; }
    </style>
</head>
<body class="d-flex flex-column min-vh-100">

<!-- Top UK Retail Promo Strip -->
<div class="top-promo py-1 text-center fw-medium">
    <i class="bi bi-truck me-1"></i> Free Next-Day UK Delivery on orders over £50 &nbsp;|&nbsp;
    <i class="bi bi-shield-check me-1"></i> 2-Year UK Hardware Warranty &nbsp;|&nbsp; All prices include UK VAT
</div>

<!-- Tier 1: Brand Logo & Account / Mode Controls -->
<header class="sticky-top shadow-sm">
    <div class="main-header py-3 px-3 px-lg-5">
        <div class="container-fluid d-flex align-items-center justify-content-between">
            <a class="brand-logo" href="<?= $onAdminPage ? 'admin.php' : 'index.php' ?>">
                <span class="brand-icon-box"><i class="bi bi-cpu-fill text-white fs-5"></i></span>
                <span>Cloud<span class="brand-accent">Cart</span></span>
                <?php if ($onAdminPage): ?>
                    <span class="badge bg-warning text-dark fs-6 fw-semibold ms-2">Admin Portal</span>
                <?php endif; ?>
            </a>

            <div class="d-flex align-items-center gap-2">
                <?php if ($isAdmin): ?>
                    <?php if ($onAdminPage): ?>
                        <a href="index.php" class="btn btn-outline-info btn-sm fw-semibold">
                            <i class="bi bi-shop me-1"></i>View Storefront
                        </a>
                    <?php else: ?>
                        <a href="admin.php" class="btn btn-warning btn-sm fw-semibold">
                            <i class="bi bi-sliders me-1"></i>Admin Portal
                        </a>
                    <?php endif; ?>

                    <div class="dropdown">
                        <button class="btn btn-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($_SESSION['full_name']) ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="admin.php"><i class="bi bi-sliders me-2"></i>Inventory Management</a></li>
                            <li><a class="dropdown-item" href="index.php"><i class="bi bi-shop me-2"></i>Preview Storefront</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
                        </ul>
                    </div>

                <?php elseif (isset($_SESSION['user_id'])): ?>
                    <!-- Customer Controls -->
                    <a href="orders.php" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-box-seam me-1"></i>Orders
                    </a>

                    <a href="wishlist.php" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-heart-fill text-danger me-1"></i>Wishlist
                        <?php if ($wishlistCount > 0): ?>
                            <span class="badge bg-light text-dark ms-1"><?= $wishlistCount ?></span>
                        <?php endif; ?>
                    </a>

                    <a href="cart.php" class="btn btn-outline-info btn-sm">
                        <i class="bi bi-bag-fill me-1"></i>Basket
                        <span class="badge bg-info text-dark ms-1"><?= $cartCount ?></span>
                    </a>

                    <div class="dropdown">
                        <button class="btn btn-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown">
                            <i class="bi bi-person-circle me-1"></i><?= htmlspecialchars($_SESSION['full_name']) ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="orders.php"><i class="bi bi-box-seam me-2"></i>My Orders</a></li>
                            <li><a class="dropdown-item" href="wishlist.php"><i class="bi bi-heart me-2"></i>My Wishlist</a></li>
                            <li><a class="dropdown-item" href="cart.php"><i class="bi bi-bag me-2"></i>My Basket</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Sign Out</a></li>
                        </ul>
                    </div>

                <?php else: ?>
                    <!-- Guest Controls -->
                    <a href="cart.php" class="btn btn-outline-info btn-sm">
                        <i class="bi bi-bag-fill me-1"></i>Basket
                        <span class="badge bg-info text-dark ms-1"><?= $cartCount ?></span>
                    </a>
                    <a href="login.php" class="btn btn-outline-light btn-sm">Sign In</a>
                    <a href="register.php" class="btn btn-info btn-sm fw-semibold">Register</a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Tier 2: Dedicated Department Menu Bar (Hidden on Admin Portal) -->
    <?php if (!$onAdminPage): ?>
    <nav class="sub-nav px-3 px-lg-5 py-1">
        <div class="container-fluid d-flex align-items-center gap-2 overflow-auto">
            <?php foreach ($categories as $cat): ?>
                <a class="nav-link <?= $activeCat === $cat ? 'active' : '' ?>" href="index.php?category=<?= urlencode($cat) ?>">
                    <?= $cat === 'All' ? 'Shop All' : htmlspecialchars($cat) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>
    <?php endif; ?>
</header>

<?php if (!empty($_SESSION['toast_msg'])): $tMsg = $_SESSION['toast_msg']; unset($_SESSION['toast_msg']); ?>
<div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1080;">
    <div id="liveToast" class="toast align-items-center text-bg-dark border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
        <div class="d-flex">
            <div class="toast-body d-flex align-items-center gap-2">
                <i class="bi bi-check-circle-fill text-info fs-5"></i>
                <span><?= htmlspecialchars($tMsg) ?></span>
            </div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
        </div>
    </div>
</div>
<script>
document.addEventListener("DOMContentLoaded", function() {
    var el = document.getElementById("liveToast");
    if (el && window.bootstrap) {
        new bootstrap.Toast(el, { delay: 3200 }).show();
    }
});
</script>
<?php endif; ?>
