<?php
require_once 'db.php';
require_once 'cosmos.php';
require_once 'fulfillment_client.php';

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
        $availStock = (int)($prod['stock'] ?? 0);
        if ($availStock <= 0) {
            unset($_SESSION['cart'][$id]);
            continue;
        }
        $safeQty = min((int)$qty, $availStock);
        $_SESSION['cart'][$id] = $safeQty;

        $lineTotal = (float)$prod['price'] * $safeQty;
        $subtotal += $lineTotal;
        $items[] = ['product' => $prod, 'qty' => $safeQty, 'lineTotal' => $lineTotal];
    }
}

$delivery    = ($subtotal > 0 && $subtotal < 50) ? 4.99 : 0.00;
$grandTotal  = $subtotal + $delivery;
$vatIncluded = $grandTotal - ($grandTotal / 1.20);

$checkoutError = '';
$confirmedOrder = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['place_order'])) {
    requireLogin();
    verifyCsrf();

    $allowedPayments = ['Card', 'Apple Pay', 'PayPal UK'];
    $address         = trim($_POST['shipping_address'] ?? '');
    $postcode        = strtoupper(trim($_POST['postcode'] ?? ''));
    $paymentMethod   = trim($_POST['payment_method'] ?? 'Card');
    $cardNumber      = preg_replace('/\s+/', '', $_POST['card_number'] ?? '');
    $cardExpiry      = trim($_POST['card_expiry'] ?? '');
    $cardCvc         = trim($_POST['card_cvc'] ?? '');

    if (empty($items)) {
        $checkoutError = "Your basket is empty.";
    } elseif (!in_array($paymentMethod, $allowedPayments, true)) {
        $checkoutError = "Invalid payment method selected.";
    } elseif ($address === '' || !preg_match('/^[A-Z0-9\s]{4,10}$/', $postcode)) {
        $checkoutError = "Please enter a valid UK street address and postcode (e.g. CF10 2BU).";
    } elseif ($paymentMethod === 'Card' && (
        !preg_match('/^\d{12,19}$/', $cardNumber) ||
        !preg_match('/^(0[1-9]|1[0-2])\/\d{2}$/', $cardExpiry) ||
        !preg_match('/^\d{3,4}$/', $cardCvc)
    )) {
        $checkoutError = "Please enter valid simulated card details (12–19 digits, MM/YY expiry, 3–4 digit CVC) or choose Apple Pay / PayPal UK.";
    } else {
        try {
            $pdo->beginTransaction();
            $orderRef = 'CC-' . strtoupper(bin2hex(random_bytes(3))) . '-' . date('y');

            $paymentLabel = $paymentMethod === 'Card'
                ? 'Visa/Mastercard •••• ' . substr($cardNumber, -4)
                : $paymentMethod;

            $ordStmt = $pdo->prepare("
                INSERT INTO Orders (order_ref, user_id, shipping_address, postcode, subtotal, delivery_fee, vat_amount, total_gbp, status, tracking_stage)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Order Confirmed', 1)
            ");
            $ordStmt->execute([
                $orderRef,
                $_SESSION['user_id'],
                $address,
                $postcode,
                round($subtotal, 2),
                round($delivery, 2),
                round($vatIncluded, 2),
                round($grandTotal, 2)
            ]);
            $orderId = (int)$pdo->lastInsertId();

            $itemStmt = $pdo->prepare("
                INSERT INTO OrderItems (order_id, product_id, product_name, category, quantity, unit_price)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            foreach ($items as $row) {
                $p   = $row['product'];
                $qty = $row['qty'];

                $itemStmt->execute([
                    $orderId,
                    $p['id'],
                    $p['name'],
                    $p['category'],
                    $qty,
                    (float)$p['price']
                ]);

                // Decrement live stock in Azure Cosmos DB
                $updatedProduct = $p;
                $updatedProduct['stock'] = max(0, (int)$p['stock'] - $qty);
                $upRes = $cosmos->upsertProduct($updatedProduct);
                if (isset($upRes['_error'])) {
                    error_log("Cosmos stock decrement failed for {$p['id']}: " . ($cosmos->lastError ?? 'unknown'));
                }
            }

            $pdo->commit();
            $_SESSION['cart'] = [];

            // Trigger Serverless Python Azure Function to assign Royal Mail tracking & initialize fulfillment
            $funcResult = triggerOrderFulfillment($orderRef, 'init');

            $confirmedOrder = [
                'ref'      => $orderRef,
                'tracking' => $funcResult['tracking_number'] ?? 'Pending Courier Allocation',
                'payment'  => $paymentLabel,
                'total'    => $grandTotal,
                'address'  => $address,
                'postcode' => $postcode
            ];
            $items = [];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Checkout Error: " . $e->getMessage());
            $checkoutError = "Unable to complete your order right now. Please try again.";
        }
    }
}

$pageTitle = 'CloudCart – Shopping Basket';
require_once 'header.php';
?>
<div class="container my-5 flex-grow-1">
    <?php if ($confirmedOrder): ?>
        <div class="card p-5 text-center shadow-sm border-0 rounded-4 mx-auto" style="max-width: 620px;">
            <i class="bi bi-check-circle-fill text-success display-4 mb-3"></i>
            <h3 class="fw-bold">Order Confirmed!</h3>
            <p class="text-muted mb-1">Order Reference: <code class="fs-6 fw-bold"><?= htmlspecialchars($confirmedOrder['ref']) ?></code></p>
            <p class="text-muted mb-3">Royal Mail Tracking: <span class="badge bg-dark fs-6"><?= htmlspecialchars($confirmedOrder['tracking']) ?></span></p>
            <p class="text-muted small mb-4">
                Total Paid: <strong>£<?= number_format($confirmedOrder['total'], 2) ?></strong> (inc. VAT) via <strong><?= htmlspecialchars($confirmedOrder['payment']) ?></strong><br>
                Delivering to: <?= htmlspecialchars($confirmedOrder['address']) ?>, <strong><?= htmlspecialchars($confirmedOrder['postcode']) ?></strong>
            </p>
            <div class="d-flex justify-content-center gap-2">
                <a href="track.php?ref=<?= urlencode($confirmedOrder['ref']) ?>" class="btn btn-info fw-semibold px-4">
                    <i class="bi bi-truck me-1"></i>Track Parcel Live
                </a>
                <a href="orders.php" class="btn btn-dark px-4">My Orders</a>
            </div>
        </div>
    <?php elseif (empty($items)): ?>
        <div class="card p-5 text-center shadow-sm border-0 rounded-4">
            <i class="bi bi-bag text-muted display-4 mb-3"></i>
            <h4 class="fw-bold">Your UK Basket is Empty</h4>
            <p class="text-muted">Browse our latest laptops, monitors, and audio gear to add items.</p>
            <a href="index.php" class="btn btn-dark mx-auto mt-2" style="width: 200px;">Browse Catalogue</a>
        </div>
    <?php else: ?>
        <h3 class="fw-bold mb-4"><i class="bi bi-bag-fill text-primary me-2"></i>Your Shopping Basket</h3>
        <?php if ($checkoutError): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($checkoutError) ?></div>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm border-0 rounded-4 p-3">
                    <?php foreach ($items as $row): $p = $row['product']; ?>
                    <div class="d-flex align-items-center justify-content-between border-bottom py-3">
                        <div class="d-flex align-items-center gap-3">
                            <a href="product.php?id=<?= urlencode($p['id']) ?>&category=<?= urlencode($p['category']) ?>">
                                <img src="<?= htmlspecialchars($p['image']) ?>" class="rounded" style="width: 72px; height: 72px; object-fit: cover;">
                            </a>
                            <div>
                                <h6 class="fw-bold mb-1">
                                    <a href="product.php?id=<?= urlencode($p['id']) ?>&category=<?= urlencode($p['category']) ?>" class="product-link">
                                        <?= htmlspecialchars($p['name']) ?>
                                    </a>
                                </h6>
                                <span class="badge bg-secondary"><?= htmlspecialchars($p['category']) ?></span>
                                <div class="text-muted small mt-1">£<?= number_format((float)$p['price'], 2) ?> each &bull; <?= (int)$p['stock'] ?> available</div>
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <form method="POST" action="cart_action.php" class="d-flex align-items-center gap-1">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="update">
                                <input type="hidden" name="product_id" value="<?= htmlspecialchars($p['id']) ?>">
                                <input type="hidden" name="redirect" value="cart.php">
                                <input type="number" name="qty" value="<?= $row['qty'] ?>" min="0" max="<?= (int)$p['stock'] ?>" class="form-control form-control-sm" style="width: 65px;" onchange="this.form.submit()">
                            </form>
                            <span class="fw-bold" style="min-width: 90px; text-align: right;">£<?= number_format($row['lineTotal'], 2) ?></span>
                            <form method="POST" action="cart_action.php">
                                <?= csrfField() ?>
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

            <div class="col-lg-5">
                <div class="card shadow-sm border-0 rounded-4 p-4">
                    <h5 class="fw-bold mb-3">UK Checkout &amp; Payment</h5>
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
                    <div class="d-flex justify-content-between fw-bold fs-5 mb-3">
                        <span>Total (GBP)</span>
                        <span>£<?= number_format($grandTotal, 2) ?></span>
                    </div>

                    <?php if (isset($_SESSION['user_id'])): ?>
                        <form method="POST">
                            <?= csrfField() ?>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold">UK Delivery Address</label>
                                <input type="text" name="shipping_address" class="form-control form-control-sm" placeholder="e.g. 14 Queen Street, Cardiff" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold">UK Postcode</label>
                                <input type="text" name="postcode" class="form-control form-control-sm text-uppercase" placeholder="e.g. CF10 2BU" required>
                            </div>

                            <!-- Accepted UK Payment Methods -->
                            <div class="mb-3 p-3 bg-light rounded-3 border">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="small fw-bold">Payment Method</span>
                                    <span class="text-muted" style="font-size: 0.75rem;">
                                        <i class="bi bi-shield-lock-fill text-success me-1"></i>TLS Encrypted
                                    </span>
                                </div>

                                <div class="small text-muted mb-2"><span class="badge bg-warning-subtle text-dark border">Simulated payment — do not enter real card details</span></div>
                                <div class="d-flex flex-wrap gap-1 mb-3">
                                    <span class="badge bg-white text-dark border"><i class="bi bi-credit-card-2-front-fill text-primary me-1"></i>VISA</span>
                                    <span class="badge bg-white text-dark border"><i class="bi bi-credit-card-fill text-danger me-1"></i>Mastercard</span>
                                    <span class="badge bg-white text-dark border"><i class="bi bi-apple me-1"></i>Apple Pay</span>
                                    <span class="badge bg-white text-dark border"><i class="bi bi-paypal text-primary me-1"></i>PayPal UK</span>
                                </div>

                                <div class="btn-group w-100 mb-3" role="group">
                                    <input type="radio" class="btn-check" name="payment_method" id="payCard" value="Card" checked onclick="toggleCardFields(true)">
                                    <label class="btn btn-outline-dark btn-sm" for="payCard"><i class="bi bi-credit-card me-1"></i>Card</label>

                                    <input type="radio" class="btn-check" name="payment_method" id="payApple" value="Apple Pay" onclick="toggleCardFields(false)">
                                    <label class="btn btn-outline-dark btn-sm" for="payApple"><i class="bi bi-apple me-1"></i>Apple Pay</label>

                                    <input type="radio" class="btn-check" name="payment_method" id="payPaypal" value="PayPal UK" onclick="toggleCardFields(false)">
                                    <label class="btn btn-outline-dark btn-sm" for="payPaypal"><i class="bi bi-paypal me-1"></i>PayPal UK</label>
                                </div>

                                <div id="cardFieldsBox">
                                    <div class="mb-2">
                                        <label class="form-label small text-muted mb-1">Card Number</label>
                                        <input type="text" name="card_number" class="form-control form-control-sm" placeholder="4539 •••• •••• 8842" maxlength="19">
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-7">
                                            <label class="form-label small text-muted mb-1">Expiry (MM/YY)</label>
                                            <input type="text" name="card_expiry" class="form-control form-control-sm" placeholder="09/29" maxlength="5">
                                        </div>
                                        <div class="col-5">
                                            <label class="form-label small text-muted mb-1">CVC</label>
                                            <input type="text" name="card_cvc" class="form-control form-control-sm" placeholder="842" maxlength="4">
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" name="place_order" class="btn btn-success w-100 fw-semibold py-2">
                                <i class="bi bi-lock-fill me-1"></i>Pay £<?= number_format($grandTotal, 2) ?> &amp; Complete Order
                            </button>
                        </form>
                        <script>
                        function toggleCardFields(show) {
                            document.getElementById('cardFieldsBox').style.display = show ? 'block' : 'none';
                        }
                        </script>
                    <?php else: ?>
                        <a href="login.php" class="btn btn-dark w-100 fw-semibold">Sign In to Checkout</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
