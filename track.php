<?php
require_once 'db.php';
require_once 'fulfillment_client.php';
requireLogin();

$orderRef = trim($_GET['ref'] ?? '');
$scanMsg  = '';

// Handle manual courier scan simulation via Python Azure Function (ownership checked first)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['advance_scan'])) {
    verifyCsrf();
    $targetRef = trim($_POST['order_ref'] ?? '');
    $ownCheck = $pdo->prepare("SELECT order_ref FROM Orders WHERE order_ref = ? AND user_id = ?");
    $ownCheck->execute([$targetRef, $_SESSION['user_id']]);
    if ($ownCheck->fetch()) {
        $res = triggerOrderFulfillment($targetRef, 'advance');
        $scanMsg = ($res && !empty($res['ok']))
            ? "Courier scan recorded via Azure Function: " . ($res['status'] ?? 'Updated')
            : "Unable to reach fulfillment service right now.";
        $orderRef = $targetRef;
    } else {
        http_response_code(403);
        die("403 Forbidden: You do not have permission to update this order.");
    }
}

$stmt = $pdo->prepare("SELECT * FROM Orders WHERE order_ref = ? AND user_id = ?");
$stmt->execute([$orderRef, $_SESSION['user_id']]);
$order = $stmt->fetch();

if (!$order) {
    header("Location: orders.php");
    exit();
}

// If order hasn't been initialized with a tracking number yet, initialize via Azure Function
if (empty($order['tracking_number'])) {
    triggerOrderFulfillment($order['order_ref'], 'init');
    $stmt->execute([$orderRef, $_SESSION['user_id']]);
    $order = $stmt->fetch();
}

$currentStage = (int)($order['tracking_stage'] ?? 1);

$milestones = [
    1 => ['title' => 'Order Confirmed', 'hub' => 'CloudCart UK Order Processing', 'icon' => 'bi-receipt'],
    2 => ['title' => 'Picked & Packed at UK Warehouse', 'hub' => 'Cardiff National Fulfillment Centre (CF10)', 'icon' => 'bi-box-seam'],
    3 => ['title' => 'In Transit - Regional Sortation', 'hub' => 'Midlands Super Hub (Coventry)', 'icon' => 'bi-truck'],
    4 => ['title' => 'Out for Delivery with Courier', 'hub' => 'Local Royal Mail Delivery Office', 'icon' => 'bi-bicycle'],
    5 => ['title' => 'Delivered - Signed by Recipient', 'hub' => $order['shipping_address'] . ', ' . $order['postcode'], 'icon' => 'bi-house-check-fill'],
];

$pageTitle = 'CloudCart UK – Track Parcel ' . ($order['tracking_number'] ?? '');
require_once 'header.php';
?>
<div class="container my-5 flex-grow-1" style="max-width: 820px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0"><i class="bi bi-geo-alt-fill text-info me-2"></i>Live UK Parcel Tracking</h3>
            <p class="text-muted small mb-0">Order <code><?= htmlspecialchars($order['order_ref']) ?></code> &bull; <?= htmlspecialchars($order['courier_name'] ?? 'Royal Mail Tracked 24') ?></p>
        </div>
        <a href="orders.php" class="btn btn-outline-dark btn-sm"><i class="bi bi-arrow-left me-1"></i>Back to Orders</a>
    </div>

    <?php if ($scanMsg): ?>
        <div class="alert alert-info shadow-sm small"><i class="bi bi-broadcast me-2"></i><?= htmlspecialchars($scanMsg) ?></div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 rounded-4 overflow-hidden mb-4">
        <div class="bg-dark text-white p-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <span class="small text-secondary text-uppercase d-block">Tracking Number</span>
                <span class="fs-4 fw-bold text-info"><?= htmlspecialchars($order['tracking_number'] ?? 'Pending') ?></span>
            </div>
            <div>
                <span class="small text-secondary text-uppercase d-block">Current Status</span>
                <span class="badge <?= $currentStage >= 5 ? 'bg-success' : 'bg-info text-dark' ?> fs-6"><?= htmlspecialchars($order['status']) ?></span>
            </div>
            <div class="text-end">
                <span class="small text-secondary text-uppercase d-block">Destination</span>
                <span class="fw-semibold"><?= htmlspecialchars($order['postcode']) ?> (UK)</span>
            </div>
        </div>

        <div class="p-4 p-md-5 bg-white">
            <!-- Progress Bar -->
            <div class="progress mb-4" style="height: 10px;">
                <div class="progress-bar <?= $currentStage >= 5 ? 'bg-success' : 'bg-info' ?>"
                     role="progressbar"
                     style="width: <?= ($currentStage / 5) * 100 ?>%;"></div>
            </div>

            <!-- 5-Step Courier Timeline -->
            <div class="d-flex flex-column gap-3">
                <?php foreach ($milestones as $step => $info):
                    $completed = ($step <= $currentStage);
                    $isCurrent = ($step === $currentStage);
                ?>
                <div class="d-flex align-items-start gap-3 p-3 rounded-3 <?= $isCurrent ? 'bg-info bg-opacity-10 border border-info' : ($completed ? 'bg-light' : 'opacity-50') ?>">
                    <div class="rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 <?= $completed ? 'bg-dark text-info' : 'bg-secondary text-white' ?>" style="width: 40px; height: 40px;">
                        <i class="bi <?= $info['icon'] ?>"></i>
                    </div>
                    <div class="flex-grow-1">
                        <div class="d-flex justify-content-between align-items-center">
                            <h6 class="fw-bold mb-0"><?= htmlspecialchars($info['title']) ?></h6>
                            <?php if ($isCurrent): ?>
                                <span class="badge bg-dark">Latest Scan</span>
                            <?php elseif ($completed): ?>
                                <span class="text-success small fw-semibold"><i class="bi bi-check2-all"></i> Completed</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-muted small"><?= htmlspecialchars($info['hub']) ?></div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center mt-4 pt-3 border-top gap-2">
                <div class="text-muted small">
                    Last Hub Scan: <strong><?= htmlspecialchars($order['last_scan_location'] ?? '') ?></strong>
                    (<?= date('d M Y, H:i', strtotime($order['last_scan_at'] ?? 'now')) ?> UTC)
                </div>

                <?php if ($currentStage < 5): ?>
                    <form method="POST">
                        <?= csrfField() ?>
                        <input type="hidden" name="order_ref" value="<?= htmlspecialchars($order['order_ref']) ?>">
                        <button type="submit" name="advance_scan" class="btn btn-dark btn-sm fw-semibold">
                            <i class="bi bi-fast-forward-fill me-1"></i>Simulate Next Courier Scan
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require_once 'footer.php'; ?>
