<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("403 Forbidden: CLI test suite only.\n");
}

$root = dirname(__DIR__);
$passed = 0;
$failed = 0;

function check(string $label, bool $cond): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "PASS: $label\n";
    } else {
        $failed++;
        fwrite(STDERR, "FAIL: $label\n");
    }
}

// 1. Load helper functions from db.php without connecting to Azure SQL
$dbSrc = (string)file_get_contents("$root/db.php");
$marker = strpos($dbSrc, 'function requireLogin()');
if ($marker === false) {
    fwrite(STDERR, "FAIL: Could not locate requireLogin() in db.php\n");
    exit(1);
}

$tmpHelpers = tempnam(sys_get_temp_dir(), 'cc_helpers_');
register_shutdown_function(static function () use ($tmpHelpers): void {
    if (is_string($tmpHelpers) && is_file($tmpHelpers)) {
        @unlink($tmpHelpers);
    }
});
file_put_contents($tmpHelpers, "<?php\n" . substr($dbSrc, $marker));

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once $tmpHelpers;

// 2. Unit tests: open-redirect protection
check('Blocks external URL redirect', safeRedirectUrl('https://evil.com') === 'index.php');
check('Blocks protocol-relative redirect', safeRedirectUrl('//evil.com/x') === 'index.php');
check('Blocks backslash redirect', safeRedirectUrl('\\\\evil.com') === 'index.php');
check('Blocks CRLF header injection', safeRedirectUrl("cart.php\r\nSet-Cookie: x=1") === 'index.php');
check('Blocks non-allowlisted target', safeRedirectUrl('login.php') === 'index.php');
check('Defaults empty redirect', safeRedirectUrl('') === 'index.php');
check(
    'Allows allowlisted relative URL with query',
    safeRedirectUrl('product.php?id=abc&category=Laptops') === 'product.php?id=abc&category=Laptops'
);

// 3. Unit tests: CSRF helpers
$tok = csrfToken();
check('CSRF token is 64 hex chars', strlen($tok) === 64 && ctype_xdigit($tok));
check('CSRF token persists in session', csrfToken() === $tok);
check('csrfField() renders hidden input with token', str_contains(csrfField(), 'name="csrf_token"') && str_contains(csrfField(), $tok));

// 4. Unit tests: session rate limiting
clearRateLimit('login');
clearRateLimit('mfa');
check('Rate limit allows initially', checkRateLimit('login', 5, 300));
for ($i = 0; $i < 5; $i++) {
    recordFailedAttempt('login', 300);
}
check('Rate limit blocks after 5 failures', !checkRateLimit('login', 5, 300));
check('Rate limit buckets are isolated', checkRateLimit('mfa', 5, 300));
clearRateLimit('login');
check('Rate limit resets on clear', checkRateLimit('login', 5, 300));

// 5. Unit tests: TOTP secret & RFC 6238 verification
$sec = generateTotpSecret(16);
check('TOTP secret is 16-char Base32', (bool)preg_match('/^[A-Z2-7]{16}$/', $sec));
$key = base32Decode($sec);
$time = pack('N*', 0) . pack('N*', (int)floor(time() / 30));
$hmac = hash_hmac('sha1', $time, $key, true);
$offset = ord(substr($hmac, -1)) & 0x0F;
$value = (
    ((ord($hmac[$offset]) & 0x7F) << 24) |
    ((ord($hmac[$offset + 1]) & 0xFF) << 16) |
    ((ord($hmac[$offset + 2]) & 0xFF) << 8) |
    (ord($hmac[$offset + 3]) & 0xFF)
) % 1000000;
$validCode = str_pad((string)$value, 6, '0', STR_PAD_LEFT);
$wrongCode = $validCode === '000000' ? '000001' : '000000';
check('TOTP accepts valid current 6-digit code', verifyTotpCode($sec, $validCode));
check('TOTP rejects wrong 6-digit code', !verifyTotpCode($sec, $wrongCode));
check('TOTP rejects short/non-digit code', !verifyTotpCode($sec, '12ab'));
check('TOTP rejects empty secret', !verifyTotpCode('', $validCode));

// 6. Static security regressions across root PHP files
$phpFiles = glob("$root/*.php") ?: [];
sort($phpFiles);

$missingCsrf = [];
$qrLeaks = [];
foreach ($phpFiles as $file) {
    $name = basename($file);
    $text = (string)file_get_contents($file);

    if (preg_match_all('/<form\b[^>]*method=["\']POST["\'][^>]*>/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
        foreach ($matches[0] as [$match, $pos]) {
            $snippet = substr($text, $pos + strlen($match), 120);
            if (!str_contains($snippet, 'csrfField()')) {
                $missingCsrf[] = $name;
            }
        }
    }
    if (stripos($text, 'api.qrserver.com') !== false) {
        $qrLeaks[] = $name;
    }
}
check('All POST forms include csrfField() (' . implode(', ', $missingCsrf ?: ['none missing']) . ')', empty($missingCsrf));
check('No third-party QR API leaks (' . implode(', ', $qrLeaks ?: ['none']) . ')', empty($qrLeaks));

// 7. IDOR guard order in track.php
$trackSrc = (string)file_get_contents("$root/track.php");
$ownPos = strpos($trackSrc, 'AND user_id = ?');
$fnPos = strpos($trackSrc, 'triggerOrderFulfillment(');
check('track.php checks ownership before calling fulfillment function', $ownPos !== false && $fnPos !== false && $ownPos < $fnPos);

// 8. Required security headers & strict session mode in db.php
foreach ([
    'X-Frame-Options: DENY',
    'X-Content-Type-Options: nosniff',
    'Referrer-Policy:',
    'Permissions-Policy:',
    'Content-Security-Policy:',
    'Strict-Transport-Security:',
    'session.use_strict_mode',
] as $needle) {
    check("db.php configures $needle", str_contains($dbSrc, $needle));
}

// 9. Explicit TLS verification & simulated-checkout wording
foreach (['cosmos.php', 'fulfillment_client.php'] as $client) {
    $clientSrc = (string)file_get_contents("$root/$client");
    check(
        "$client enforces TLS peer & host verification",
        str_contains($clientSrc, 'CURLOPT_SSL_VERIFYPEER => true') &&
        str_contains($clientSrc, 'CURLOPT_SSL_VERIFYHOST => 2')
    );
}
$footerSrc = (string)file_get_contents("$root/footer.php");
check('footer.php does not overclaim PCI-DSS compliance', stripos($footerSrc, 'PCI-DSS Compliant') === false);

echo "\nResults: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
