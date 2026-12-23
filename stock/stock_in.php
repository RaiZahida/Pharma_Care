<?php
// Receive a delivery as a new batch (administrators only).
require __DIR__ . '/../config.php';
require_admin();
$pdo = db();
$v = ['medicine_id' => (int) ($_GET['medicine_id'] ?? 0), 'supplier_id' => '', 'batch_no' => '', 'expiry_date' => '', 'qty' => '', 'cost_price' => ''];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $v = ['medicine_id' => (int) ($_POST['medicine_id'] ?? 0), 'supplier_id' => (int) ($_POST['supplier_id'] ?? 0) ?: null,
          'batch_no' => strtoupper(trim($_POST['batch_no'] ?? '')), 'expiry_date' => $_POST['expiry_date'] ?? '',
          'qty' => (int) ($_POST['qty'] ?? 0), 'cost_price' => $_POST['cost_price'] ?? ''];
    $m = $v['medicine_id'] ? find_medicine($v['medicine_id']) : null;
    if (!$m) $errors[] = 'Choose a medicine.';
    if (!preg_match('/^[A-Z0-9-]{2,40}$/', $v['batch_no'])) $errors[] = 'Batch / lot number must be 2 to 40 letters, digits or dashes.';
    if (!valid_date($v['expiry_date'])) $errors[] = 'Enter a valid expiry date.';
    elseif (expiry_status($v['expiry_date']) === 'expired') $errors[] = 'This batch is already expired. Do not receive expired stock.';
    if ($v['qty'] < 1) $errors[] = 'Quantity must be at least 1.';
    if (!is_numeric($v['cost_price']) || $v['cost_price'] < 0) $errors[] = 'Enter a valid cost price per unit.';
    if (!$errors) {
        try {
            $pdo->prepare('INSERT INTO batches (medicine_id, supplier_id, batch_no, expiry_date, qty_received, qty_remaining, cost_price, received_at, received_by)
                           VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)')
                ->execute([$v['medicine_id'], $v['supplier_id'], $v['batch_no'], $v['expiry_date'], $v['qty'], $v['qty'], round((float) $v['cost_price'], 2), $_SESSION['user_id']]);
            $warn = expiry_status($v['expiry_date']) === 'near' ? ' Note: this batch expires within ' . NEAR_EXPIRY_DAYS . ' days.' : '';
            flash('Received ' . $v['qty'] . ' ' . $m['unit'] . ' of ' . medicine_label($m) . ' (batch ' . $v['batch_no'] . ').' . $warn, $warn ? 'warning' : 'success');
            redirect('stock/stock_in.php');
        } catch (PDOException $ex) {
            if ($ex->errorInfo[1] != 1062) throw $ex;
            $errors[] = 'This batch number was already received for this medicine.';
        }
    }
}
$meds = $pdo->query('SELECT * FROM medicines WHERE is_active = 1 ORDER BY generic_name, strength')->fetchAll();
$sups = $pdo->query('SELECT * FROM suppliers ORDER BY name')->fetchAll();
$recent = $pdo->query('SELECT b.*, m.generic_name, m.brand_name, m.strength, m.dosage_form, s.name AS supplier, u.full_name
    FROM batches b JOIN medicines m ON m.id = b.medicine_id LEFT JOIN suppliers s ON s.id = b.supplier_id LEFT JOIN users u ON u.id = b.received_by
    ORDER BY b.received_at DESC, b.id DESC LIMIT 10')->fetchAll();
page_header('Stock In');
?>
<h1>Stock In (Receive Delivery)</h1>
<?php foreach ($errors as $er): ?><div class="alert error"><?= e($er) ?></div><?php endforeach; ?>
<div class="grid3">
<form method="post" class="panel form">
    <?= csrf_field() ?>
    <label>Medicine <select name="medicine_id" required><option value="">- Choose -</option>
        <?php foreach ($meds as $m): ?><option value="<?= $m['id'] ?>" <?= $v['medicine_id'] === (int) $m['id'] ? 'selected' : '' ?>><?= e(medicine_label($m)) ?></option><?php endforeach; ?>
    </select></label>
    <label>Supplier <select name="supplier_id"><option value="">- None -</option>
        <?php foreach ($sups as $s): ?><option value="<?= $s['id'] ?>" <?= (int) $v['supplier_id'] === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
    </select></label>
    <div class="row">
        <label>Batch / lot no. <input type="text" name="batch_no" value="<?= e($v['batch_no']) ?>" required></label>
        <label>Expiry date <input type="date" name="expiry_date" value="<?= e($v['expiry_date']) ?>" required></label>
    </div>
    <div class="row">
        <label>Quantity received <input type="number" min="1" name="qty" value="<?= e($v['qty']) ?>" required></label>
        <label>Cost per unit (<?= trim(CURRENCY) ?>) <input type="number" step="0.01" min="0" name="cost_price" value="<?= e($v['cost_price']) ?>" required></label>
    </div>
    <button class="btn primary">Receive Stock</button>
</form>
<div class="panel">
    <h2>Recently received</h2>
    <table>
        <tr><th>Date</th><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="num">Qty</th><th>Supplier</th></tr>
        <?php foreach ($recent as $b): ?>
            <tr><td><?= e(date('M j, Y', strtotime($b['received_at']))) ?></td><td><?= e(medicine_label($b)) ?></td><td class="code"><?= e($b['batch_no']) ?></td>
                <td><?= e(date('M j, Y', strtotime($b['expiry_date']))) ?></td><td class="num"><?= (int) $b['qty_received'] ?></td><td><?= e($b['supplier']) ?></td></tr>
        <?php endforeach; ?>
    </table>
</div>
</div>
<?php page_footer();
