<?php
require_once 'db.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'] ?? 'add';
    $productId = trim($_POST['product_id'] ?? '');
    $redirect  = $_POST['redirect'] ?? 'index.php';

    if ($action === 'add' && $productId !== '') {
        $_SESSION['cart'][$productId] = ($_SESSION['cart'][$productId] ?? 0) + 1;
    } elseif ($action === 'set_add' && $productId !== '') {
        $addQty = max(1, (int)($_POST['qty'] ?? 1));
        $_SESSION['cart'][$productId] = ($_SESSION['cart'][$productId] ?? 0) + $addQty;
    } elseif ($action === 'update' && $productId !== '') {
        $qty = max(0, (int)($_POST['qty'] ?? 0));
        if ($qty === 0) {
            unset($_SESSION['cart'][$productId]);
        } else {
            $_SESSION['cart'][$productId] = $qty;
        }
    } elseif ($action === 'remove' && $productId !== '') {
        unset($_SESSION['cart'][$productId]);
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
    }

    header("Location: " . $redirect);
    exit();
}
