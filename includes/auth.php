<?php
/**
 * Session, form tokens (CSRF) and access checks.
 */

if (PHP_SAPI !== 'cli') {
    // On an https address, the browser must never send the cookie over plain http.
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => str_starts_with(APP_BASE_URL, 'https://')]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

/** Call this first in every POST handler. */
function verify_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token. Please go back and try again.');
    }
}

/**
 * Open the page only for a signed-in, active user. The account is checked on every page, so turning
 * an account off or changing its password signs that person out everywhere straight away.
 */
function require_login(): void
{
    if (empty($_SESSION['user_id'])) {
        redirect('auth/login.php');
    }
    try {
        $s = db()->prepare('SELECT full_name, role, status, password_hash FROM users WHERE id = ?');
        $s->execute([$_SESSION['user_id']]);
        $user = $s->fetch();
    } catch (PDOException $ex) {
        stop_if_not_upgraded($ex);
    }
    if (!$user || $user['status'] !== 'active' || !hash_equals(password_mark($user['password_hash']), $_SESSION['password_mark'] ?? '')) {
        $_SESSION = [];
        flash('Please sign in again.', 'warning');
        redirect('auth/login.php');
    }
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $user['role'];
}

/** Start a signed-in session. $user is a row from the users table. */
function sign_in(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['password_mark'] = password_mark($user['password_hash']);
}

/** Changes whenever the password changes, without keeping the password hash itself in the session. */
function password_mark(string $passwordHash): string
{
    return hash('sha256', $passwordHash);
}

/** Explain a missing table or column instead of showing a blank error page. Other errors carry on. */
function stop_if_not_upgraded(PDOException $ex): never
{
    if (!in_array($ex->getCode(), ['42S02', '42S22'], true)) throw $ex;
    http_response_code(503);
    exit('The database needs an update. Run database/upgrade_security.sql, then reload this page.');
}

/* ---------------- Limit on wrong passwords ---------------- */

const LOGIN_WINDOW_MINUTES = 15;
const LOGIN_MAX_HERE = 5;         // wrong passwords for one account from one address
const LOGIN_MAX_ACCOUNT = 20;     // for one account from anywhere
const LOGIN_MAX_ADDRESS = 50;     // for all accounts from one address

/** Keys for the attempts table. Hashed, so typed usernames and IP addresses are not stored. */
function login_keys(?array $user, string $username): array
{
    // The database treats "Admin" and "admin" as the same user, so count by account id when there is one.
    $who = $user ? 'id:' . $user['id'] : 'name:' . mb_strtolower($username);
    return [
        hash_hmac('sha256', $who, APP_SECURITY_KEY),
        hash_hmac('sha256', $_SERVER['REMOTE_ADDR'] ?? '', APP_SECURITY_KEY),
    ];
}

/** Count this sign-in attempt. Returns false when there have been too many wrong passwords. */
function login_allowed(PDO $pdo, array $keys): bool
{
    $window = 'attempted_at >= NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE';
    $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY');
    // Saved before the password is checked, so many tries at the same moment are all counted.
    $pdo->prepare('INSERT INTO login_attempts (account_hash, address_hash) VALUES (?, ?)')->execute($keys);
    $attempt = (int) $pdo->lastInsertId();
    $s = $pdo->prepare("SELECT COALESCE(SUM(account_hash = ? AND address_hash = ?), 0) AS here,
            COALESCE(SUM(account_hash = ?), 0) AS account, COALESCE(SUM(address_hash = ?), 0) AS address
        FROM login_attempts WHERE (account_hash = ? OR address_hash = ?) AND $window");
    $s->execute([$keys[0], $keys[1], $keys[0], $keys[1], $keys[0], $keys[1]]);
    $n = $s->fetch();
    if ($n['here'] <= LOGIN_MAX_HERE && $n['account'] <= LOGIN_MAX_ACCOUNT && $n['address'] <= LOGIN_MAX_ADDRESS) return true;
    // A refused try does not make the wait longer.
    $pdo->prepare('DELETE FROM login_attempts WHERE id = ?')->execute([$attempt]);
    return false;
}

/** Forget this person's attempts after the right password. */
function login_succeeded(PDO $pdo, array $keys): void
{
    $pdo->prepare('DELETE FROM login_attempts WHERE account_hash = ? AND address_hash = ?')->execute($keys);
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        http_response_code(403);
        exit('Only the administrator can open this page.');
    }
}
