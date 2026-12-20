<?php
require_once 'db.php';
if (!isset($_SESSION['pending_mfa_user_id'])) {
    if (isset($_SESSION['user_id'])) {
        header(($_SESSION['role'] ?? '') === 'admin' ? "Location: admin.php" : "Location: index.php");
    } else {
        header("Location: login.php");
    }
    exit();
}

$error  = '';
$userId = $_SESSION['pending_mfa_user_id'];

$stmt = $pdo->prepare("SELECT * FROM Users WHERE user_id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

if (!$user || empty($user['totp_secret'])) {
    unset($_SESSION['pending_mfa_user_id']);
    header("Location: login.php");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!checkRateLimit('mfa', 5, 300)) {
        $error = "Too many invalid codes. Please wait 5 minutes and try again.";
    } else {
        $enteredCode = trim($_POST['mfa_code'] ?? '');

        if (verifyTotpCode((string)$user['totp_secret'], $enteredCode)) {
            clearRateLimit('mfa');
            session_regenerate_id(true);
            unset($_SESSION['pending_mfa_user_id'], $_SESSION['setup_totp_secret'], $_SESSION['setup_totp_email']);

            $_SESSION['user_id']   = $user['user_id'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role']      = $user['role'];

            session_write_close();
            header($user['role'] === 'admin' ? "Location: admin.php" : "Location: index.php");
            exit();
        } else {
            recordFailedAttempt('mfa', 300);
            $error = "Invalid Authenticator code. Please wait for the next 30-second code and try again.";
        }
    }
}

$setupSecret  = (string)($_SESSION['setup_totp_secret'] ?? '');
$setupOtpAuth = '';
if ($setupSecret !== '') {
    $setupOtpAuth = "otpauth://totp/" . rawurlencode("CloudCart:" . ($_SESSION['setup_totp_email'] ?? '')) . "?secret=" . $setupSecret . "&issuer=" . rawurlencode("CloudCart");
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
            <?php if ($setupSecret !== ''): ?>
                <div class="alert alert-warning small">
                    <strong>First-Time 2FA Setup:</strong> Enter this key in your Authenticator app (kept local, never sent to a third-party QR API):
                    <div class="text-center mt-2">
                        <code id="totpKey" class="fs-6 fw-bold d-block"><?= htmlspecialchars($setupSecret) ?></code>
                        <button type="button" class="btn btn-outline-secondary btn-sm mt-2" onclick="navigator.clipboard.writeText(document.getElementById('totpKey').textContent).then(() => { this.textContent = 'Copied!'; })">Copy Key</button>
                        <div class="mt-2 small text-break"><code><?= htmlspecialchars($setupOtpAuth) ?></code></div>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($error): ?><div class="alert alert-danger small"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form method="POST" onsubmit="const b = this.querySelector('button[type=submit]'); if (b.disabled) return false; b.disabled = true; b.innerHTML = 'Verifying…';">
                <?= csrfField() ?>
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
