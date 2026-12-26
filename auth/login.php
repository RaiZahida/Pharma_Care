<?php
// Sign in.
require __DIR__ . '/../config.php';
if (!empty($_SESSION['user_id'])) redirect('index.php');

// Checked when the username does not exist, so the reply takes just as long and gives nothing away.
const UNKNOWN_USER_HASH = '$2y$12$X.5qDFrSyDEePZVWyy5.UuL1j.sGgcC7FgQIPVWAfB0r29H47OxDC';

$error = '';
$notice = flash();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pdo = db();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch() ?: null;
    $keys = login_keys($user, $username);
    try {
        $allowed = login_allowed($pdo, $keys);
    } catch (PDOException $ex) {
        stop_if_not_upgraded($ex);
    }
    if (!$allowed) {
        $error = 'Too many wrong passwords. Wait ' . LOGIN_WINDOW_MINUTES . ' minutes, then try again.';
    } elseif (!password_verify($password, $user['password_hash'] ?? UNKNOWN_USER_HASH) || !$user) {
        $error = 'Invalid username or password.';
    } else {
        login_succeeded($pdo, $keys);
        if ($user['status'] === 'active') {
            sign_in($user);
            if (in_array($password, ['admin123', 'cashier123'], true)) flash('You are using the demo password. Change it in My account.', 'warning');
            redirect('index.php');
        }
        $error = $user['status'] === 'pending' ? 'Your account is waiting for an administrator to approve it.' : 'This account is turned off. Ask an administrator for help.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Login - <?= e(SITE_NAME) ?></title><link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=7"></head>
<body class="login-page">
<form method="post" class="login-box">
    <h1>&#10010; PharmaCare</h1>
    <p class="muted"><?= e(SITE_NAME) ?></p>
    <?php if ($notice): ?><div class="alert <?= e($notice['type'] ?? 'success') ?>"><?= e($notice['msg']) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <label>Username <input type="text" name="username" value="<?= e($_POST['username'] ?? '') ?>" required autofocus autocomplete="username"></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn primary full">Sign in</button>
    <p class="small"><a href="<?= url('auth/forgot_password.php') ?>">Forgot your password?</a></p>
    <p class="small"><a href="<?= url('auth/signup.php') ?>">New member? Create an account</a></p>
</form>
<script src="<?= url('assets/app.js') ?>?v=7"></script>
</body>
</html>
