<?php
require_once 'db.php';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM Users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        // If an older test account lacks a TOTP secret, generate one automatically
        if (empty($user['totp_secret'])) {
            $newSecret = generateTotpSecret();
            $pdo->prepare("UPDATE Users SET totp_secret = ? WHERE user_id = ?")->execute([$newSecret, $user['user_id']]);
            $_SESSION['setup_totp_secret'] = $newSecret;
            $_SESSION['setup_totp_email']  = $user['email'];
        }
        $_SESSION['pending_mfa_user_id'] = $user['user_id'];
        header("Location: verify_mfa.php");
        exit();
    } else {
        $error = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>CloudCart – Sign In</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container mt-5" style="max-width: 450px;">
    <div class="card shadow-sm p-4">
        <h3 class="mb-3 text-primary">Sign In to CloudCart</h3>
        <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <form method="POST">
            <div class="mb-3">
                <label class="form-label">Email Address</label>
                <input type="email" name="email" class="form-control" required>
            </div>
            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">Continue to 2FA</button>
        </form>
        <p class="mt-3 text-center mb-0">New to CloudCart? <a href="register.php">Create an Account</a></p>
    </div>
</div>
</body>
</html>
