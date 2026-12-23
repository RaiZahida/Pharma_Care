<?php
// Sales report for a date range, with CSV export (administrators only).
require __DIR__ . '/../config.php';
require_admin();
$pdo = db();
$from = $_GET['from'] ?? date('Y-m-01');
$to = $_GET['to'] ?? date('Y-m-d');
if (!valid_date($from)) $from = date('Y-m-01');
if (!valid_date($to)) $to = date('Y-m-d');
$range = [$from, $to];

$sum = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(subtotal), 0) AS gross, COALESCE(SUM(discount), 0) AS discount, COALESCE(SUM(total), 0) AS net
    FROM sales WHERE status = 'completed' AND DATE(sold_at) BETWEEN ? AND ?");
$sum->execute($range);
$sum = $sum->fetch();
$cost = $pdo->prepare("SELECT COALESCE(SUM(si.qty * b.cost_price), 0) FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN batches b ON b.id = si.batch_id
    WHERE s.status = 'completed' AND DATE(s.sold_at) BETWEEN ? AND ?");
$cost->execute($range);
$cost = (float) $cost->fetchColumn();

$top = $pdo->prepare("SELECT m.*, SUM(si.qty) AS qty, SUM(si.line_total) AS amount FROM sale_items si JOIN sales s ON s.id = si.sale_id
    JOIN medicines m ON m.id = si.medicine_id WHERE s.status = 'completed' AND DATE(s.sold_at) BETWEEN ? AND ?
    GROUP BY m.id ORDER BY amount DESC LIMIT 10");
$top->execute($range);
$top = $top->fetchAll();

$daily = $pdo->prepare("SELECT DATE(sold_at) AS d, COUNT(*) AS n, SUM(subtotal) AS gross, SUM(discount) AS discount, SUM(total) AS net
    FROM sales WHERE status = 'completed' AND DATE(sold_at) BETWEEN ? AND ? GROUP BY DATE(sold_at) ORDER BY d");
$daily->execute($range);
$daily = $daily->fetchAll();

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales-' . $from . '-to-' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['OR No.', 'Date', 'Cashier', 'Customer', 'Prescription', 'Discount type', 'Subtotal', 'Discount', 'Total'], ',', '"', '');
    $s = $pdo->prepare("SELECT s.*, u.full_name FROM sales s LEFT JOIN users u ON u.id = s.user_id
        WHERE s.status = 'completed' AND DATE(s.sold_at) BETWEEN ? AND ? ORDER BY s.sold_at");
    $s->execute($range);
    foreach ($s as $r) {
        fputcsv($out, array_map('csv_safe', [or_number((int) $r['id']), $r['sold_at'], $r['full_name'], $r['customer_name'], $r['rx_reference'],
            discount_label($r['discount_type']), $r['subtotal'], $r['discount'], $r['total']]), ',', '"', '');
    }
    exit;
}
page_header('Reports');
?>
<h1>Sales Report</h1>
<form method="get" class="search">
    <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
    <button class="btn primary">Show</button>
    <a class="btn" href="?from=<?= e($from) ?>&amp;to=<?= e($to) ?>&amp;export=csv">Export CSV</a>
</form>
<div class="cards even">
    <div class="card"><span>Transactions</span><strong><?= (int) $sum['n'] ?></strong></div>
    <div class="card"><span>Gross sales</span><strong><?= money($sum['gross']) ?></strong></div>
    <div class="card"><span>SC / PWD discounts</span><strong><?= money($sum['discount']) ?></strong></div>
    <div class="card"><span>Net sales</span><strong><?= money($sum['net']) ?></strong></div>
    <div class="card"><span>Gross profit (net - cost)</span><strong><?= money($sum['net'] - $cost) ?></strong></div>
</div>
<div class="grid2">
    <div class="panel">
        <h2>Top 10 medicines by sales</h2>
        <table>
            <tr><th>#</th><th>Medicine</th><th class="num">Qty sold</th><th class="num">Amount</th></tr>
            <?php foreach ($top as $i => $m): ?>
                <tr><td><?= $i + 1 ?></td><td><?= e(medicine_label($m)) ?></td><td class="num"><?= (int) $m['qty'] ?> <?= e($m['unit']) ?></td><td class="num"><?= money($m['amount']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$top): ?><tr><td colspan="4" class="muted">No sales in this period.</td></tr><?php endif; ?>
        </table>
    </div>
    <div class="panel">
        <h2>Daily sales</h2>
        <table>
            <tr><th>Date</th><th class="num">Sales</th><th class="num">Gross</th><th class="num">Discount</th><th class="num">Net</th></tr>
            <?php foreach ($daily as $d): ?>
                <tr><td><?= e(date('D, M j', strtotime($d['d']))) ?></td><td class="num"><?= (int) $d['n'] ?></td><td class="num"><?= money($d['gross']) ?></td>
                    <td class="num"><?= money($d['discount']) ?></td><td class="num"><?= money($d['net']) ?></td></tr>
            <?php endforeach; ?>
            <tr class="total"><td>Total</td><td class="num"><?= (int) $sum['n'] ?></td><td class="num"><?= money($sum['gross']) ?></td><td class="num"><?= money($sum['discount']) ?></td><td class="num"><?= money($sum['net']) ?></td></tr>
        </table>
    </div>
</div>
<?php page_footer();
