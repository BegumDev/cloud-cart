<?php
require_once 'db.php';
requireLogin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $productId = trim($_POST['product_id'] ?? '');
    $category  = trim($_POST['category'] ?? 'General');
    $redirect  = safeRedirectUrl($_POST['redirect'] ?? 'index.php');

    if ($productId !== '' && ($_SESSION['role'] ?? '') !== 'admin') {
        $check = $pdo->prepare("SELECT wishlist_id FROM Wishlist WHERE user_id = ? AND product_id = ?");
        $check->execute([$_SESSION['user_id'], $productId]);
        $existing = $check->fetch();

        if ($existing) {
            $del = $pdo->prepare("DELETE FROM Wishlist WHERE wishlist_id = ?");
            $del->execute([$existing['wishlist_id']]);
            $_SESSION['toast_msg'] = 'Removed item from your saved wishlist.';
        } else {
            $ins = $pdo->prepare("INSERT INTO Wishlist (user_id, product_id, category) VALUES (?, ?, ?)");
            $ins->execute([$_SESSION['user_id'], $productId, $category]);
            $_SESSION['toast_msg'] = 'Saved item to your UK wishlist.';
        }
    }

    header("Location: " . $redirect);
    exit();
}

header("Location: index.php");
exit();
