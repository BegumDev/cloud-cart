<?php
require_once 'db.php';
if (!isset($_SESSION['pending_mfa_user_id'])) {
    header("Location: login.php");
    exit();
}

$error = '';
$userId = $_SESSION['pending_mfa_user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enteredCode = trim($_POST['mfa_code'] ?? '');

    $stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ? AND mfa_code = ? AND mfa_expires_at > GETUTCDATE()");
    $stmt->execute([$userId, $enteredCode]);
    $user = $stmt->fetch();

    if ($user) {
        $clear = $pdo->prepare("UPDATE Users SET mfa_code = NULL, mfa_expires_at = NULL WHERE user_id = ?");
        $clear->execute([$userId]);

        session_regenerate_id(true);
        unset($_SESSION['pending_mfa_user_id'], $_SESSION['demo_mfa_preview']);

        $_SESSION['user_id']   = $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role']      = $user['role'];

        header($user['role'] === 'admin' ? "Location: admin.php" : "Location: index.php");
        exit();
    } else {
        $error = "Invalid or expired verification code.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – MFA Verification</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5" style="max-width: 450px;">
    <div class="card shadow-sm p-4">
        <h3 class="mb-2 text-primary">Multi-Factor Authentication</h3>
        <p class="text-muted small">Enter the 6-digit security code generated for your login session.</p>
        <div class="alert alert-info py-2 small">
            <strong>Simulated OTP Delivery:</strong> Your verification code is <code><?= htmlspecialchars($_SESSION['demo_mfa_preview'] ?? '') ?></code>
        </div>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label">6-Digit Code</label>
                <input type="text" name="mfa_code" class="form-control text-center fs-4" maxlength="6" required autofocus>
            </div>
            <button type="submit" class="btn btn-success w-100">Verify & Complete Login</button>
        </form>
    </div>
</div>
</body>
</html>
