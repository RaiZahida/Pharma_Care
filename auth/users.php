<?php
// Approve new accounts and turn accounts on or off (administrators only).
require __DIR__ . '/../config.php';
require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['user_id'] ?? 0);
    $s = $pdo->prepare('SELECT full_name FROM users WHERE id = ?');
    $s->execute([$id]);
    $name = $s->fetchColumn();
    // [status it must have now, new status (null deletes the account), message]
    $actions = [
        'approve' => ['pending', 'active', 'approved and can now sign in'],
        'reject' => ['pending', null, 'was not approved and has been removed'],
        'turn_off' => ['active', 'disabled', 'turned off and signed out'],
        'turn_on' => ['disabled', 'active', 'turned on'],
    ];
    $action = $actions[(string) ($_POST['action'] ?? '')] ?? null;
    if ($id === (int) $_SESSION['user_id']) {
        flash('You cannot change your own account here.', 'error');   // so there is always one administrator left
    } elseif ($action && $name !== false) {
        [$from, $to, $message] = $action;
        if ($to === null) {
            $change = $pdo->prepare('DELETE FROM users WHERE id = ? AND status = ?');
            $change->execute([$id, $from]);
        } else {
            $change = $pdo->prepare('UPDATE users SET status = ? WHERE id = ? AND status = ?');
            $change->execute([$to, $id, $from]);
        }
        if ($change->rowCount() === 1) flash($name . ': ' . $message . '.');
        else flash('That account has already been changed.', 'error');
    }
    redirect('auth/users.php');
}

$users = $pdo->query("SELECT id, username, full_name, email, role, status FROM users ORDER BY FIELD(status, 'pending', 'active', 'disabled'), full_name")->fetchAll();
$labels = ['pending' => ['near', 'Waiting for approval'], 'active' => ['ok', 'Active'], 'disabled' => ['expired', 'Turned off']];
page_header('Users');
$button = function (array $u, string $action, string $text, string $class = '', string $confirm = ''): void { ?>
    <form method="post"<?= $confirm ? ' onsubmit="return confirm(' . e(json_encode($confirm)) . ')"' : '' ?>><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>"><button class="btn small <?= $class ?>" name="action" value="<?= $action ?>"><?= $text ?></button></form>
<?php };
?>
<h1>Users</h1>
<p class="muted">Approve only people who work at the pharmacy. Everyone with an active account can see sales and stock.</p>
<table>
    <tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr>
    <?php foreach ($users as $u): ?>
        <tr>
            <td><?= e($u['full_name']) ?></td><td><?= e($u['username']) ?></td><td><?= e($u['email'] ?: '-') ?></td>
            <td><?= $u['role'] === 'admin' ? 'Administrator' : 'Cashier' ?></td>
            <td><span class="badge <?= $labels[$u['status']][0] ?>"><?= $labels[$u['status']][1] ?></span></td>
            <td class="actions"><?php
                if ((int) $u['id'] === (int) $_SESSION['user_id']) echo '<span class="muted small">You</span>';
                elseif ($u['status'] === 'pending') { $button($u, 'approve', 'Approve', 'primary'); $button($u, 'reject', 'Reject', 'danger', 'Remove this request from ' . $u['full_name'] . '?'); }
                elseif ($u['status'] === 'active') $button($u, 'turn_off', 'Turn off', 'danger', 'Turn off the account of ' . $u['full_name'] . '?');
                else $button($u, 'turn_on', 'Turn on');
            ?></td>
        </tr>
    <?php endforeach; ?>
</table>
<?php page_footer();
