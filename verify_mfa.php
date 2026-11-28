<?php
require_once 'db.php';
if (!isset($_SESSION['pending_mfa_user_id'])) {
    header("Location: login.php");
    exit();
}

$error = '';
$userId = $_SESSION['pending_mfa_user_id'];

$stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user) {
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $enteredCode = trim($_POST['mfa_code'] ?? '');

    if (verifyTotpCode($user['totp_secret'], $enteredCode)) {
        session_regenerate_id(true);
        unset($_SESSION['pending_mfa_user_id'], $_SESSION['setup_totp_secret'], $_SESSION['setup_totp_email']);

        $_SESSION['user_id']   = $user['user_id'];
        $_SESSION['full_name'] = $user['full_name'];
        $_SESSION['role']      = $user['role'];

        header($user['role'] === 'admin' ? "Location: admin.php" : "Location: index.php");
        exit();
    } else {
        $error = "Invalid Authenticator code. Please wait for the next 30-second code and try again.";
    }
}

$setupQr = '';
if (!empty($_SESSION['setup_totp_secret'])) {
    $otpauth = "otpauth://totp/" . rawurlencode("CloudCart:" . $_SESSION['setup_totp_email']) . "?secret=" . $_SESSION['setup_totp_secret'] . "&issuer=" . rawurlencode("CloudCart");
    $setupQr = "https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=" . urlencode($otpauth);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – Authenticator 2FA</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5" style="max-width: 450px;">
    <div class="card shadow-sm p-4">
        <h3 class="mb-2 text-primary">Two-Factor Authentication</h3>
        <p class="text-muted small">Open your Authenticator app and enter the 6-digit code for <strong>CloudCart</strong>.</p>

        <?php if ($setupQr): ?>
            <div class="alert alert-warning small">
                <strong>First-Time 2FA Setup:</strong> Scan this QR code in your Authenticator app now:
                <div class="text-center mt-2">
                    <img src="<?= htmlspecialchars($setupQr) ?>" alt="Setup QR" class="img-thumbnail">
                    <div class="mt-1">Key: <code><?= htmlspecialchars($_SESSION['setup_totp_secret']) ?></code></div>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label">6-Digit Authenticator Code</label>
                <input type="text" name="mfa_code" class="form-control text-center fs-4" maxlength="6" placeholder="000000" required autofocus>
            </div>
            <button type="submit" class="btn btn-success w-100">Verify & Sign In</button>
        </form>
    </div>
</div>
</body>
</html>
