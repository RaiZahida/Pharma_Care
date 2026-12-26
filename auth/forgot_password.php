
<?php
// Ask for a password reset link. Requests are limited by email address and by IP address.
require __DIR__ . '/../config.php';

if (!empty($_SESSION['user_id'])) {
    redirect('index.php');
}

$error = '';
$notice = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email = strtolower(trim($_POST['email'] ?? ''));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Enter a valid email address.';
    } elseif (APP_SECURITY_KEY === '') {
        $error = 'Password reset is not set up yet. Add APP_SECURITY_KEY to config.local.php.';
    } else {
        $pdo = db();

        // Hash email and IP so raw personal data is not stored in the attempts table.
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        $emailHash = hash_hmac(
            'sha256',
            $email,
            APP_SECURITY_KEY
        );

        $ipHash = hash_hmac(
            'sha256',
            $ip,
            APP_SECURITY_KEY
        );

        // Remove old attempt records to prevent unnecessary table growth.
        $pdo->exec(
            'DELETE FROM password_reset_attempts
             WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)'
        );

        // Record this request before checking whether the account exists.
        $attempt = $pdo->prepare(
            'INSERT INTO password_reset_attempts
             (email_hash, ip_hash)
             VALUES (?, ?)'
        );

        $attempt->execute([$emailHash, $ipHash]);

        // Count requests for this email in the last 15 minutes.
        $emailCountStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM password_reset_attempts
             WHERE email_hash = ?
             AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
        );

        $emailCountStmt->execute([$emailHash]);
        $emailCount = (int) $emailCountStmt->fetchColumn();

        // Count requests from this IP in the last 15 minutes.
        $ipCountStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM password_reset_attempts
             WHERE ip_hash = ?
             AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
        );

        $ipCountStmt->execute([$ipHash]);
        $ipCount = (int) $ipCountStmt->fetchColumn();

        // Allow maximum 3 requests per email and 20 per IP.
        $rateLimited = ($emailCount > 3 || $ipCount > 20);

        if (!$rateLimited) {

            // Same response is shown for registered and unregistered emails.
            $stmt = $pdo->prepare(
                'SELECT id, email FROM users
                 WHERE LOWER(email) = LOWER(?) AND status = "active"
                 LIMIT 1'
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user) {
                $token = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $token);

                $pdo->beginTransaction();

                try {
                    $delete = $pdo->prepare(
                        'DELETE FROM password_resets WHERE user_id = ?'
                    );

                    $delete->execute([(int) $user['id']]);

                    $insert = $pdo->prepare(
                        'INSERT INTO password_resets
                         (user_id, token_hash, expires_at)
                         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))'
                    );

                    $insert->execute([
                        (int) $user['id'],
                        $tokenHash
                    ]);

                    $pdo->commit();

                } catch (Throwable $ex) {
                    $pdo->rollBack();
                    throw $ex;
                }

                $resetUrl = rtrim(APP_BASE_URL, '/')
                    . '/auth/reset_password.php?token='
                    . urlencode($token);

                $subject = SITE_NAME . ' - Password reset request';

                $message = "A password reset was requested for your account. "
                    . "Use the secure link below within 1 hour to choose a new password. "
                    . "If you did not request this, you can ignore this email.";

                $details = "Reset link: " . $resetUrl
                    . "\n\nThis link expires in 1 hour and can only be used once.";

                $html = app_email_template(
                    'Reset your password',
                    $message,
                    $details
                );

                $text = $message . "\n\n" . $details;

                $sent = send_app_email(
                    $user['email'],
                    $subject,
                    $html,
                    $text
                );

                if (!$sent) {
                    // Remove unusable token if email delivery fails.
                    $remove = $pdo->prepare(
                        'DELETE FROM password_resets
                         WHERE user_id = ? AND token_hash = ?'
                    );

                    $remove->execute([
                        (int) $user['id'],
                        $tokenHash
                    ]);
                }
            }
        }

        // Keep the response generic to avoid revealing registered accounts.
        $notice = 'If an account uses that email address, a reset link will be sent when email delivery is configured. The link is valid for 1 hour.';

        if ($rateLimited) {
            $notice .= ' Please wait 15 minutes before trying again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Forgot Password - <?= e(SITE_NAME) ?></title>
    <link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=5">
</head>

<body class="login-page">

<form method="post" class="login-box" autocomplete="on">

    <h1>&#10010; PharmaCare</h1>

    <p class="muted">Reset your account password</p>

    <?php if ($notice): ?>
        <div class="alert"><?= e($notice) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert error"><?= e($error) ?></div>
    <?php endif; ?>

    <?= csrf_field() ?>

    <label>
        Registered email address
        <input
            type="email"
            name="email"
            maxlength="190"
            value="<?= e($email) ?>"
            required
            autocomplete="email"
        >
    </label>

    <button class="btn primary full">Send reset link</button>

    <p class="small">
        <a href="<?= url('auth/login.php') ?>">Back to sign in</a>
    </p>

</form>

<script src="<?= url('assets/app.js') ?>?v=5"></script>
</body>
</html>
