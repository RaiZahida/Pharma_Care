<?php
// Printable receipt for one sale.
require __DIR__ . '/../config.php';
require_login();
$pdo = db();
$s = $pdo->prepare('SELECT s.*, u.full_name AS cashier, v.full_name AS voider FROM sales s
    LEFT JOIN users u ON u.id = s.user_id LEFT JOIN users v ON v.id = s.voided_by WHERE s.id = ?');
$s->execute([(int) ($_GET['id'] ?? 0)]);
$sale = $s->fetch();
if (!$sale) { http_response_code(404); exit('Sale not found.'); }
$i = $pdo->prepare('SELECT si.medicine_id, m.generic_name, m.brand_name, m.strength, m.dosage_form, m.unit, si.price,
        SUM(si.qty) AS qty, SUM(si.line_total) AS amount, GROUP_CONCAT(CONCAT(b.batch_no, " exp ", DATE_FORMAT(b.expiry_date, "%m/%Y")) SEPARATOR ", ") AS batches
    FROM sale_items si JOIN medicines m ON m.id = si.medicine_id JOIN batches b ON b.id = si.batch_id
    WHERE si.sale_id = ? GROUP BY si.medicine_id, si.price, m.generic_name, m.brand_name, m.strength, m.dosage_form, m.unit ORDER BY MIN(si.id)');
$i->execute([$sale['id']]);
$items = $i->fetchAll();
$f = flash();
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?= or_number((int) $sale['id']) ?> - <?= e(SITE_NAME) ?></title><link rel="stylesheet" href="<?= url('assets/style.css') ?>?v=7"></head>
<body class="receipt-page">
<div class="receipt-topbar no-print"><div class="receipt-tools"><a class="btn" href="<?= url('sales/pos.php') ?>">New sale</a><a class="btn" href="<?= url('sales/sales.php') ?>">Sales list</a><button class="btn primary" id="print-receipt">Print receipt</button></div><?= notification_bell() ?></div>
<?php if ($f): ?><div class="alert receipt-msg no-print <?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endif; ?>
<div class="receipt">
    <div class="head">
        <h2><?= e(SITE_NAME) ?></h2>
        <p><?= e(SITE_ADDRESS) ?></p>
        <p><strong><?= $sale['status'] === 'voided' ? 'VOIDED - ' : '' ?>SALES RECEIPT</strong></p>
    </div>
    <?php if ($sale['status'] === 'voided'): ?><div class="alert error">Voided by <?= e($sale['voider']) ?> on <?= e(date('M j, Y g:i A', strtotime($sale['voided_at']))) ?>: <?= e($sale['void_reason']) ?></div><?php endif; ?>
    <table>
        <tr><th>Receipt No.</th><td><?= or_number((int) $sale['id']) ?></td></tr>
        <tr><th>Date</th><td><?= e(date('M j, Y g:i A', strtotime($sale['sold_at']))) ?></td></tr>
        <tr><th>Cashier</th><td><?= e($sale['cashier']) ?></td></tr>
        <?php if ($sale['customer_name'] !== ''): ?><tr><th>Customer</th><td><?= e($sale['customer_name']) ?></td></tr><?php endif; ?>
        <?php if ($sale['rx_reference'] !== ''): ?><tr><th>Prescription</th><td><?= e($sale['rx_reference']) ?></td></tr><?php endif; ?>
    </table>
    <table class="items">
        <tr><th>Item</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Amount</th></tr>
        <?php foreach ($items as $it): ?>
            <tr><td><?= e(medicine_label($it)) ?><br><span class="muted small">Batch <?= e($it['batches']) ?></span></td>
                <td class="num"><?= (int) $it['qty'] ?></td><td class="num"><?= money($it['price']) ?></td><td class="num"><?= money($it['amount']) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <table class="fee">
        <tr><td>Subtotal</td><td class="num"><?= money($sale['subtotal']) ?></td></tr>
        <?php if ($sale['discount'] > 0): ?><tr><td><?= e(discount_label($sale['discount_type'])) ?> discount (<?= DISCOUNT_RATE * 100 ?>%)</td><td class="num">-<?= money($sale['discount']) ?></td></tr><?php endif; ?>
        <tr class="total"><td>Total</td><td class="num"><?= money($sale['total']) ?></td></tr>
        <tr><td>Cash</td><td class="num"><?= money($sale['cash']) ?></td></tr>
        <tr><td>Change</td><td class="num"><?= money($sale['change_due']) ?></td></tr>
    </table>
    <p class="fine">Thank you! Please keep this receipt. Ask your pharmacist about the proper use of your medicines.</p>
</div>
<script src="<?= url('assets/app.js') ?>?v=7"></script>
</body>
</html>
