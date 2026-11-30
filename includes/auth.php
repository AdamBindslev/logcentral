<?php
/**
 * Autentificering, PIN-kode, Rate Limiting, Lockdown Mode og CSRF-beskyttelse
 * Samme defense-in-depth arkitektur som Fotologbog.
 */

const AUTH_COOKIE_NAME = 'logcentral_auth';
const CSRF_COOKIE_NAME = 'logcentral_csrf';
const AUTH_COOKIE_TTL = 60 * 60 * 24 * 60; // 60 dage
const MAX_LOGIN_ATTEMPTS = 5;
const LOCKOUT_SECONDS = 900; // 15 minutter

function get_auth_secret(): string {
    $secret = get_setting('auth_secret', '');
    return $secret !== '' ? $secret : AUTH_SECRET;
}

function is_valid_csrf_value(string $value): bool {
    $parts = explode('.', $value, 2);
    if (count($parts) !== 2 || strlen($parts[0]) < 32) {
        return false;
    }
    $expected = hash_hmac('sha256', $parts[0], get_auth_secret());
    return hash_equals($expected, $parts[1]);
}

function start_admin_session(): void {
    // Initialiserer HMAC-signeret CSRF-cookie uden PHP session_set_cookie_params()
    // (undgår fejl på webhoteller med session.upload_progress.enabled = On).
    get_csrf_token();
}

function get_csrf_token(): string {
    $existing = (string)($_COOKIE[CSRF_COOKIE_NAME] ?? '');
    if ($existing !== '' && is_valid_csrf_value($existing)) {
        return $existing;
    }

    $nonce = bin2hex(random_bytes(24));
    $sig = hash_hmac('sha256', $nonce, get_auth_secret());
    $value = $nonce . '.' . $sig;

    if (!headers_sent()) {
        $isHttps = str_starts_with(BASE_URL, 'https://');
        setcookie(CSRF_COOKIE_NAME, $value, [
            'expires' => 0,
            'path' => BASE_PATH . '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE[CSRF_COOKIE_NAME] = $value;
    return $value;
}

function verify_csrf_token(?string $token): bool {
    $cookieVal = (string)($_COOKIE[CSRF_COOKIE_NAME] ?? '');
    if (empty($token) || $cookieVal === '') {
        return false;
    }
    return is_valid_csrf_value($cookieVal) && hash_equals($cookieVal, $token);
}

function make_auth_cookie_value(int $expiresAt): string {
    $pinHash = get_setting('pin_hash', '');
    $payload = $expiresAt . '|' . substr(hash('sha256', $pinHash), 0, 16);
    $sig = hash_hmac('sha256', $payload, get_auth_secret());
    return base64_encode($payload . '|' . $sig);
}

function set_auth_cookie(): void {
    $expiresAt = time() + AUTH_COOKIE_TTL;
    $value = make_auth_cookie_value($expiresAt);
    $isHttps = str_starts_with(BASE_URL, 'https://');
    setcookie(AUTH_COOKIE_NAME, $value, [
        'expires' => $expiresAt,
        'path' => BASE_PATH . '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[AUTH_COOKIE_NAME] = $value;
}

function clear_auth_cookie(): void {
    $isHttps = str_starts_with(BASE_URL, 'https://');
    setcookie(AUTH_COOKIE_NAME, '', [
        'expires' => time() - 3600,
        'path' => BASE_PATH . '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[AUTH_COOKIE_NAME]);
}

function is_admin_logged_in(): bool {
    if (empty($_COOKIE[AUTH_COOKIE_NAME])) {
        return false;
    }
    $raw = base64_decode((string)$_COOKIE[AUTH_COOKIE_NAME], true);
    if ($raw === false) {
        return false;
    }
    $parts = explode('|', $raw);
    if (count($parts) !== 3) {
        return false;
    }
    [$expiresStr, $pinFragment, $sig] = $parts;
    $expiresAt = (int)$expiresStr;
    if ($expiresAt < time()) {
        return false;
    }

    $currentPinHash = get_setting('pin_hash', '');
    $expectedFragment = substr(hash('sha256', $currentPinHash), 0, 16);
    if (!hash_equals($expectedFragment, $pinFragment)) {
        return false;
    }

    $payload = $expiresStr . '|' . $pinFragment;
    $expectedSig = hash_hmac('sha256', $payload, get_auth_secret());
    return hash_equals($expectedSig, $sig);
}

function check_rate_limit(): ?int {
    $pdo = get_db();
    $ipHash = get_client_ip_hash();
    $stmt = $pdo->prepare('SELECT attempts, locked_until FROM login_attempts WHERE ip_hash = :ip');
    $stmt->execute([':ip' => $ipHash]);
    $row = $stmt->fetch();
    if ($row && (int)$row['locked_until'] > time()) {
        return (int)$row['locked_until'] - time();
    }
    return null;
}

function record_failed_login(): void {
    $pdo = get_db();
    $ipHash = get_client_ip_hash();
    $now = time();
    $stmt = $pdo->prepare('SELECT attempts, locked_until FROM login_attempts WHERE ip_hash = :ip');
    $stmt->execute([':ip' => $ipHash]);
    $row = $stmt->fetch();

    $attempts = ($row ? (int)$row['attempts'] : 0) + 1;
    $lockedUntil = $attempts >= MAX_LOGIN_ATTEMPTS ? ($now + LOCKOUT_SECONDS) : 0;

    $stmt = $pdo->prepare('
        INSERT INTO login_attempts (ip_hash, attempts, locked_until, updated_at)
        VALUES (:ip, :att, :lock, :now)
        ON CONFLICT(ip_hash) DO UPDATE SET
            attempts = excluded.attempts,
            locked_until = excluded.locked_until,
            updated_at = excluded.updated_at
    ');
    $stmt->execute([
        ':ip' => $ipHash,
        ':att' => $attempts,
        ':lock' => $lockedUntil,
        ':now' => $now,
    ]);
}

function clear_login_attempts(): void {
    $pdo = get_db();
    $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE ip_hash = :ip');
    $stmt->execute([':ip' => get_client_ip_hash()]);
}

function attempt_pin_login(string $pin): array {
    if (get_setting('lockdown_mode', '0') === '1') {
        return ['ok' => false, 'error' => 'Nye logins er låst (Lockdown Mode er aktiv).'];
    }

    $waitSeconds = check_rate_limit();
    if ($waitSeconds !== null) {
        $mins = (int)ceil($waitSeconds / 60);
        return ['ok' => false, 'error' => "For mange forkerte forsøg. Prøv igen om ca. {$mins} min."];
    }

    $pinHash = get_setting('pin_hash', '');
    if ($pin !== '' && password_verify($pin, $pinHash)) {
        clear_login_attempts();
        set_auth_cookie();
        return ['ok' => true];
    }

    record_failed_login();
    return ['ok' => false, 'error' => 'Forkert PIN-kode.'];
}
