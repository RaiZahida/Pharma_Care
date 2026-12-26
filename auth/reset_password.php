<?php
// Set a new password using the one-time link from the reset email.
require __DIR__ . '/../config.php';
if (!empty($_SESSION['user_id'])) redirect('index.php');

$token = trim($_GET['token'] ?? $_POST['token'] ?? '');
$error = '';
$validReset = false;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $check = db()->prepare('SELECT id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1');
    $check->execute([hash('sha256', $token)]);
    $validReset = (bool) $check->fetch();
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if (!$validReset) {
        $error = 'This reset link is invalid or has expired. Request a new link.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must contain at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The passwords do not match.';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $find = $pdo->prepare('SELECT pr.id, pr.user_id, u.email FROM password_resets pr INNER JOIN users u ON u.id = pr.user_id WHERE pr.token_hash = ? AND pr.used_at IS NULL AND pr.expires_at > NOW() FOR UPDATE');
            $find->execute([hash('sha256', $token)]);
            $reset = $find->fetch();
            if (!$reset) {
                $pdo->rollBack();
                $validReset = false;
                $error = 'This reset link is invalid or has expired. Request a new link.';
            } else {
                $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $update->execute([password_hash($password, PASSWORD_DEFAULT), (int) $reset['user_id']]);
                $used = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ?');
                $used->execute([(int) $reset['id']]);
                $pdo->commit();
                $notifyEmail = (string) ($reset['email'] ?? '');
                $when = date('d M Y, h:i A');
                $message = 'The password for your PharmaCare account was changed successfully.';
                $details = 'Date and time: ' . $when . "\nIf you made this change, no further action is needed. If you did not reset your password, contact your system administrator immediately.";
                $mailSent = $notifyEmail !== '' && send_app_email(
                    $notifyEmail,
                    SITE_NAME . ' - Your password was changed',
                    app_email_template('Password changed successfully', $message, $details),
                    $message . "\n\n" . $details
                );
                $flashMessage = 'Your password has been updated. You can now sign in.';
                if (!$mailSent) $flashMessage .= ' The confirmation email could not be delivered; SMTP settings need to be checked.';
                flash($flashMessage, $mailSent ? 'success' : 'warning');
                redirect('auth/login.php');
            }
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $ex;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Set New Password - <?= e(SITE_NAME) ?></title><link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=7"></head>
<body class="login-page">
<form method="post" class="login-box" autocomplete="on">
    <h1>&#10010; PharmaCare</h1>
    <p class="muted">Choose a new password</p>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <?php if ($validReset): ?>
        <label>New password <input type="password" name="password" minlength="8" required autocomplete="new-password"></label>
        <label>Confirm new password <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label>
        <button class="btn primary full">Update password</button>
    <?php else: ?>
        <p class="alert error">This reset link is invalid or has expired. Request a new link.</p>
        <a class="btn primary full" href="<?= url('auth/forgot_password.php') ?>">Request a new reset link</a>
    <?php endif; ?>
    <p class="small"><a href="<?= url('auth/login.php') ?>">Back to sign in</a></p>
</form>
<script src="<?= url('assets/app.js') ?>?v=7"></script>
</body>
</html>
