<?php
require_once 'db.php';
require_once 'cosmos.php';

$cosmos = new CosmosClient();
$allProducts = $cosmos->getAllProducts();
$indexed = [];
foreach ($allProducts as $p) {
    $indexed[$p['id']] = $p;
}

$cart = $_SESSION['cart'] ?? [];
$items = [];
$subtotal = 0.0;

foreach ($cart as $id => $qty) {
    if (isset($indexed[$id])) {
        $prod = $indexed[$id];
        $lineTotal = (float)$prod['price'] * $qty;
        $subtotal += $lineTotal;
        $items[] = ['product' => $prod, 'qty' => $qty, 'lineTotal' => $lineTotal];
    }
}

$delivery = ($subtotal > 0 && $subtotal < 50) ? 4.99 : 0.00;
$grandTotal = $subtotal + $delivery;
$vatIncluded = $grandTotal - ($grandTotal / 1.20);
$orderPlaced = ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order']));
if ($orderPlaced) {
    $_SESSION['cart'] = [];
}
?>
<!DOCTYPE html>
<html lang="en-GB">
<head>
    <meta charset="UTF-8">
    <title>CloudCart UK – Shopping Basket</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-4 py-3">
    <a class="navbar-brand fw-bold" href="index.php"><i class="bi bi-cpu text-info me-2"></i>CloudCart <span class="badge bg-secondary fs-6 fw-normal">UK</span></a>
    <a href="index.php" class="btn btn-outline-light btn-sm"><i class="bi bi-arrow-left me-1"></i>Continue Shopping</a>
</nav>

<div class="container my-5">
    <?php if ($orderPlaced): ?>
        <div class="card p-5 text-center shadow-sm border-0">
            <i class="bi bi-check-circle-fill text-success display-4 mb-3"></i>
            <h3 class="fw-bold">Order Confirmed!</h3>
            <p class="text-muted">Thank you for shopping with CloudCart UK. Your hardware will be dispatched via tracked Next-Day UK courier.</p>
            <a href="index.php" class="btn btn-dark mx-auto mt-2" style="width: 220px;">Return to Storefront</a>
        </div>
    <?php elseif (empty($items)): ?>
        <div class="card p-5 text-center shadow-sm border-0">
            <i class="bi bi-bag text-muted display-4 mb-3"></i>
            <h4 class="fw-bold">Your UK Basket is Empty</h4>
            <p class="text-muted">Browse our latest laptops, monitors, and audio gear to add items.</p>
            <a href="index.php" class="btn btn-dark mx-auto mt-2" style="width: 200px;">Browse Catalogue</a>
        </div>
    <?php else: ?>
        <h3 class="fw-bold mb-4"><i class="bi bi-bag-fill text-primary me-2"></i>Your Shopping Basket</h3>
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card shadow-sm border-0 p-3">
                    <?php foreach ($items as $row): $p = $row['product']; ?>
                    <div class="d-flex align-items-center justify-content-between border-bottom py-3">
                        <div class="d-flex align-items-center gap-3">
                            <img src="<?= htmlspecialchars($p['image']) ?>" class="rounded" style="width: 72px; height: 72px; object-fit: cover;">
                            <div>
                                <h6 class="fw-bold mb-1"><?= htmlspecialchars($p['name']) ?></h6>
                                <span class="badge bg-secondary"><?= htmlspecialchars($p['category']) ?></span>
                                <div class="text-muted small mt-1">£<?= number_format((float)$p['price'], 2) ?> each</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <form method="POST" action="cart_action.php" class="d-flex align-items-center gap-1">
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                <input type="hidden" name="redirect" value="cart.php">
                                <input type="number" name="qty" value="<?= $row['qty'] ?>" min="0" max="<?= (int)$p['stock'] ?>" class="form-control form-control-sm" style="width: 65px;" onchange="this.form.submit()">
                            </form>
                            <span class="fw-bold" style="min-width: 90px; text-align: right;">£<?= number_format($row['lineTotal'], 2) ?></span>
                            <form method="POST" action="cart_action.php">
                                <input type="hidden" name="action" value="remove">
                                <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                <input type="hidden" name="redirect" value="cart.php">
                                <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                            </form>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card shadow-sm border-0 p-4">
                    <h5 class="fw-bold mb-3">Order Summary</h5>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Subtotal</span>
                        <span>£<?= number_format($subtotal, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>UK Tracked Delivery</span>
                        <span><?= $delivery == 0 ? '<span class="text-success fw-semibold">FREE</span>' : '£' . number_format($delivery, 2) ?></span>
                    </div>
                    <div class="d-flex justify-content-between text-muted small mb-3">
                        <span>Includes UK VAT (20%)</span>
                        <span>£<?= number_format($vatIncluded, 2) ?></span>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between fw-bold fs-5 mb-4">
                        <span>Total (GBP)</span>
                        <span>£<?= number_format($grandTotal, 2) ?></span>
                    </div>
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <form method="POST">
                            <button type="submit" name="place_order" class="btn btn-success w-100 fw-semibold py-2">
                                <i class="bi bi-lock-fill me-1"></i>Complete UK Order
                            </button>
                        </form>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-primary w-100 fw-semibold">Sign In to Checkout</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
</body>
</html>
