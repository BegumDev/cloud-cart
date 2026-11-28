<?php
require_once 'db.php';
require_once 'cosmos.php';
requireAdmin();

$cosmos = new CosmosClient();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'upsert') {
        $id          = trim($_POST['id'] ?? '') ?: 'prod-' . bin2hex(random_bytes(4));
        $oldCategory = trim($_POST['old_category'] ?? '');
        $name        = trim($_POST['name'] ?? '');
        $category    = trim($_POST['category'] ?? 'Laptops');
        $price       = (float)($_POST['price'] ?? 0);
        $stock       = (int)($_POST['stock'] ?? 0);
        $specs       = trim($_POST['specs'] ?? '');
        $image       = trim($_POST['image'] ?? '') ?: 'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=800&q=80';

        if ($name && $price > 0) {
            if ($oldCategory !== '' && $oldCategory !== $category) {
                $cosmos->deleteProduct($id, $oldCategory);
            }
            $cosmos->upsertProduct([
                'id'       => $id,
                'name'     => $name,
                'category' => $category,
                'price'    => $price,
                'stock'    => $stock,
                'specs'    => $specs,
                'image'    => $image
            ]);
            $msg = "Product '$name' saved successfully.";
        }
    } elseif ($action === 'delete') {
        $id       = $_POST['id'] ?? '';
        $category = $_POST['category'] ?? '';
        if ($id && $category && $cosmos->deleteProduct($id, $category)) {
            $msg = "Product removed from store inventory.";
        }
    }
}

$allProducts = $cosmos->getAllProducts();
$filterCat   = trim($_GET['dept'] ?? 'All');
$departments = ['All', 'Laptops', 'Audio', 'Monitors', 'Accessories'];

$products = array_filter($allProducts, function ($p) use ($filterCat) {
    return $filterCat === 'All' || strcasecmp($p['category'] ?? '', $filterCat) === 0;
});

$pageTitle = 'CloudCart UK – Inventory Management';
require_once 'header.php';
?>
<div class="container my-4 flex-grow-1">
    <?php if ($msg): ?>
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 rounded-4 p-4">
        <!-- Top Header Row: Title + Add New Product Button -->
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
                       href="admin.php?dept=<?= urlencode($dept) ?>">
                        <?= htmlspecialchars($dept) ?> <span class="badge <?= $filterCat === $dept ? 'bg-info text-dark' : 'bg-secondary' ?> ms-1"><?= $deptCount ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <!-- Full-Width Inventory Table -->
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
