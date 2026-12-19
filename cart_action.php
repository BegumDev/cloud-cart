<?php
require_once 'db.php';

if (!isset($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action    = $_POST['action'] ?? 'add';
    $productId = trim($_POST['product_id'] ?? '');
    $redirect  = safeRedirectUrl($_POST['redirect'] ?? 'index.php');

    if ($action === 'add' && $productId !== '') {
        $_SESSION['cart'][$productId] = min(99, ($_SESSION['cart'][$productId] ?? 0) + 1);
        $_SESSION['toast_msg'] = 'Item added to your UK shopping basket.';
    } elseif ($action === 'set_add' && $productId !== '') {
        $addQty = max(1, min(99, (int)($_POST['qty'] ?? 1)));
        $_SESSION['cart'][$productId] = min(99, ($_SESSION['cart'][$productId] ?? 0) + $addQty);
        $_SESSION['toast_msg'] = "Added {$addQty} unit(s) to your UK shopping basket.";
    } elseif ($action === 'update' && $productId !== '') {
        $qty = max(0, min(99, (int)($_POST['qty'] ?? 0)));
        if ($qty === 0) {
            unset($_SESSION['cart'][$productId]);
            $_SESSION['toast_msg'] = 'Item removed from basket.';
        } else {
            $_SESSION['cart'][$productId] = $qty;
            $_SESSION['toast_msg'] = 'Basket quantity updated.';
        }
    } elseif ($action === 'remove' && $productId !== '') {
        unset($_SESSION['cart'][$productId]);
        $_SESSION['toast_msg'] = 'Item removed from basket.';
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
    }

    header("Location: " . $redirect);
    exit();
}

header("Location: index.php");
exit();
