<?php
require_once 'db.php';
requireAdmin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – Admin Portal</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<nav class="navbar navbar-dark bg-dark px-4">
    <a class="navbar-brand fw-bold" href="index.php">CloudCart Admin</a>
    <div>
        <span class="text-warning me-3">Admin: <?= htmlspecialchars($_SESSION['full_name']) ?></span>
        <a href="index.php" class="btn btn-outline-light btn-sm me-2">Storefront</a>
        <a href="logout.php" class="btn btn-danger btn-sm">Logout</a>
    </div>
</nav>
<div class="container mt-5">
    <div class="alert alert-warning">
        <strong>RBAC Verified!</strong> Authenticated via TOTP 2FA as an Administrator.
    </div>
</div>
</body>
</html>
