<?php
// Ask for a cashier account. It works only after an administrator approves it in Users.
require __DIR__ . '/../config.php';
if (!empty($_SESSION['user_id'])) redirect('index.php');

$error = '';
$fullName = '';
$username = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if ($fullName === '' || mb_strlen($fullName) > 100) {
        $error = 'Enter your full name (maximum 100 characters).';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username)) {
        $error = 'Username must be 3-50 characters and may contain letters, numbers, dots, underscores or hyphens.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must contain at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'The passwords do not match.';
    } else {
        try {
            $pdo = db();
            $check = $pdo->prepare('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1');
            $check->execute([$username, $email]);
            if ($check->fetch()) {
                $error = 'That username or email address is already registered.';
            } else {
                $insert = $pdo->prepare('INSERT INTO users (username, full_name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?, ?)');
                $insert->execute([$username, $fullName, $email, password_hash($password, PASSWORD_DEFAULT), 'cashier', 'pending']);
                flash('Your account has been created. You can sign in after an administrator approves it.');
                redirect('auth/login.php');
            }
        } catch (PDOException $ex) {
            $error = 'Registration could not be completed. Please check your details and try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Create Account - <?= e(SITE_NAME) ?></title><link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=5"></head>
<body class="login-page">
<form method="post" class="login-box" autocomplete="on">
    <h1>&#10010; PharmaCare</h1>
    <p class="muted">Create a new staff account</p>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <label>Full name <input type="text" name="full_name" maxlength="100" value="<?= e($fullName) ?>" required autocomplete="name"></label>
    <label>Username <input type="text" name="username" minlength="3" maxlength="50" value="<?= e($username) ?>" required autocomplete="username"></label>
    <label>Email address <input type="email" name="email" maxlength="190" value="<?= e($email) ?>" required autocomplete="email"></label>
    <label>Password <input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
    <label>Confirm password <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label>
    <button class="btn primary full">Create account</button>
    <p class="muted small">New accounts are cashier accounts. An administrator must approve yours before you can sign in.</p>
    <p class="small"><a href="<?= url('auth/login.php') ?>">Already have an account? Sign in</a></p>
</form>
<script src="<?= url('assets/app.js') ?>?v=5"></script>
</body>
</html>
