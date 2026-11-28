<?php require_once 'db.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – Storefront</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-dark bg-dark px-4">
    <a class="navbar-brand fw-bold" href="index.php">CloudCart</a>
    <div>
        <?php if (isset($_SESSION['user_id'])): ?>
            <span class="text-light me-3">Welcome, <?= htmlspecialchars($_SESSION['full_name']) ?> (<?= htmlspecialchars($_SESSION['role']) ?>)</span>
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <a href="admin.php" class="btn btn-warning btn-sm me-2">Admin Portal</a>
            <?php endif; ?>
            <a href="logout.php" class="btn btn-outline-light btn-sm">Logout</a>
        <?php else: ?>
            <a href="login.php" class="btn btn-outline-light btn-sm me-2">Login</a>
            <a href="register.php" class="btn btn-primary btn-sm">Register</a>
        <?php endif; ?>
    </div>
</nav>
<div class="container mt-5">
    <div class="alert alert-success">CloudCart Azure App Service & Azure SQL Authentication is active!</div>
</div>
</body>
</html>
