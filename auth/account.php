<?php
// My account: profile details, email address, password and the daily briefing setting.
require __DIR__ . '/../config.php';
require_login();

$pdo = db();
$stmt = $pdo->prepare('SELECT id, username, full_name, email FROM users WHERE id = ? LIMIT 1');
$stmt->execute([(int) $_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user) {
    $_SESSION = [];
    redirect('auth/login.php');
}

$error = '';
$notice = '';
$email = (string) ($user['email'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    if (($_POST['action'] ?? '') === 'briefing') {
        $on = isset($_POST['daily_briefing']);
        if (!briefing_installed($pdo)) {
            flash('The daily briefing needs a database update first. Run database/upgrade_daily_briefing.sql.', 'error');
        } elseif ($on && !$user['email']) {
            flash('Add your email address before turning on the daily briefing.', 'error');
        } else {
            briefing_turn($pdo, (int) $user['id'], $on);
            flash($on ? 'Daily briefing turned on.' : 'Daily briefing turned off.');
        }
        redirect('auth/account.php');
    }
    if (($_POST['action'] ?? '') === 'send_briefing') {
        // Sends to the signed-in user only. The normal 9 AM email still goes out as usual.
        $wait = 60 - (time() - ($_SESSION['briefing_sent_at'] ?? 0));
        if (!$user['email']) {
            flash('Add your email address before sending the briefing.', 'error');
        } elseif ($wait > 0) {
            flash('The briefing was just sent. You can send it again in ' . $wait . ' seconds.', 'error');
        } else {
            require __DIR__ . '/../includes/briefing_pdf.php';
            $data = briefing_data($pdo);
            if (briefing_send($user['email'], $data, briefing_pdf($data))) {
                $_SESSION['briefing_sent_at'] = time();
                flash('Briefing sent to ' . $user['email'] . '.');
            } else {
                flash('The briefing could not be sent. Check the email (SMTP) settings in config.local.php.', 'error');
            }
        }
        redirect('auth/account.php');
    }
    if (($_POST['action'] ?? '') === 'password') {
        $new = (string) ($_POST['new_password'] ?? '');
        $find = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $find->execute([(int) $user['id']]);
        $row = $find->fetch();
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $row['password_hash'])) {
            flash('The current password is incorrect. Your password was not changed.', 'error');
        } elseif (strlen($new) < 8) {
            flash('The new password must contain at least 8 characters.', 'error');
        } elseif ($new !== ($_POST['confirm_password'] ?? '')) {
            flash('The new passwords do not match.', 'error');
        } elseif (password_verify($new, $row['password_hash'])) {
            flash('Choose a password that is different from the current one.', 'error');
        } else {
            $row['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$row['password_hash'], (int) $user['id']]);
            sign_in($row);   // stay signed in here; every other device is signed out
            flash('Password changed. Other devices have been signed out.');
        }
        redirect('auth/account.php');
    }
    $email = strtolower(trim($_POST['email'] ?? ''));
    $currentPassword = (string) ($_POST['current_password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Please enter a valid email address.';
    } elseif ($email === strtolower((string) ($user['email'] ?? ''))) {
        $error = 'This is already your current email address.';
    } elseif ($currentPassword === '') {
        $error = 'Enter your current password to confirm this change.';
    } else {
        $auth = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $auth->execute([(int) $user['id']]);
        $authRow = $auth->fetch();
        if (!$authRow || !password_verify($currentPassword, $authRow['password_hash'])) {
            $error = 'The current password is incorrect. Your email was not changed.';
        } else {
            $duplicate = $pdo->prepare('SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND id <> ? LIMIT 1');
            $duplicate->execute([$email, (int) $user['id']]);
            if ($duplicate->fetch()) {
                $error = 'That email address is already linked to another account.';
            } else {
                $oldEmail = (string) ($user['email'] ?? '');
                $update = $pdo->prepare('UPDATE users SET email = ? WHERE id = ?');
                $update->execute([$email, (int) $user['id']]);
                $user['email'] = $email;
                $notice = 'Your email address has been updated.';

                $newHtml = app_email_template('Email address updated', 'The email address for your PharmaCare account has been changed successfully.', 'New email address: ' . $email . "\nDate and time: " . date('d M Y, h:i A'));
                $newText = "Your PharmaCare account email address has been changed successfully.\nNew email: $email\nDate and time: " . date('d M Y, h:i A');
                $newSent = send_app_email($email, SITE_NAME . ' - Email address updated', $newHtml, $newText);
                if ($oldEmail !== '' && filter_var($oldEmail, FILTER_VALIDATE_EMAIL)) {
                    $oldHtml = app_email_template('Account email changed', 'The email address on your account was changed. If you did not make this change, contact your system administrator.', 'New email address: ' . $email . "\nDate and time: " . date('d M Y, h:i A'));
                    send_app_email($oldEmail, SITE_NAME . ' - Account email changed', $oldHtml, 'The email address on your account was changed to ' . $email . '. If this was not you, contact your system administrator.');
                }
                if (!$newSent) {
                    $notice .= ' The account was updated, but the confirmation email could not be sent. SMTP must be configured.';
                } else {
                    $notice .= ' A confirmation email has been sent to your new address.';
                }
            }
        }
    }
}

$displayName = trim((string) $user['full_name']) !== '' ? $user['full_name'] : $user['username'];
$briefingReady = briefing_installed($pdo);
$briefingOn = $briefingReady && briefing_is_on($pdo, (int) $user['id']);
page_header('My account');
?>
<div class="grid2 top">
    <div>
    <section class="panel profile">
        <h2>Your details</h2>
        <dl>
            <div><dt>Full name</dt><dd><?= e($displayName) ?></dd></div>
            <div><dt>Username</dt><dd><?= e($user['username']) ?></dd></div>
            <div><dt>Role</dt><dd><?= is_admin() ? 'Administrator' : 'Cashier' ?></dd></div>
            <div><dt>Email</dt><dd><?= e($user['email'] ?: 'No email added') ?></dd></div>
        </dl>
    </section>
    <section class="panel">
        <h2>Daily briefing</h2>
        <p class="muted">Yesterday's sales, low stock and expiring medicines, emailed as a PDF every morning at <?= e(date('g:i A', strtotime(BRIEFING_TIME))) ?>.</p>
        <?php if (!$briefingReady): ?><div class="alert warning">To use this, run <strong>database/upgrade_daily_briefing.sql</strong> once.</div><?php endif; ?>
        <?php if ($briefingReady && !$user['email']): ?><div class="alert warning">Add your email address first.</div><?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="briefing">
            <label class="check"><input type="checkbox" name="daily_briefing" <?= $briefingOn ? 'checked' : '' ?> <?= $briefingReady && $user['email'] ? '' : 'disabled' ?>> Email me the daily briefing</label>
            <button class="btn primary" <?= $briefingReady && $user['email'] ? '' : 'disabled' ?>>Save</button>
        </form>
        <form method="post" class="briefing-now">
            <?= csrf_field() ?><input type="hidden" name="action" value="send_briefing">
            <button class="btn" <?= $user['email'] ? '' : 'disabled' ?>>Send briefing now</button>
            <a class="btn" href="<?= url('reports/briefing.php') ?>">Download today's PDF</a>
        </form>
    </section>
    </div>
    <div>
    <section class="panel">
        <h2><?= $user['email'] ? 'Change email address' : 'Add an email address' ?></h2>
        <p class="muted">Password reset links are sent to this address.</p>
        <?php if ($notice): ?><div class="alert" role="status"><?= e($notice) ?></div><?php endif; ?>
        <?php if ($error): ?><div class="alert error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="form" autocomplete="on">
            <?= csrf_field() ?>
            <label>New email address <input type="email" name="email" maxlength="190" value="<?= e($email) ?>" placeholder="name@example.com" required autocomplete="email"></label>
            <label>Current password <input type="password" name="current_password" required autocomplete="current-password"></label>
            <button class="btn primary">Save email</button>
        </form>
    </section>
    <section class="panel">
        <h2>Change password</h2>
        <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="action" value="password">
            <label>Current password <input type="password" name="current_password" required autocomplete="current-password"></label>
            <label>New password <input type="password" name="new_password" minlength="8" required autocomplete="new-password"></label>
            <label>Repeat new password <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label>
            <button class="btn primary">Change password</button>
        </form>
    </section>
    </div>
</div>
<?php page_footer();
