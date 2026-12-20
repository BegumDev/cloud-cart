<?php
$isHttps = (
    (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
    (strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0])) === 'https') ||
    ((string)($_SERVER['SERVER_PORT'] ?? '') === '443')
);

if (!headers_sent()) {
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    header(
        "Content-Security-Policy: " .
        "default-src 'self'; " .
        "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; " .
        "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; " .
        "img-src 'self' data: https:; " .
        "font-src 'self' data: https://cdn.jsdelivr.net; " .
        "frame-ancestors 'none'; base-uri 'self'; form-action 'self'"
    );
    if ($isHttps) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$server   = getenv('DB_SERVER');
$database = getenv('DB_NAME');
$username = getenv('DB_USER');
$password = getenv('DB_PASS');

try {
    $dsn = "sqlsrv:server=$server;Database=$database;Encrypt=true;TrustServerCertificate=false";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    error_log("Azure SQL Connection Error: " . $e->getMessage());
    http_response_code(500);
    die("Database connection failed. Please verify Azure SQL firewall and App Settings.");
}

function requireLogin(): void {
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
}

function requireAdmin(): void {
    requireLogin();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        http_response_code(403);
        die("403 Forbidden: Administrator privileges required.");
    }
}

function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string {
    return '<input type="hidden" name="csrf_token" value="'
        . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function verifyCsrf(): void {
    $sent     = (string)($_POST['csrf_token'] ?? '');
    $expected = (string)($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || !hash_equals($expected, $sent)) {
        http_response_code(403);
        die("403 Forbidden: Invalid or expired security token. Please refresh and try again.");
    }
}

function safeRedirectUrl(string $target, string $default = 'index.php'): string {
    $target = trim($target);
    if ($target === '' || preg_match('/[\r\n\\\\]/', $target)) {
        return $default;
    }
    $parts = parse_url($target);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return $default;
    }
    $allowed = ['index.php', 'cart.php', 'wishlist.php', 'product.php', 'orders.php', 'track.php', 'admin.php'];
    $path = $parts['path'] ?? '';
    if (!in_array($path, $allowed, true)) {
        return $default;
    }
    return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
}

function checkRateLimit(string $bucket, int $maxAttempts = 5, int $windowSeconds = 300): bool {
    $now = time();
    $attempts = array_filter(
        $_SESSION['rate_limit'][$bucket] ?? [],
        fn($ts) => ($now - $ts) < $windowSeconds
    );
    $_SESSION['rate_limit'][$bucket] = array_values($attempts);
    return count($attempts) < $maxAttempts;
}

function recordFailedAttempt(string $bucket, int $windowSeconds = 300): void {
    $now = time();
    $attempts = array_filter(
        $_SESSION['rate_limit'][$bucket] ?? [],
        fn($ts) => ($now - $ts) < $windowSeconds
    );
    $attempts[] = $now;
    $_SESSION['rate_limit'][$bucket] = array_values($attempts);
}

function clearRateLimit(string $bucket): void {
    unset($_SESSION['rate_limit'][$bucket]);
}

function generateTotpSecret(int $length = 16): string {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = '';
    for ($i = 0; $i < $length; $i++) {
        $secret .= $chars[random_int(0, 31)];
    }
    return $secret;
}

function base32Decode(string $secret): string {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $binary = '';
    foreach (str_split(strtoupper($secret)) as $char) {
        $pos = strpos($chars, $char);
        if ($pos !== false) {
            $binary .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
    }
    $bytes = '';
    foreach (str_split($binary, 8) as $byte) {
        if (strlen($byte) === 8) {
            $bytes .= chr(bindec($byte));
        }
    }
    return $bytes;
}

function verifyTotpCode(string $secret, string $code, int $window = 1): bool {
    if ($secret === '' || !preg_match('/^\d{6}$/', $code)) return false;
    $key = base32Decode($secret);
    $timeSlice = floor(time() / 30);

    for ($i = -$window; $i <= $window; $i++) {
        $time = pack('N*', 0) . pack('N*', $timeSlice + $i);
        $hash = hash_hmac('sha1', $time, $key, true);
        $offset = ord(substr($hash, -1)) & 0x0F;
        $value = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        ) % 1000000;
        if (hash_equals(str_pad((string)$value, 6, '0', STR_PAD_LEFT), $code)) {
            return true;
        }
    }
    return false;
}
