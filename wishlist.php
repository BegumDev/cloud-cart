<?php
require_once 'db.php';
require_once 'cosmos.php';
requireLogin();

$stmt = $pdo->prepare("SELECT product_id, added_at FROM Wishlist WHERE user_id = ? ORDER BY added_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$savedRows = $stmt->fetchAll();
$savedIds  = array_column($savedRows, 'product_id');

$cosmos = new CosmosClient();
$allProducts = $cosmos->getAllProducts();
$wishlistProducts = array_filter($allProducts, fn($p) => in_array($p['id'], $savedIds, true));
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>CloudCart UK – My Wishlist</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-4 py-3">
    <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-cpu text-info me-2"></i>CloudCart <span class="badge bg-secondary fs-6 fw-normal">UK</span></a>
    <div>
        <a href="index.php" class="btn btn-outline-light btn-sm me-2">Back to Store</a>
        <a href="cart.php" class="btn btn-outline-info btn-sm me-2">Basket</a>
        <a href="logout.php" class="btn btn-danger btn-sm">Sign Out</a>
    </div>
</nav>
<div class="container my-5">
    <h3 class="fw-bold mb-4"><i class="bi bi-heart-fill text-danger me-2"></i>My Saved Tech Wishlist</h3>
    <?php if (empty($wishlistProducts)): ?>
        <div class="card p-5 text-center shadow-sm border-0">
            <p class="text-muted mb-3">Your wishlist is currently empty. Browse the catalogue and click the heart icon on any item to save it here.</p>
            <a href="index.php" class="btn btn-dark mx-auto" style="width: 200px;">Explore Catalogue</a>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($wishlistProducts as $p): ?>
            <div class="col-md-4">
                <div class="card h-100 shadow-sm border-0">
                    <img src="<?= htmlspecialchars($p['image'] ?? '') ?>" class="card-img-top" style="height: 180px; object-fit: cover;">
                    <div class="card-body d-flex flex-column">
                        <span class="badge bg-secondary mb-2" style="width: fit-content;"><?= htmlspecialchars($p['category']) ?></span>
                        <h5 class="fw-bold"><?= htmlspecialchars($p['name']) ?></h5>
                        <p class="text-muted small"><?= htmlspecialchars($p['specs'] ?? '') ?></p>
                        <div class="mt-auto pt-2 border-top">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="fw-bold text-dark fs-5">£<?= number_format((float)$p['price'], 2) ?></span>
                                <form method="POST" action="wishlist_action.php">
                                    <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                    <input type="hidden" name="category" value="<?= htmlspecialchars($p['category']) ?>">
                                    <input type="hidden" name="redirect" value="wishlist.php">
                                    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1"></i>Remove</button>
                                </form>
                            </div>
                            <?php if ((int)($p['stock'] ?? 0) > 0): ?>
                                <form method="POST" action="cart_action.php">
                                    <input type="hidden" name="action" value="add">
                                    <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                    <input type="hidden" name="redirect" value="cart.php">
                                    <button type="submit" class="btn btn-dark btn-sm w-100"><i class="bi bi-bag-plus me-1"></i>Move to Basket</button>
                                </form>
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
