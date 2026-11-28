<?php
require_once 'db.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId    = $_SESSION['user_id'];
    $productId = trim($_POST['product_id'] ?? '');
    $category  = trim($_POST['category'] ?? 'General');
    $redirect  = $_POST['redirect'] ?? 'index.php';

    if ($productId !== '') {
        $check = $pdo->prepare("SELECT wishlist_id FROM Wishlist WHERE user_id = ? AND product_id = ?");
        $check->execute([$userId, $productId]);

        if ($check->fetch()) {
            $del = $pdo->prepare("DELETE FROM Wishlist WHERE user_id = ? AND product_id = ?");
            $del->execute([$userId, $productId]);
        } else {
            $ins = $pdo->prepare("INSERT INTO Wishlist (user_id, product_id, category) VALUES (?, ?, ?)");
            $ins->execute([$userId, $productId, $category]);
        }
    }
    header("Location: " . $redirect);
    exit();
}
