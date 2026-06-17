<?php
// config/auth.php — Self-contained auth with bcrypt hashing
// No database required: credentials stored as hashed constants.

// ──────────────────────────────────────────────
// DEFAULT CREDENTIALS (change the hash to update the password)
// To regenerate: php -r "echo password_hash('yourpassword', PASSWORD_BCRYPT);"
// ──────────────────────────────────────────────
define('AUTH_USERNAME', 'admin');
// Default password: "password"
define('AUTH_PASSWORD_HASH', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

define('SESSION_NAME',    'INV_SESSION');
define('REMEMBER_ME_DAYS', 30);
define('REMEMBER_ME_COOKIE', 'inv_remember');

// ──────────────────────────────────────────────
// Boot session (call once at page top)
// ──────────────────────────────────────────────
function auth_start(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_NAME);
        session_start();
    }
    // Honour remember-me cookie if not already logged in
    if (!isset($_SESSION['logged_in']) && isset($_COOKIE[REMEMBER_ME_COOKIE])) {
        $token = $_COOKIE[REMEMBER_ME_COOKIE];
        if (hash_equals($_SESSION['remember_token'] ?? '', $token) ||
            validate_remember_token($token)) {
            $_SESSION['logged_in']  = true;
            $_SESSION['username']   = AUTH_USERNAME;
        }
    }
}

// ──────────────────────────────────────────────
// Check whether the current visitor is authenticated
// ──────────────────────────────────────────────
function is_logged_in(): bool {
    return !empty($_SESSION['logged_in']);
}

// ──────────────────────────────────────────────
// Redirect to login if not authenticated (call at top of protected pages)
// ──────────────────────────────────────────────
function require_login(): void {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

// ──────────────────────────────────────────────
// Attempt login; returns true on success
// ──────────────────────────────────────────────
function attempt_login(string $username, string $password, bool $remember = false): bool {
    if ($username !== AUTH_USERNAME) return false;
    if (!password_verify($password, AUTH_PASSWORD_HASH)) return false;

    // Regenerate session ID to prevent fixation
    session_regenerate_id(true);
    $_SESSION['logged_in'] = true;
    $_SESSION['username']  = $username;

    if ($remember) {
        $token = bin2hex(random_bytes(32));
        $_SESSION['remember_token'] = $token;
        store_remember_token($token);
        setcookie(
            REMEMBER_ME_COOKIE, $token,
            time() + REMEMBER_ME_DAYS * 86400,
            '/', '', false, true   // HttpOnly
        );
    }
    return true;
}

// ──────────────────────────────────────────────
// Destroy session and clear remember-me
// ──────────────────────────────────────────────
function logout(): void {
    // Invalidate remember-me cookie
    if (isset($_COOKIE[REMEMBER_ME_COOKIE])) {
        setcookie(REMEMBER_ME_COOKIE, '', time() - 3600, '/', '', false, true);
        delete_remember_token($_COOKIE[REMEMBER_ME_COOKIE]);
    }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ──────────────────────────────────────────────
// Lightweight file-based token store
// (Swap out for DB if you add a users table later)
// ──────────────────────────────────────────────
function token_file(): string {
    return __DIR__ . '/.remember_tokens';
}
function store_remember_token(string $token): void {
    $hash  = hash('sha256', $token);
    $entry = $hash . '|' . (time() + REMEMBER_ME_DAYS * 86400) . PHP_EOL;
    file_put_contents(token_file(), $entry, FILE_APPEND | LOCK_EX);
}
function validate_remember_token(string $token): bool {
    $file = token_file();
    if (!file_exists($file)) return false;
    $hash = hash('sha256', $token);
    $now  = time();
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$h, $exp] = explode('|', $line . '|0');
        if (hash_equals($h, $hash) && (int)$exp > $now) return true;
    }
    return false;
}
function delete_remember_token(string $token): void {
    $file = token_file();
    if (!file_exists($file)) return;
    $hash  = hash('sha256', $token);
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $kept  = array_filter($lines, fn($l) => !str_starts_with($l, $hash));
    file_put_contents($file, implode(PHP_EOL, $kept) . PHP_EOL, LOCK_EX);
}
