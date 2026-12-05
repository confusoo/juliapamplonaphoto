<?php
// Accounts, invites, sessions, remember-me, rate limiting and CSRF for the Painel.
// Only hashes are stored (in the data folder, outside the repo and the web root).
require_once __DIR__ . '/store.php';

const AUTH_USERS = ['gustavo' => 'Gustavo', 'julia' => 'Júlia'];
const AUTH_MIN_PASSWORD = 10;
const AUTH_INVITE_TTL = 72 * 3600;
const AUTH_REMEMBER_TTL = 30 * 86400;
const AUTH_MAX_FAILURES = 5;
const AUTH_LOCK_SECONDS = 15 * 60;
const AUTH_REMEMBER_COOKIE = 'painel_lembrar';

function auth_hash(string $token): string { return hash('sha256', $token); }
function auth_token(): string { return bin2hex(random_bytes(24)); }
function auth_norm_user($user): string { return strtolower(trim((string)$user)); }

function auth_db(): array {
    $path = store_dir() . '/users.json';
    $db = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    if (!is_array($db)) $db = [];
    $db += ['users' => [], 'invites' => []];
    $db['invites'] = array_values(array_filter($db['invites'], fn($i) => ($i['exp'] ?? 0) > time()));
    return $db;
}
function auth_db_save(array $db): void {
    store_write_json(store_dir() . '/users.json', $db);
    @chmod(store_dir() . '/users.json', 0600);
}

/** Runs $fn with the users file locked; $fn receives &$db and returns a value. */
function auth_locked(callable $fn) {
    $lock = fopen(store_dir() . '/.auth-lock', 'c');
    flock($lock, LOCK_EX);
    try {
        $db = auth_db();
        $result = $fn($db);
        auth_db_save($db);
        return $result;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** One-time invite link token for a known user. Replaces any older invite for that user. */
function auth_create_invite(string $user): string {
    $user = auth_norm_user($user);
    if (!isset(AUTH_USERS[$user])) throw new InvalidArgumentException('unknown user');
    $token = auth_token();
    auth_locked(function (&$db) use ($user, $token) {
        $db['invites'] = array_values(array_filter($db['invites'], fn($i) => $i['user'] !== $user));
        $db['invites'][] = ['user' => $user, 'h' => auth_hash($token), 'exp' => time() + AUTH_INVITE_TTL];
    });
    return $token;
}

/** Imports invites uploaded by the deploy step ([{user,h,exp}]), then deletes the file. */
function auth_import_invites(string $file): void {
    if (!is_file($file)) return;
    $raw = (string)file_get_contents($file);
    @unlink($file);
    $list = json_decode($raw, true);
    if (!is_array($list)) return;
    $fingerprint = auth_hash($raw);
    auth_locked(function (&$db) use ($list, $fingerprint) {
        // A deploy can bring the same file back: never apply it twice.
        $db['imported'] = $db['imported'] ?? [];
        if (in_array($fingerprint, $db['imported'], true)) return;
        $db['imported'][] = $fingerprint;
        foreach ($list as $inv) {
            $user = auth_norm_user($inv['user'] ?? '');
            if (!isset(AUTH_USERS[$user]) || !preg_match('/^[a-f0-9]{64}$/', $inv['h'] ?? '')) continue;
            $db['invites'] = array_values(array_filter($db['invites'], fn($i) => $i['user'] !== $user));
            $db['invites'][] = ['user' => $user, 'h' => $inv['h'], 'exp' => min((int)($inv['exp'] ?? 0), time() + AUTH_INVITE_TTL)];
        }
    });
}

/** Sets the password for the invite's user. Returns the user, or null if invalid/expired/weak. */
function auth_accept_invite(string $token, string $password): ?string {
    if (mb_strlen($password) < AUTH_MIN_PASSWORD) return null;
    return auth_locked(function (&$db) use ($token, $password) {
        foreach ($db['invites'] as $k => $inv) {
            if (hash_equals($inv['h'], auth_hash($token))) {
                $user = $inv['user'];
                unset($db['invites'][$k]);
                $db['invites'] = array_values($db['invites']);
                $db['users'][$user] = ['hash' => password_hash($password, PASSWORD_DEFAULT), 'remember' => []];
                return $user;
            }
        }
        return null;
    });
}

function auth_invite_user(string $token): ?string {
    foreach (auth_db()['invites'] as $inv) if (hash_equals($inv['h'], auth_hash($token))) return $inv['user'];
    return null;
}

function auth_attempts(): array {
    $path = store_dir() . '/login-attempts.json';
    $a = is_file($path) ? json_decode((string)file_get_contents($path), true) : [];
    return is_array($a) ? $a : [];
}
function auth_attempts_save(array $a): void {
    $a = array_filter($a, fn($x) => ($x['until'] ?? 0) > time() || ($x['last'] ?? 0) > time() - AUTH_LOCK_SECONDS);
    store_write_json(store_dir() . '/login-attempts.json', $a);
}

/** ['ok'=>true,'user'=>..] or ['ok'=>false,'retryAfter'=>seconds?]. */
function auth_login(string $user, string $password, string $ip): array {
    $user = auth_norm_user($user);
    $key = auth_hash($user . '|' . $ip);
    $attempts = auth_attempts();
    $entry = $attempts[$key] ?? ['n' => 0, 'until' => 0, 'last' => 0];
    if ($entry['until'] > time()) return ['ok' => false, 'retryAfter' => $entry['until'] - time()];
    if ($entry['until'] && $entry['until'] <= time()) $entry = ['n' => 0, 'until' => 0, 'last' => 0];

    $hash = auth_db()['users'][$user]['hash'] ?? null;
    // Verify against a dummy hash when the user is unknown, so timing doesn't reveal names.
    $valid = password_verify($password, $hash ?? '$2y$10$abcdefghijklmnopqrstuuJ6pYVn3qkQGd8uJxwGkC2u3ZbqoLRe');
    if ($hash && $valid) {
        unset($attempts[$key]);
        auth_attempts_save($attempts);
        return ['ok' => true, 'user' => $user];
    }
    $entry['n']++;
    $entry['last'] = time();
    if ($entry['n'] >= AUTH_MAX_FAILURES) $entry['until'] = time() + AUTH_LOCK_SECONDS;
    $attempts[$key] = $entry;
    auth_attempts_save($attempts);
    return $entry['until'] ? ['ok' => false, 'retryAfter' => AUTH_LOCK_SECONDS] : ['ok' => false];
}

function auth_change_password(string $user, string $old, string $new): bool {
    if (mb_strlen($new) < AUTH_MIN_PASSWORD) return false;
    return auth_locked(function (&$db) use ($user, $old, $new) {
        $hash = $db['users'][$user]['hash'] ?? null;
        if (!$hash || !password_verify($old, $hash)) return false;
        $db['users'][$user]['hash'] = password_hash($new, PASSWORD_DEFAULT);
        return true;
    });
}

function auth_issue_remember(string $user): string {
    $token = auth_token();
    auth_locked(function (&$db) use ($user, $token) {
        $list = array_filter($db['users'][$user]['remember'] ?? [], fn($r) => $r['exp'] > time());
        $list[] = ['h' => auth_hash($token), 'exp' => time() + AUTH_REMEMBER_TTL];
        $db['users'][$user]['remember'] = array_values(array_slice($list, -10)); // max 10 devices
    });
    return $token;
}

/** ['user'=>..,'newToken'=>..] with the old token consumed, or null. */
function auth_check_remember(string $token): ?array {
    $new = auth_token();
    $user = auth_locked(function (&$db) use ($token, $new) {
        foreach ($db['users'] as $user => &$u) {
            foreach ($u['remember'] ?? [] as $k => $r) {
                if ($r['exp'] > time() && hash_equals($r['h'], auth_hash($token))) {
                    $u['remember'][$k] = ['h' => auth_hash($new), 'exp' => time() + AUTH_REMEMBER_TTL];
                    return $user;
                }
            }
        }
        return null;
    });
    return $user ? ['user' => $user, 'newToken' => $new] : null;
}

function auth_revoke_remember(string $token): void {
    auth_locked(function (&$db) use ($token) {
        foreach ($db['users'] as &$u) {
            $u['remember'] = array_values(array_filter($u['remember'] ?? [], fn($r) => !hash_equals($r['h'], auth_hash($token))));
        }
    });
}

// ---- HTTP session layer (exercised by tests/http_smoke.sh) ----

function auth_cookie_secure(): bool {
    return !empty($_SERVER['HTTPS']) || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function auth_boot_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name('painel');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => auth_cookie_secure(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function auth_set_remember_cookie(string $token, int $exp): void {
    setcookie(AUTH_REMEMBER_COOKIE, $token, ['expires' => $exp, 'path' => '/', 'secure' => auth_cookie_secure(), 'httponly' => true, 'samesite' => 'Lax']);
}

function auth_start_session(string $user, bool $remember): void {
    auth_boot_session();
    session_regenerate_id(true);
    $_SESSION['user'] = $user;
    $_SESSION['csrf'] = auth_token();
    if ($remember) auth_set_remember_cookie(auth_issue_remember($user), time() + AUTH_REMEMBER_TTL);
}

function auth_current_user(): ?string {
    auth_boot_session();
    auth_import_invites(dirname(__DIR__) . '/.invites-import.json');
    if (!empty($_SESSION['user']) && isset(AUTH_USERS[$_SESSION['user']])) return $_SESSION['user'];
    $cookie = $_COOKIE[AUTH_REMEMBER_COOKIE] ?? '';
    if ($cookie !== '' && ($r = auth_check_remember($cookie))) {
        session_regenerate_id(true);
        $_SESSION['user'] = $r['user'];
        $_SESSION['csrf'] = auth_token();
        auth_set_remember_cookie($r['newToken'], time() + AUTH_REMEMBER_TTL);
        return $r['user'];
    }
    return null;
}

/**
 * The signed-in Painel user, read without keeping the session open (no lock), for pages that
 * only need to know whether Júlia or Gustavo is looking: proposal previews, gallery photos.
 */
function auth_peek_user(): ?string {
    if (session_status() === PHP_SESSION_ACTIVE) return isset(AUTH_USERS[$_SESSION['user'] ?? '']) ? $_SESSION['user'] : null;
    if (!preg_match('/^[a-zA-Z0-9,-]{22,256}$/', (string)($_COOKIE['painel'] ?? ''))) return null;
    session_name('painel');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => auth_cookie_secure(), 'httponly' => true, 'samesite' => 'Lax']);
    if (!@session_start(['read_and_close' => true])) return null;
    $user = $_SESSION['user'] ?? null;
    $_SESSION = [];
    return is_string($user) && isset(AUTH_USERS[$user]) ? $user : null;
}

function auth_csrf_token(): string {
    auth_boot_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = auth_token();
    return $_SESSION['csrf'];
}

function auth_csrf_valid(?string $t): bool {
    return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t);
}

function auth_logout(): void {
    auth_boot_session();
    $cookie = $_COOKIE[AUTH_REMEMBER_COOKIE] ?? '';
    if ($cookie !== '') auth_revoke_remember($cookie);
    auth_set_remember_cookie('', time() - 3600);
    $_SESSION = [];
    session_destroy();
}
