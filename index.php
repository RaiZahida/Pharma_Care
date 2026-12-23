<?php
// Dashboard: today's numbers, sales chart, low stock, expiring batches and recent sales.
require __DIR__ . '/config.php';
require_login();
$pdo = db();

$today = $pdo->query("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS amount FROM sales WHERE status = 'completed' AND DATE(sold_at) = CURDATE()")->fetch();
$meds = medicines_with_stock('m.is_active = 1');
$low = array_values(array_filter($meds, fn($m) => $m['stock'] <= $m['reorder_level']));
usort($low, fn($a, $b) => $a['stock'] / max(1, $a['reorder_level']) <=> $b['stock'] / max(1, $b['reorder_level']));
$expiring = $pdo->query("SELECT b.*, m.generic_name, m.brand_name, m.strength, m.dosage_form FROM batches b JOIN medicines m ON m.id = b.medicine_id
    WHERE b.qty_remaining > 0 AND b.expiry_date <= CURDATE() + INTERVAL " . (int) NEAR_EXPIRY_DAYS . " DAY ORDER BY b.expiry_date")->fetchAll();
$expiredCount = count(array_filter($expiring, fn($b) => expiry_status($b['expiry_date']) === 'expired'));

$periods = SALES_PERIODS;
$period = $_GET['period'] ?? 'week';
if (!is_string($period) || !isset($periods[$period])) $period = 'week';
$bars = sales_chart($pdo, $period);
$periodTotal = array_sum(array_column($bars, 'amount'));
$periodCount = array_sum(array_column($bars, 'n'));
$max = max(1, max(array_column($bars, 'amount')));
$best = array_search(max(array_column($bars, 'amount')), array_column($bars, 'amount'), true);
$recent = $pdo->query("SELECT s.*, u.full_name FROM sales s LEFT JOIN users u ON u.id = s.user_id ORDER BY s.sold_at DESC, s.id DESC LIMIT 6")->fetchAll();

page_header('Dashboard');
?>
<div class="title-row"><h1>Dashboard</h1><a class="btn primary" href="<?= url('sales/pos.php') ?>">New sale</a></div>
<div class="cards">
    <div class="card"><span>Sales today</span><strong><?= money($today['amount']) ?></strong></div>
    <div class="card"><span>Transactions today</span><strong><?= (int) $today['n'] ?></strong></div>
    <div class="card"><span>Sales <?= $periods[$period][1] ?></span><strong><?= money($periodTotal) ?></strong></div>
    <a class="card <?= $low ? 'warn' : '' ?>" href="<?= url('stock/medicines.php') ?>?stock=low"><span>Low / out of stock</span><strong><?= count($low) ?></strong></a>
    <a class="card <?= $expiredCount ? 'bad' : '' ?>" href="<?= url('stock/inventory.php') ?>?filter=expired"><span>Expired batches on shelf</span><strong><?= $expiredCount ?></strong></a>
</div>
<div class="grid2">
    <div class="panel">
        <h2>Sales for the <?= $periods[$period][1] ?></h2>
        <nav class="periods" aria-label="Sales period">
            <?php foreach ($periods as $k => $p): ?><a href="<?= url('index.php') ?>?period=<?= $k ?>"<?= $k === $period ? ' class="active" aria-current="true"' : '' ?>><?= $p[0] ?></a><?php endforeach; ?>
        </nav>
        <p class="muted small"><?= $periodCount ?> sale<?= $periodCount === 1 ? '' : 's' ?> from <?= $bars[0]['start']->format('M j, Y') ?> to today<?= $period === 'quarter' ? '. Each bar is one week.' : ($period === 'year' ? '. Each bar is one month.' : '.') ?></p>
        <div class="chart bars-<?= count($bars) ?>">
        <?php foreach ($bars as $i => $bar): $isLast = $i === count($bars) - 1; ?>
            <div class="col <?= $isLast ? 'now' : '' ?>" tabindex="0" aria-label="<?= e($bar['name'] . ': ' . money($bar['amount']) . ', ' . $bar['n'] . ' sales') ?>">
                <?php if ($bar['amount'] > 0 && ($period === 'week' || $i === $best)): ?><span><?= number_format($bar['amount']) ?></span><?php endif; ?>
                <i style="height: <?= $bar['amount'] > 0 ? max(2, round($bar['amount'] / $max * 220)) : 0 ?>px"></i><b><?= e($bar['label']) ?></b>
                <em class="<?= $i < count($bars) / 3 ? 'left' : ($i >= count($bars) * 2 / 3 ? 'right' : '') ?>"><strong><?= money($bar['amount']) ?></strong><?= e($bar['name']) ?>, <?= $bar['n'] ?> sale<?= $bar['n'] === 1 ? '' : 's' ?></em>
            </div>
        <?php endforeach; ?>
        </div>
        <details class="small"><summary>Show as a table</summary>
            <table><tr><th>Period</th><th class="num">Sales</th><th class="num">Amount</th></tr>
                <?php foreach (array_reverse($bars) as $bar): ?><tr><td><?= e($bar['name']) ?></td><td class="num"><?= $bar['n'] ?></td><td class="num"><?= money($bar['amount']) ?></td></tr><?php endforeach; ?>
            </table>
        </details>
    </div>
    <div class="panel">
        <div class="title-row"><h2>Low stock</h2><?php if (is_admin()): ?><a class="btn small" href="<?= url('stock/stock_in.php') ?>">Stock In</a><?php endif; ?></div>
        <table>
            <tr><th>Medicine</th><th class="num">On hand</th><th class="num">Reorder at</th></tr>
            <?php foreach (array_slice($low, 0, 8) as $m): ?>
                <tr><td><?= e(medicine_label($m)) ?></td>
                    <td class="num"><span class="badge <?= $m['stock'] == 0 ? 'expired' : 'near' ?>"><?= $m['stock'] == 0 ? 'Out of stock' : (int) $m['stock'] . ' ' . e($m['unit']) ?></span></td>
                    <td class="num"><?= (int) $m['reorder_level'] ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$low): ?><tr><td colspan="3" class="muted">All medicines are above their reorder level.</td></tr><?php endif; ?>
        </table>
    </div>
</div>
<div class="grid2">
    <div class="panel">
        <div class="title-row"><h2>Expired and expiring within <?= NEAR_EXPIRY_DAYS ?> days</h2><a class="btn small" href="<?= url('stock/inventory.php') ?>?filter=expiring">View all</a></div>
        <table>
            <tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="num">Qty</th><th></th></tr>
            <?php foreach (array_slice($expiring, 0, 8) as $b): ?>
                <tr><td><?= e(medicine_label($b)) ?></td><td class="code"><?= e($b['batch_no']) ?></td><td><?= e(date('M j, Y', strtotime($b['expiry_date']))) ?></td>
                    <td class="num"><?= (int) $b['qty_remaining'] ?></td><td><?= expiry_badge($b['expiry_date']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$expiring): ?><tr><td colspan="5" class="muted">No batches are near expiry.</td></tr><?php endif; ?>
        </table>
    </div>
    <div class="panel">
        <div class="title-row"><h2>Recent sales</h2><a class="btn small" href="<?= url('sales/sales.php') ?>">All sales</a></div>
        <table>
            <tr><th>OR No.</th><th>Time</th><th>Cashier</th><th class="num">Total</th></tr>
            <?php foreach ($recent as $s): ?>
                <tr><td><a href="<?= url('sales/receipt.php') ?>?id=<?= $s['id'] ?>"><?= or_number((int) $s['id']) ?></a><?= $s['status'] === 'voided' ? ' <span class="badge expired">Voided</span>' : '' ?></td>
                    <td><?= e(date('M j, g:i A', strtotime($s['sold_at']))) ?></td><td><?= e($s['full_name']) ?></td><td class="num"><?= money($s['total']) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>
<?php page_footer();
