<?php
// Stock by batch, disposal of expired batches and the disposal log.
require __DIR__ . '/../config.php';
require_login();
$pdo = db();

// Dispose of an expired batch: the remaining quantity is written off and logged.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_admin();
    $pdo->beginTransaction();
    $s = $pdo->prepare('SELECT * FROM batches WHERE id = ? FOR UPDATE');
    $s->execute([(int) ($_POST['batch_id'] ?? 0)]);
    $b = $s->fetch();
    if (!$b || $b['qty_remaining'] <= 0 || expiry_status($b['expiry_date']) !== 'expired') {
        $pdo->rollBack();
        flash('Only expired batches with stock left can be disposed of.', 'error');
    } else {
        $pdo->prepare('INSERT INTO adjustments (batch_id, qty, reason, user_id, created_at) VALUES (?, ?, ?, ?, NOW())')
            ->execute([$b['id'], $b['qty_remaining'], 'Expired - disposed and recorded', $_SESSION['user_id']]);
        $pdo->prepare('UPDATE batches SET qty_remaining = 0 WHERE id = ?')->execute([$b['id']]);
        $pdo->commit();
        flash('Batch ' . $b['batch_no'] . ': ' . $b['qty_remaining'] . ' expired unit(s) disposed of and recorded.');
    }
    redirect('stock/inventory.php?filter=' . urlencode($_POST['filter'] ?? 'all'));
}

$filter = $_GET['filter'] ?? 'all';
$where = 'b.qty_remaining > 0';
if ($filter === 'expiring') $where .= ' AND b.expiry_date <= CURDATE() + INTERVAL ' . (int) NEAR_EXPIRY_DAYS . ' DAY';
if ($filter === 'expired') $where .= ' AND b.expiry_date <= CURDATE()';
if ($filter === 'near') $where .= ' AND b.expiry_date > CURDATE() AND b.expiry_date <= CURDATE() + INTERVAL ' . (int) NEAR_EXPIRY_DAYS . ' DAY';
$batches = $pdo->query("SELECT b.*, m.generic_name, m.brand_name, m.strength, m.dosage_form, m.unit, s.name AS supplier
    FROM batches b JOIN medicines m ON m.id = b.medicine_id LEFT JOIN suppliers s ON s.id = b.supplier_id
    WHERE $where ORDER BY b.expiry_date, m.generic_name")->fetchAll();
$value = $pdo->query('SELECT COALESCE(SUM(qty_remaining * cost_price), 0) FROM batches WHERE qty_remaining > 0 AND expiry_date > CURDATE()')->fetchColumn();
$adj = $pdo->query('SELECT a.*, b.batch_no, m.generic_name, m.brand_name, m.strength, m.dosage_form, u.full_name FROM adjustments a
    JOIN batches b ON b.id = a.batch_id JOIN medicines m ON m.id = b.medicine_id LEFT JOIN users u ON u.id = a.user_id ORDER BY a.created_at DESC LIMIT 10')->fetchAll();
page_header('Inventory');
?>
<div class="title-row"><h1>Inventory by Batch</h1><p class="muted">Stock value at cost (unexpired): <strong><?= money($value) ?></strong></p></div>
<div class="tabs">
    <?php foreach (['all' => 'All batches in stock', 'expiring' => 'Expired + expiring in ' . NEAR_EXPIRY_DAYS . ' days', 'expired' => 'Expired only', 'near' => 'Expiring within ' . NEAR_EXPIRY_DAYS . ' days'] as $k => $label): ?>
        <a class="btn small <?= $filter === $k ? 'primary' : '' ?>" href="?filter=<?= $k ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>
<table>
    <tr><th>Medicine</th><th>Batch / lot</th><th>Supplier</th><th>Received</th><th>Expiry</th><th class="num">Remaining</th><th class="num">Cost</th><th>Status</th><th></th></tr>
    <?php foreach ($batches as $b): $st = expiry_status($b['expiry_date']); ?>
        <tr class="<?= $st === 'expired' ? 'row-expired' : '' ?>">
            <td><?= e(medicine_label($b)) ?></td><td class="code"><?= e($b['batch_no']) ?></td><td><?= e($b['supplier']) ?></td>
            <td><?= e(date('M j, Y', strtotime($b['received_at']))) ?></td><td><?= e(date('M j, Y', strtotime($b['expiry_date']))) ?></td>
            <td class="num"><?= (int) $b['qty_remaining'] ?> / <?= (int) $b['qty_received'] ?> <?= e($b['unit']) ?></td>
            <td class="num"><?= money($b['cost_price']) ?></td>
            <td><?= expiry_badge($b['expiry_date']) ?></td>
            <td class="actions"><?php if ($st === 'expired' && is_admin()): ?>
                <form method="post" onsubmit="return confirm('Dispose of <?= (int) $b['qty_remaining'] ?> expired unit(s) from batch <?= e($b['batch_no']) ?>?')">
                    <?= csrf_field() ?><input type="hidden" name="batch_id" value="<?= $b['id'] ?>"><input type="hidden" name="filter" value="<?= e($filter) ?>">
                    <button class="btn small danger">Dispose</button></form>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$batches): ?><tr><td colspan="9" class="muted">No batches to show.</td></tr><?php endif; ?>
</table>
<div class="panel">
    <h2>Disposal log</h2>
    <table>
        <tr><th>Date</th><th>Medicine</th><th>Batch</th><th class="num">Qty</th><th>Reason</th><th>By</th></tr>
        <?php foreach ($adj as $a): ?>
            <tr><td><?= e(date('M j, Y g:i A', strtotime($a['created_at']))) ?></td><td><?= e(medicine_label($a)) ?></td><td class="code"><?= e($a['batch_no']) ?></td>
                <td class="num"><?= (int) $a['qty'] ?></td><td><?= e($a['reason']) ?></td><td><?= e($a['full_name']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$adj): ?><tr><td colspan="6" class="muted">Nothing has been disposed of yet.</td></tr><?php endif; ?>
    </table>
</div>
<?php page_footer();
