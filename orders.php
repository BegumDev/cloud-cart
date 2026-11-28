<?php
require_once 'db.php';
requireLogin();

$stmt = $pdo->prepare("SELECT * FROM Orders WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$_SESSION['user_id']]);
$orders = $stmt->fetchAll();

$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_column($orders, 'order_id');
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $iStmt = $pdo->prepare("SELECT * FROM OrderItems WHERE order_id IN ($placeholders)");
    $iStmt->execute($orderIds);
    foreach ($iStmt->fetchAll() as $row) {
        $itemsByOrder[$row['order_id']][] = $row;
    }
}

$pageTitle = 'CloudCart UK – My Orders';
require_once 'header.php';
?>
<div class="container my-5 flex-grow-1">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h3 class="fw-bold mb-0"><i class="bi bi-box-seam-fill text-primary me-2"></i>My Order History</h3>
        <a href="index.php" class="btn btn-outline-dark btn-sm">Continue Shopping</a>
    </div>

    <?php if (empty($orders)): ?>
        <div class="card p-5 text-center shadow-sm border-0 rounded-4">
            <p class="text-muted mb-3">You haven't placed any orders yet.</p>
            <a href="index.php" class="btn btn-dark mx-auto" style="width: 200px;">Explore Catalogue</a>
        </div>
    <?php else: ?>
        <div class="d-flex flex-column gap-4">
            <?php foreach ($orders as $ord):
                $lineItems = $itemsByOrder[$ord['order_id']] ?? [];
                $stage = (int)($ord['tracking_stage'] ?? 1);
            ?>
            <div class="card shadow-sm border-0 rounded-4 overflow-hidden">
                <div class="card-header bg-dark text-white d-flex flex-wrap justify-content-between align-items-center py-3 px-4 gap-2">
                    <div>
                        <span class="small text-secondary text-uppercase d-block">Order Reference</span>
                        <code class="text-info fw-bold fs-6"><?= htmlspecialchars($ord['order_ref']) ?></code>
                    </div>
                    <div>
                        <span class="small text-secondary text-uppercase d-block">Courier Tracking</span>
                        <span class="small fw-semibold"><?= htmlspecialchars($ord['tracking_number'] ?: 'Allocating...') ?></span>
                    </div>
                    <div>
                        <span class="small text-secondary text-uppercase d-block">Delivery Address</span>
                        <span class="small"><?= htmlspecialchars($ord['shipping_address']) ?>, <?= htmlspecialchars($ord['postcode']) ?></span>
                    </div>
                    <div class="text-end d-flex align-items-center gap-3">
                        <div>
                            <span class="badge <?= $stage >= 5 ? 'bg-success' : 'bg-info text-dark' ?> mb-1"><?= htmlspecialchars($ord['status']) ?></span>
                            <div class="fw-bold">Total: £<?= number_format((float)$ord['total_gbp'], 2) ?></div>
                        </div>
                        <a href="track.php?ref=<?= urlencode($ord['order_ref']) ?>" class="btn btn-outline-info btn-sm fw-semibold">
                            <i class="bi bi-geo-alt-fill me-1"></i>Track Parcel
                        </a>
                    </div>
                </div>
                <div class="card-body p-4">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="text-muted small">
                            <tr>
                                <th>Product</th>
                                <th>Department</th>
                                <th class="text-center">Qty</th>
                                <th class="text-end">Unit Price</th>
                                <th class="text-end">Line Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lineItems as $li): ?>
                            <tr>
                                <td class="fw-semibold"><?= htmlspecialchars($li['product_name']) ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($li['category']) ?></span></td>
                                <td class="text-center"><?= (int)$li['quantity'] ?></td>
                                <td class="text-end">£<?= number_format((float)$li['unit_price'], 2) ?></td>
                                <td class="text-end fw-semibold">£<?= number_format((float)$li['unit_price'] * (int)$li['quantity'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="text-end text-muted small mt-3 pt-2 border-top">
                        Last Scan: <?= htmlspecialchars($ord['last_scan_location'] ?? 'UK Fulfillment Centre') ?> &bull;
                        Subtotal: £<?= number_format((float)$ord['subtotal'], 2) ?> &bull;
                        Includes UK VAT (20%): £<?= number_format((float)$ord['vat_amount'], 2) ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php require_once 'footer.php'; ?>
