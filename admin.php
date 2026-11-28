<?php
require_once 'db.php';
require_once 'cosmos.php';
requireAdmin();

$cosmos = new CosmosClient();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'upsert') {
        $id       = trim($_POST['id'] ?? '') ?: 'prod-' . bin2hex(random_bytes(4));
        $name     = trim($_POST['name'] ?? '');
        $category = trim($_POST['category'] ?? 'Laptops');
        $price    = (float)($_POST['price'] ?? 0);
        $stock    = (int)($_POST['stock'] ?? 0);
        $specs    = trim($_POST['specs'] ?? '');
        $image    = trim($_POST['image'] ?? '') ?: 'https://images.unsplash.com/photo-1518770660439-4636190af475?auto=format&fit=crop&w=800&q=80';

        if ($name && $price > 0) {
            $cosmos->upsertProduct([
                'id'       => $id,
                'name'     => $name,
                'category' => $category,
                'price'    => $price,
                'stock'    => $stock,
                'specs'    => $specs,
                'image'    => $image
            ]);
            $msg = "Product '$name' saved to Azure Cosmos DB!";
        }
    } elseif ($action === 'delete') {
        $id       = $_POST['id'] ?? '';
        $category = $_POST['category'] ?? '';
        if ($id && $category && $cosmos->deleteProduct($id, $category)) {
            $msg = "Product removed from Azure Cosmos DB.";
        }
    }
}

$products = $cosmos->getAllProducts();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – Admin Inventory Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-4 py-3">
    <a class="navbar-brand fw-bold" href="admin.php"><i class="bi bi-shield-lock text-warning me-2"></i>CloudCart Admin</a>
    <div>
        <span class="text-warning me-3 small">Admin: <?= htmlspecialchars($_SESSION['full_name']) ?></span>
        <a href="index.php" class="btn btn-outline-light btn-sm me-2">View Storefront</a>
        <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
</nav>

<div class="container my-4">
    <?php if ($msg): ?><div class="alert alert-success"><?= htmlspecialchars($msg) ?></div><?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card shadow-sm p-4">
                <h5 class="fw-bold mb-3">Add / Update Tech Product</h5>
                <form method="POST">
                    <input type="hidden" name="action" value="upsert">
                    <div class="mb-2">
                        <label class="form-label small">Product ID (leave blank for new)</label>
                        <input type="text" name="id" class="form-control form-control-sm" placeholder="e.g. prod-macbook-pro-16">
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Product Name</label>
                        <input type="text" name="name" class="form-control form-control-sm" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Category (Partition Key)</label>
                        <select name="category" class="form-select form-select-sm">
                            <option value="Laptops">Laptops</option>
                            <option value="Audio">Audio</option>
                            <option value="Monitors">Monitors</option>
                            <option value="Accessories">Accessories</option>
                        </select>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col">
                            <label class="form-label small">Price ($)</label>
                            <input type="number" step="0.01" name="price" class="form-control form-control-sm" required>
                        </div>
                        <div class="col">
                            <label class="form-label small">Stock Qty</label>
                            <input type="number" name="stock" class="form-control form-control-sm" value="10" required>
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small">Key Specs</label>
                        <input type="text" name="specs" class="form-control form-control-sm" placeholder="CPU • RAM • Display..." required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Image URL</label>
                        <input type="url" name="image" class="form-control form-control-sm" placeholder="https://...">
                    </div>
                    <button type="submit" class="btn btn-primary w-100 btn-sm fw-semibold">Save to Cosmos DB</button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card shadow-sm p-4">
                <h5 class="fw-bold mb-3">Live Cosmos DB Inventory (<?= count($products) ?> items)</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle small">
                        <thead class="table-dark">
                            <tr>
                                <th>ID</th>
                                <th>Product</th>
                                <th>Category</th>
                                <th>Price</th>
                                <th>Stock</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($products as $p): ?>
                            <tr>
                                <td><code><?= htmlspecialchars($p['id']) ?></code></td>
                                <td class="fw-semibold"><?= htmlspecialchars($p['name']) ?></td>
                                <td><span class="badge bg-secondary"><?= htmlspecialchars($p['category']) ?></span></td>
                                <td>$<?= number_format((float)$p['price'], 2) ?></td>
                                <td><?= (int)$p['stock'] ?></td>
                                <td>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Delete this product from Cosmos DB?');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($p['id']) ?>">
                                        <input type="hidden" name="category" value="<?= htmlspecialchars($p['category']) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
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
</body>
</html>
