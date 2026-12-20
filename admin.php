<?php
require_once 'db.php';
require_once 'cosmos.php';
require_once 'fulfillment_client.php';
requireAdmin();

$cosmos            = new CosmosClient();
$msg               = '';
$errorMsg          = '';
$allowedCategories = ['Laptops', 'Audio', 'Monitors', 'Accessories'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'upsert') {
        $id          = trim($_POST['id'] ?? '') ?: 'prod-' . bin2hex(random_bytes(4));
        $oldCategory = trim($_POST['old_category'] ?? '');
        $name        = trim($_POST['name'] ?? '');
        $category    = trim($_POST['category'] ?? 'Laptops');
        $price       = (float)($_POST['price'] ?? 0);
        $stock       = max(0, (int)($_POST['stock'] ?? 0));
        $specs       = trim($_POST['specs'] ?? '');
        $rawImage    = trim($_POST['image'] ?? '');
        $defaultImg  = 'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=800&q=80';
        $image       = $rawImage !== '' ? $rawImage : $defaultImg;

        if (!in_array($category, $allowedCategories, true)) {
            $errorMsg = "Invalid department selected.";
        } elseif (!$name || !is_finite($price) || $price <= 0) {
            $errorMsg = "Please enter a product name and a valid positive price.";
        } elseif (!filter_var($image, FILTER_VALIDATE_URL) || !str_starts_with(strtolower($image), 'https://')) {
            $errorMsg = "Product image URL must be a valid https:// URL.";
        } else {
            $res = $cosmos->upsertProduct([
                'id'       => $id,
                'name'     => $name,
                'category' => $category,
                'price'    => $price,
                'stock'    => $stock,
                'specs'    => $specs,
                'image'    => $image
            ]);
            if (!isset($res['_error'])) {
                if ($oldCategory !== '' && $oldCategory !== $category && in_array($oldCategory, $allowedCategories, true)) {
                    $cosmos->deleteProduct($id, $oldCategory);
                }
                $msg = "Product '$name' saved successfully.";
            } else {
                $errorMsg = "Failed to save product to Cosmos DB.";
            }
        }
    } elseif ($action === 'delete') {
        $id       = trim($_POST['id'] ?? '');
        $category = trim($_POST['category'] ?? '');
        if ($id === '' || !in_array($category, $allowedCategories, true)) {
            $errorMsg = "Invalid product ID or department.";
        } elseif ($cosmos->deleteProduct($id, $category)) {
            $msg = "Product removed from store inventory.";
        } else {
            $errorMsg = "Failed to delete product from Cosmos DB.";
        }
    } elseif ($action === 'advance_order') {
        $orderRef = trim($_POST['order_ref'] ?? '');
        if ($orderRef !== '') {
            $res = triggerOrderFulfillment($orderRef, 'advance');
            if ($res && !empty($res['ok'])) {
                $msg = "Royal Mail scan dispatched via Python Azure Function for {$orderRef}: " . ($res['status'] ?? 'Updated');
            } else {
                $errorMsg = "Unable to reach fulfillment function for {$orderRef}.";
            }
        }
    }
}

$allProducts = $cosmos->getAllProducts();
$viewTab     = trim($_GET['tab'] ?? 'inventory');
$filterCat   = trim($_GET['dept'] ?? 'All');
$departments = ['All', 'Laptops', 'Audio', 'Monitors', 'Accessories'];

$products = array_filter($allProducts, function ($p) use ($filterCat) {
    return $filterCat === 'All' || strcasecmp($p['category'] ?? '', $filterCat) === 0;
});

// Executive KPI Metrics (Cosmos DB + Azure SQL)
$lowStockCount  = count(array_filter($allProducts, fn($p) => (int)($p['stock'] ?? 0) < 5));
$inventoryValue = array_reduce($allProducts, fn($sum, $p) => $sum + ((float)($p['price'] ?? 0) * (int)($p['stock'] ?? 0)), 0.0);

$ordersStmt = $pdo->query("
    SELECT o.*, u.full_name, u.username
    FROM Orders o
    LEFT JOIN Users u ON o.user_id = u.user_id
    ORDER BY o.created_at DESC
");
$allOrders    = $ordersStmt->fetchAll();
$totalRevenue = array_reduce($allOrders, fn($sum, $o) => $sum + (float)($o['total_gbp'] ?? 0), 0.0);

$pageTitle = 'CloudCart – Admin Operations Portal';
require_once 'header.php';
?>
<div class="container my-4 flex-grow-1">
    <?php if ($msg): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($errorMsg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- Executive KPI Strip (Cross-Database Telemetry) -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-muted small fw-semibold text-uppercase">Total UK Revenue</div>
                <div class="fs-3 fw-bold text-dark mt-1">£<?= number_format($totalRevenue, 2) ?></div>
                <div class="small text-success"><i class="bi bi-database-check me-1"></i>Azure SQL Orders</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-muted small fw-semibold text-uppercase">Orders Processed</div>
                <div class="fs-3 fw-bold text-dark mt-1"><?= count($allOrders) ?></div>
                <div class="small text-info"><i class="bi bi-truck me-1"></i>Royal Mail Tracked 24</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-muted small fw-semibold text-uppercase">Live Stock Valuation</div>
                <div class="fs-3 fw-bold text-dark mt-1">£<?= number_format($inventoryValue, 0) ?></div>
                <div class="small text-primary"><i class="bi bi-hdd-network me-1"></i><?= count($allProducts) ?> SKUs in Cosmos DB</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-muted small fw-semibold text-uppercase">Low Stock Alerts</div>
                <div class="fs-3 fw-bold <?= $lowStockCount > 0 ? 'text-danger' : 'text-success' ?> mt-1"><?= $lowStockCount ?></div>
                <div class="small text-muted">Items with &lt; 5 units</div>
            </div>
        </div>
    </div>

    <!-- Primary Admin View Switcher -->
    <div class="d-flex gap-2 mb-3">
        <a href="admin.php?tab=inventory" class="btn <?= $viewTab === 'inventory' ? 'btn-dark' : 'btn-outline-dark' ?> fw-semibold">
            <i class="bi bi-box-seam me-1"></i>Product Inventory (<?= count($allProducts) ?>)
        </a>
        <a href="admin.php?tab=orders" class="btn <?= $viewTab === 'orders' ? 'btn-dark' : 'btn-outline-dark' ?> fw-semibold">
            <i class="bi bi-truck me-1"></i>Customer Orders &amp; Dispatch (<?= count($allOrders) ?>)
        </a>
    </div>

    <?php if ($viewTab === 'orders'): ?>
        <!-- Live Customer Orders & Serverless Dispatch Table -->
        <div class="card shadow-sm border-0 rounded-4 p-4">
            <div class="mb-3">
                <h4 class="fw-bold mb-1">UK Order Fulfillment &amp; Courier Dispatch</h4>
                <p class="text-muted small mb-0">Trigger live Royal Mail scan milestones via your Python Azure Function microservice</p>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>Order Ref</th>
                            <th>Customer</th>
                            <th>Postcode</th>
                            <th>Total (GBP)</th>
                            <th>Tracking ID</th>
                            <th>Fulfillment Status</th>
                            <th class="text-end">Dispatch Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($allOrders)): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No customer orders recorded yet.</td></tr>
                        <?php else: ?>
                            <?php foreach ($allOrders as $ord):
                                $stg = (int)($ord['tracking_stage'] ?? 1);
                            ?>
                            <tr>
                                <td><code><?= htmlspecialchars($ord['order_ref']) ?></code></td>
                                <td>
                                    <div class="fw-semibold"><?= htmlspecialchars($ord['full_name'] ?? 'Customer') ?></div>
                                    <div class="text-muted small">@<?= htmlspecialchars($ord['username'] ?? '') ?></div>
                                </td>
                                <td><strong><?= htmlspecialchars($ord['postcode']) ?></strong></td>
                                <td class="fw-semibold">£<?= number_format((float)$ord['total_gbp'], 2) ?></td>
                                <td><span class="badge bg-dark"><?= htmlspecialchars($ord['tracking_number'] ?: 'Pending') ?></span></td>
                                <td>
                                    <span class="badge <?= $stg >= 5 ? 'bg-success' : 'bg-info text-dark' ?>">
                                        Stage <?= $stg ?>/5: <?= htmlspecialchars($ord['status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <?php if ($stg < 5): ?>
                                        <form method="POST" class="d-inline">
                                            <?= csrfField() ?>
                                            <input type="hidden" name="action" value="advance_order">
                                            <input type="hidden" name="order_ref" value="<?= htmlspecialchars($ord['order_ref']) ?>">
                                            <button type="submit" class="btn btn-outline-primary btn-sm fw-semibold">
                                                <i class="bi bi-fast-forward-fill me-1"></i>Scan Next Hub
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-success small fw-semibold"><i class="bi bi-check2-all"></i> Delivered</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <!-- Inventory Management Card -->
        <div class="card shadow-sm border-0 rounded-4 p-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <div>
                    <h4 class="fw-bold mb-1">Live Store Inventory <span class="badge bg-dark ms-1"><?= count($products) ?></span></h4>
                    <p class="text-muted small mb-0">Manage hardware catalogue, pricing (GBP inc. VAT), and UK stock levels</p>
                </div>
                <button type="button" class="btn btn-dark fw-semibold px-3" onclick="openAddModal()">
                    <i class="bi bi-plus-lg me-1"></i>Add New Product
                </button>
            </div>

            <!-- Department Clustering Menu -->
            <ul class="nav nav-pills mb-4 pb-2 border-bottom gap-1">
                <?php foreach ($departments as $dept):
                    $deptCount = $dept === 'All'
                        ? count($allProducts)
                        : count(array_filter($allProducts, fn($item) => strcasecmp($item['category'] ?? '', $dept) === 0));
                ?>
                    <li class="nav-item">
                        <a class="nav-link py-1 px-3 <?= $filterCat === $dept ? 'active bg-dark' : 'text-dark bg-light' ?>"
                           href="admin.php?tab=inventory&dept=<?= urlencode($dept) ?>">
                            <?= htmlspecialchars($dept) ?> <span class="badge <?= $filterCat === $dept ? 'bg-info text-dark' : 'bg-secondary' ?> ms-1"><?= $deptCount ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>

            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>SKU</th>
                            <th>Product</th>
                            <th>Department</th>
                            <th>Price (GBP)</th>
                            <th>Stock</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No products found in this department.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($products as $p): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($p['id']) ?></code></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="<?= htmlspecialchars($p['image'] ?? '') ?>" class="rounded" style="width: 42px; height: 42px; object-fit: cover;">
                                        <div>
                                            <div class="fw-semibold"><?= htmlspecialchars($p['name']) ?></div>
                                            <div class="text-muted small text-truncate" style="max-width: 320px;"><?= htmlspecialchars($p['specs'] ?? '') ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($p['category']) ?></span></td>
                                <td class="fw-semibold">£<?= number_format((float)$p['price'], 2) ?></td>
                                <td>
                                    <?php $stk = (int)$p['stock']; ?>
                                    <span class="badge <?= $stk > 5 ? 'bg-success-subtle text-success' : ($stk > 0 ? 'bg-warning-subtle text-warning-emphasis' : 'bg-danger-subtle text-danger') ?>">
                                        <?= $stk ?> in stock
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm me-1"
                                            title="Edit Product"
                                            data-product='<?= htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8') ?>'
                                            onclick="openEditModal(this)">
                                        <i class="bi bi-pencil-square"></i> Edit
                                    </button>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Remove this item from the store?');">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($p['id']) ?>">
                                        <input type="hidden" name="category" value="<?= htmlspecialchars($p['category']) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete Product">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<!-- Compact Modal Overlay for Add / Edit Product -->
<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header bg-dark text-white rounded-top-4">
                <h5 class="modal-title fw-bold" id="productModalTitle">Add New Product</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrfField() ?>
                <div class="modal-body p-4">
                    <input type="hidden" name="action" value="upsert">
                    <input type="hidden" name="old_category" id="prod_old_category">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Product SKU / ID</label>
                        <input type="text" name="id" id="prod_id" class="form-control form-control-sm" placeholder="Leave blank for auto-generated SKU">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Product Name</label>
                        <input type="text" name="name" id="prod_name" class="form-control form-control-sm" required>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-5">
                            <label class="form-label small fw-semibold">Department</label>
                            <select name="category" id="prod_category" class="form-select form-select-sm">
                                <option value="Laptops">Laptops</option>
                                <option value="Audio">Audio</option>
                                <option value="Monitors">Monitors</option>
                                <option value="Accessories">Accessories</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Price (£ GBP)</label>
                            <input type="number" step="0.01" name="price" id="prod_price" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-semibold">Stock</label>
                            <input type="number" name="stock" id="prod_stock" class="form-control form-control-sm" value="10" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Technical Specifications</label>
                        <input type="text" name="specs" id="prod_specs" class="form-control form-control-sm" placeholder="CPU • RAM • Display..." required>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Product Image URL</label>
                        <input type="url" name="image" id="prod_image" class="form-control form-control-sm" placeholder="https://...">
                    </div>
                </div>
                <div class="modal-footer bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-dark btn-sm fw-semibold px-4" id="productModalSubmit">Save Product</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let modalInstance = null;
function getModal() {
    if (!modalInstance) {
        modalInstance = new bootstrap.Modal(document.getElementById('productModal'));
    }
    return modalInstance;
}

function openAddModal() {
    document.getElementById('productModalTitle').textContent = 'Add New Product';
    document.getElementById('productModalSubmit').textContent = 'Save New Product';
    document.getElementById('prod_id').value = '';
    document.getElementById('prod_id').readOnly = false;
    document.getElementById('prod_old_category').value = '';
    document.getElementById('prod_name').value = '';
    document.getElementById('prod_category').value = 'Laptops';
    document.getElementById('prod_price').value = '';
    document.getElementById('prod_stock').value = '10';
    document.getElementById('prod_specs').value = '';
    document.getElementById('prod_image').value = '';
    getModal().show();
}

function openEditModal(btn) {
    const p = JSON.parse(btn.getAttribute('data-product'));
    document.getElementById('productModalTitle').textContent = 'Edit Product';
    document.getElementById('productModalSubmit').textContent = 'Update Product';
    document.getElementById('prod_id').value = p.id || '';
    document.getElementById('prod_id').readOnly = true;
    document.getElementById('prod_old_category').value = p.category || '';
    document.getElementById('prod_name').value = p.name || '';
    document.getElementById('prod_category').value = p.category || 'Laptops';
    document.getElementById('prod_price').value = p.price || '';
    document.getElementById('prod_stock').value = p.stock ?? 0;
    document.getElementById('prod_specs').value = p.specs || '';
    document.getElementById('prod_image').value = p.image || '';
    getModal().show();
}
</script>
<?php require_once 'footer.php'; ?>
