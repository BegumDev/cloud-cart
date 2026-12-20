<?php
require_once 'db.php';

if (isset($_SESSION['user_id'])) {
    header(($_SESSION['role'] ?? '') === 'admin' ? "Location: admin.php" : "Location: index.php");
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    if (!checkRateLimit('login', 5, 300)) {
        $error = "Too many failed sign-in attempts. Please wait 5 minutes and try again.";
    } else {
        $loginInput = trim($_POST['login_id'] ?? '');
        $password   = $_POST['password'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM Users WHERE username = ? OR email = ?");
        $stmt->execute([$loginInput, $loginInput]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            clearRateLimit('login');
            if (empty($user['totp_secret'])) {
                $newSecret = generateTotpSecret();
                $pdo->prepare("UPDATE Users SET totp_secret = ? WHERE user_id = ?")->execute([$newSecret, $user['user_id']]);
                $_SESSION['setup_totp_secret'] = $newSecret;
                $_SESSION['setup_totp_email']  = $user['username'];
            }
            $_SESSION['pending_mfa_user_id'] = $user['user_id'];
            session_write_close();
            header("Location: verify_mfa.php");
            exit();
        } else {
            recordFailedAttempt('login', 300);
            $error = "Invalid username/email or password.";
        }
    }
}

$pageTitle = 'CloudCart UK – Sign In';
require_once 'header.php';
?>
<div class="container my-5 flex-grow-1 d-flex align-items-center justify-content-center">
    <div class="card shadow-sm border-0 rounded-4 overflow-hidden" style="max-width: 440px; width: 100%;">
        <div class="auth-banner p-4 text-center">
            <i class="bi bi-shield-lock text-info fs-1"></i>
            <h4 class="fw-bold mt-2 mb-0">Sign In to CloudCart UK</h4>
            <p class="small text-light opacity-75 mb-0">Protected by Two-Factor Authentication</p>
        </div>
        <div class="p-4 bg-white">
            <?php if ($error): ?><div class="alert alert-danger small"><?= htmlspecialchars($error) ?></div><?php endif; ?>
            <form method="POST">
                <?= csrfField() ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold small">Username or Email</label>
                    <input type="text" name="login_id" class="form-control" placeholder="Enter username or email" required autofocus>
                </div>
                <div class="mb-4">
                    <label class="form-label fw-semibold small">Password</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                <button type="submit" class="btn btn-dark w-100 fw-semibold py-2">Continue to 2FA <i class="bi bi-arrow-right ms-1"></i></button>
            </form>
            <p class="mt-3 text-center small mb-0">New to CloudCart UK? <a href="register.php" class="fw-semibold text-decoration-none">Create an Account</a></p>
        </div>
    </div>
</div>
<?php require_once 'footer.php'; ?>
