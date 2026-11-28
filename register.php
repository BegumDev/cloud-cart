<?php
require_once 'db.php';
$error = '';
$qrUrl = '';
$secret = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username  = trim($_POST['username'] ?? '');
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password  = $_POST['password'] ?? '';

    if (!preg_match('/^[a-zA-Z0-9_-]{3,30}$/', $username)) {
        $error = "Username must be 3–30 characters (letters, numbers, underscores, or hyphens).";
    } elseif (!$full_name || !$email || strlen($password) < 8) {
        $error = "Please provide a valid name, email, and a password of at least 8 characters.";
    } else {
        $stmt = $pdo->prepare("SELECT user_id FROM Users WHERE email = ? OR username = ?");
        $stmt->execute([$email, $username]);

        if ($stmt->fetch()) {
            $error = "That username or email is already taken.";
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $secret = generateTotpSecret();
            $insert = $pdo->prepare("INSERT INTO Users (username, full_name, email, password_hash, role, mfa_enabled, totp_secret) VALUES (?, ?, ?, ?, 'customer', 1, ?)");
            $insert->execute([$username, $full_name, $email, $hash, $secret]);

            $otpauth = "otpauth://totp/" . rawurlencode("CloudCart:" . $username) . "?secret=" . $secret . "&issuer=" . rawurlencode("CloudCart");
            $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($otpauth);
        }
    }
}

$pageTitle = 'CloudCart UK – Create Account';
require_once 'header.php';
?>
<div class="container my-5 flex-grow-1 d-flex align-items-center justify-content-center">
    <div class="card shadow-sm border-0 rounded-4 overflow-hidden" style="max-width: 480px; width: 100%;">
        <div class="auth-banner p-4 text-center">
            <i class="bi bi-person-plus text-info fs-1"></i>
            <h4 class="fw-bold mt-2 mb-0">Create CloudCart UK Account</h4>
            <p class="small text-light opacity-75 mb-0">Track orders, save wishlists &amp; checkout faster</p>
        </div>
        <div class="p-4 bg-white">
            <?php if ($error): ?><div class="alert alert-danger small"><?= htmlspecialchars($error) ?></div><?php endif; ?>

            <?php if ($qrUrl): ?>
                <div class="alert alert-success small">
                    <strong>Account Created!</strong> Scan this QR code in <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong> before signing in:
                </div>
                <div class="text-center my-3">
                    <img src="<?= htmlspecialchars($qrUrl) ?>" alt="MFA QR Code" class="img-thumbnail p-2">
                    <p class="small text-muted mt-2 mb-0">Manual Setup Key: <code><?= htmlspecialchars($secret) ?></code></p>
                </div>
                <a href="login.php" class="btn btn-dark w-100 fw-semibold py-2 mt-2">Continue to Sign In</a>
            <?php else: ?>
                <form method="POST">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Username</label>
                        <input type="text" name="username" class="form-control" placeholder="e.g. alex_tech" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Full Name</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Email Address</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold small">Password (min 8 chars)</label>
                        <input type="password" name="password" class="form-control" required minlength="8">
                    </div>
                    <button type="submit" class="btn btn-dark w-100 fw-semibold py-2">Create Customer Account</button>
                </form>
                <p class="mt-3 text-center small mb-0">Already have an account? <a href="login.php" class="fw-semibold text-decoration-none">Sign In</a></p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php require_once 'footer.php'; ?>
