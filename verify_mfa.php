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

$pageTitle = 'CloudCart UK – Two-Factor Verification';
require_once 'header.php';
?>
<div class="container my-5 flex-grow-1 d-flex align-items-center justify-content-center">
    <div class="card shadow-sm border-0 rounded-4 overflow-hidden" style="max-width: 440px; width: 100%;">
        <div class="auth-banner p-4 text-center">
            <i class="bi bi-phone-vibrate text-info fs-1"></i>
            <h4 class="fw-bold mt-2 mb-0">Two-Factor Authentication</h4>
            <p class="small text-light opacity-75 mb-0">Enter the 6-digit code from your Authenticator app</p>
        </div>
        <div class="p-4 bg-white">
            <?php if ($setupQr): ?>
                <div class="alert alert-warning small">
                    <strong>First-Time 2FA Setup:</strong> Scan this QR code in your Authenticator app now:
                    <div class="text-center mt-2">
                        <img src="<?= htmlspecialchars($setupQr) ?>" alt="Setup QR" class="img-thumbnail">
                        <div class="mt-1">Key: <code><?= htmlspecialchars($_SESSION['setup_totp_secret']) ?></code></div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($error): ?><div class="alert alert-danger small"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form method="POST">
                <div class="mb-4">
                    <label class="form-label fw-semibold small">6-Digit Authenticator Code</label>
                    <input type="text" name="mfa_code" class="form-control text-center fs-4 fw-bold" maxlength="6" placeholder="000000" required autofocus>
                </div>
                <button type="submit" class="btn btn-success w-100 fw-semibold py-2"><i class="bi bi-check2-circle me-1"></i>Verify &amp; Sign In</button>
            </form>
        </div>
    </div>
</div>
<?php require_once 'footer.php'; ?>
