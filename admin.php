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
            // If partition key (category) changed during an edit, remove old partition record first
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
            $msg = "Product '$name' saved to store inventory!";
        }
    } elseif ($action === 'delete') {
        $id       = $_POST['id'] ?? '';
        $category = $_POST['category'] ?? '';
        if ($id && $category && $cosmos->deleteProduct($id, $category)) {
            $msg = "Product removed from store inventory.";
        }
    } elseif ($action === 'reseed_uk') {
        $cosmos->seedSampleTechProducts(true);
        $msg = "UK (£ GBP) product catalogue refreshed!";
    }
}

$products = $cosmos->getAllProducts();

// Pre-fill form if ?edit=product_id is clicked
$editProduct = null;
if (isset($_GET['edit'])) {
    foreach ($products as $item) {
        if ($item['id'] === $_GET['edit']) {
            $editProduct = $item;
            break;
        }
    }
}

$pageTitle = 'CloudCart UK – Inventory Management';
require_once 'header.php';
?>
<div class="container my-4 flex-grow-1">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h3 class="fw-bold mb-0"><i class="bi bi-sliders text-warning me-2"></i>Inventory Management</h3>
            <p class="text-muted small mb-0">Add, edit, or remove UK hardware products in real time</p>
        </div>
        <form method="POST" class="d-inline">
            <input type="hidden" name="action" value="reseed_uk">
            <button type="submit" class="btn btn-outline-dark btn-sm"><i class="bi bi-arrow-repeat me-1"></i>Sync Default UK Catalogue (£)</button>
        </form>
    </div>

    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm border-0 p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0"><?= $editProduct ? 'Edit Product' : 'Add New Product' ?></h5>
                    <?php if ($editProduct): ?>
                        <a href="admin.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
                    <?php endif; ?>
                </div>
                <form method="POST">
                    <input type="hidden" name="action" value="upsert">
                    <input type="hidden" name="old_category" value="<?= htmlspecialchars($editProduct['category'] ?? '') ?>">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Product SKU / ID</label>
                        <input type="text" name="id" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($editProduct['id'] ?? '') ?>"
                               <?= $editProduct ? 'readonly' : 'placeholder="Leave blank for auto SKU"' ?>>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Product Name</label>
                        <input type="text" name="name" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($editProduct['name'] ?? '') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Department</label>
                        <select name="category" class="form-select form-select-sm">
                            <?php foreach (['Laptops', 'Audio', 'Monitors', 'Accessories'] as $dept): ?>
                                <option value="<?= $dept ?>" <?= (($editProduct['category'] ?? '') === $dept) ? 'selected' : '' ?>><?= $dept ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col">
                            <label class="form-label small fw-semibold">Price (£ GBP inc. VAT)</label>
                            <input type="number" step="0.01" name="price" class="form-control form-control-sm"
                                   value="<?= htmlspecialchars((string)($editProduct['price'] ?? '')) ?>" required>
                        </div>
                        <div class="col">
                            <label class="form-label small fw-semibold">Stock Qty</label>
                            <input type="number" name="stock" class="form-control form-control-sm"
                                   value="<?= htmlspecialchars((string)($editProduct['stock'] ?? '10')) ?>" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Technical Specifications</label>
                        <input type="text" name="specs" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($editProduct['specs'] ?? '') ?>" placeholder="CPU • RAM • Display..." required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Product Image URL</label>
                        <input type="url" name="image" class="form-control form-control-sm"
                               value="<?= htmlspecialchars($editProduct['image'] ?? '') ?>" placeholder="https://...">
                    </div>
                    <button type="submit" class="btn <?= $editProduct ? 'btn-primary' : 'btn-dark' ?> w-100 btn-sm fw-semibold">
                        <i class="bi bi-check2-circle me-1"></i><?= $editProduct ? 'Update Product' : 'Save New Product' ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm border-0 p-4">
                <h5 class="fw-bold mb-3">Live Store Inventory (<?= count($products) ?> items)</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle small">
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
                            <?php foreach ($products as $p): ?>
                            <tr class="<?= (($editProduct['id'] ?? '') === $p['id']) ? 'table-primary' : '' ?>">
                                <td><code><?= htmlspecialchars($p['id']) ?></code></td>
                                <td class="fw-semibold"><?= htmlspecialchars($p['name']) ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($p['category']) ?></span></td>
                                <td>£<?= number_format((float)$p['price'], 2) ?></td>
                                <td><?= (int)$p['stock'] ?></td>
                                <td class="text-end text-nowrap">
                                    <a href="admin.php?edit=<?= urlencode($p['id']) ?>" class="btn btn-outline-primary btn-sm me-1" title="Edit Product">
                                        <i class="bi bi-pencil-square"></i>
                                    </a>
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
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require_once 'footer.php'; ?>
