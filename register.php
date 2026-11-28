<?php
require_once 'db.php';
$error = '';
$qrUrl = '';
$secret = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email     = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password  = $_POST['password'] ?? '';

    if (!$full_name || !$email || strlen($password) < 8) {
        $error = "Please provide a valid name, email, and a password of at least 8 characters.";
    } else {
        $stmt = $pdo->prepare("SELECT user_id FROM Users WHERE email = ?");
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $error = "An account with this email already exists.";
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT);
            $secret = generateTotpSecret();
            // Principle of Least Privilege: all public registrations default to 'customer'
            $insert = $pdo->prepare("INSERT INTO Users (full_name, email, password_hash, role, mfa_enabled, totp_secret) VALUES (?, ?, ?, 'customer', 1, ?)");
            $insert->execute([$full_name, $email, $hash, $secret]);

            $otpauth = "otpauth://totp/" . rawurlencode("CloudCart:" . $email) . "?secret=" . $secret . "&issuer=" . rawurlencode("CloudCart");
            $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=" . urlencode($otpauth);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – Register</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5" style="max-width: 480px;">
    <div class="card shadow-sm p-4">
        <h3 class="mb-3 text-primary">Create CloudCart Account</h3>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>

        <?php if ($qrUrl): ?>
            <div class="alert alert-success">
                <strong>Account Created!</strong> Scan this QR code in <strong>Google Authenticator</strong> or <strong>Microsoft Authenticator</strong> before logging in:
            </div>
            <div class="text-center my-3">
                <img src="<?= htmlspecialchars($qrUrl) ?>" alt="MFA QR Code" class="img-thumbnail p-2">
                <p class="small text-muted mt-2 mb-0">Manual Setup Key: <code><?= htmlspecialchars($secret) ?></code></p>
            </div>
            <a href="login.php" class="btn btn-primary w-100 mt-2">Continue to Sign In</a>
        <?php else: ?>
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label">Full Name</label>
                    <input type="text" name="full_name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password (min 8 chars)</label>
                    <input type="password" name="password" class="form-control" required minlength="8">
                </div>
                <button type="submit" class="btn btn-primary w-100">Create Customer Account</button>
            </form>
            <p class="mt-3 text-center mb-0">Already have an account? <a href="login.php">Sign In</a></p>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
