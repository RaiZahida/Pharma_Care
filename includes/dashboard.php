<?php
/**
 * Data for the dashboard sales chart.
 */

/** Period key => [button text, name used in titles]. */
const SALES_PERIODS = [
    'week' => ['7 days', 'last 7 days'],
    'month' => ['Month', 'last 30 days'],
    'quarter' => ['3 months', 'last 3 months'],
    'year' => ['Year', 'last 12 months'],
];

/** Current stock, expiry and sales totals used by the signed-in notification bell. */
function notification_summary(PDO $pdo): array
{
    $stock = $pdo->query("SELECT COALESCE(SUM(stock = 0), 0) AS out_of_stock,
            COALESCE(SUM(stock > 0 AND stock <= reorder_level), 0) AS low_stock
        FROM (
            SELECT m.id, m.reorder_level,
                COALESCE(SUM(CASE WHEN b.expiry_date > CURDATE() THEN b.qty_remaining ELSE 0 END), 0) AS stock
            FROM medicines m LEFT JOIN batches b ON b.medicine_id = m.id
            WHERE m.is_active = 1
            GROUP BY m.id
        ) AS inventory")->fetch();

    $expiry = $pdo->query("SELECT
            COALESCE(SUM(CASE WHEN expiry_date <= CURDATE() THEN 1 ELSE 0 END), 0) AS expired,
            COALESCE(SUM(CASE WHEN expiry_date > CURDATE() THEN 1 ELSE 0 END), 0) AS expiring_soon
        FROM batches
        WHERE qty_remaining > 0 AND expiry_date <= CURDATE() + INTERVAL " . (int) NEAR_EXPIRY_DAYS . " DAY")->fetch();

    $today = new DateTimeImmutable('today');
    $tomorrow = $today->modify('+1 day');
    $range = [$today->format('Y-m-d H:i:s'), $tomorrow->format('Y-m-d H:i:s')];

    $sales = $pdo->prepare("SELECT COALESCE(SUM(total), 0) AS amount
        FROM sales WHERE status = 'completed' AND sold_at >= ? AND sold_at < ?");
    $sales->execute($range);
    $sales = $sales->fetch();

    $items = $pdo->prepare("SELECT COALESCE(SUM(si.qty), 0)
        FROM sale_items si JOIN sales s ON s.id = si.sale_id
        WHERE s.status = 'completed' AND s.sold_at >= ? AND s.sold_at < ?");
    $items->execute($range);

    $summary = [
        'out_of_stock' => (int) $stock['out_of_stock'],
        'low_stock' => (int) $stock['low_stock'],
        'expired' => (int) $expiry['expired'],
        'expiring_soon' => (int) $expiry['expiring_soon'],
        'items_sold' => (int) $items->fetchColumn(),
        'sales' => (float) $sales['amount'],
    ];

    if (is_admin()) {
        $cost = $pdo->prepare("SELECT COALESCE(SUM(si.qty * b.cost_price), 0)
            FROM sale_items si
            JOIN sales s ON s.id = si.sale_id
            JOIN batches b ON b.id = si.batch_id
            WHERE s.status = 'completed' AND s.sold_at >= ? AND s.sold_at < ?");
        $cost->execute($range);
        $summary['profit'] = (float) $sales['amount'] - (float) $cost->fetchColumn();
    }

    return $summary;
}

/**
 * Completed sales split into bars of a day, a week (quarter) or a calendar month (year).
 * Returns [['start' => date, 'end' => date, 'label' => .., 'name' => .., 'amount' => .., 'n' => ..], ...].
 */
function sales_chart(PDO $pdo, string $period): array
{
    $todayDate = new DateTimeImmutable('today');
    $bars = [];
    if ($period === 'year') {
        $thisMonth = $todayDate->modify('first day of this month');
        for ($i = 11; $i >= 0; $i--) {
            $start = $thisMonth->modify("-$i months");
            $bars[] = ['start' => $start, 'end' => min($todayDate, $start->modify('last day of this month')), 'label' => $start->format('M'), 'name' => $start->format('F Y')];
        }
    } else {
        [$count, $size] = ['week' => [7, 1], 'month' => [30, 1], 'quarter' => [13, 7]][$period];
        for ($i = $count - 1; $i >= 0; $i--) {
            $end = $todayDate->modify('-' . $i * $size . ' days');
            $start = $end->modify('-' . ($size - 1) . ' days');
            $label = $period === 'week' ? ($i === 0 ? 'Today' : $end->format('D j')) : ($i % ($period === 'month' ? 7 : 3) === 0 ? $end->format('M j') : '');
            $bars[] = ['start' => $start, 'end' => $end, 'label' => $label, 'name' => $size === 1 ? $end->format('D, M j') : $start->format('M j') . ' to ' . $end->format('M j')];
        }
    }
    $daily = $pdo->prepare("SELECT DATE(sold_at) AS d, SUM(total) AS amount, COUNT(*) AS n FROM sales WHERE status = 'completed' AND sold_at >= ? AND sold_at < CURDATE() + INTERVAL 1 DAY GROUP BY DATE(sold_at)");
    $daily->execute([$bars[0]['start']->format('Y-m-d')]);
    $daily = $daily->fetchAll();
    foreach ($bars as &$bar) {
        $inBar = array_filter($daily, fn($d) => $d['d'] >= $bar['start']->format('Y-m-d') && $d['d'] <= $bar['end']->format('Y-m-d'));
        $bar['amount'] = (float) array_sum(array_column($inBar, 'amount'));
        $bar['n'] = (int) array_sum(array_column($inBar, 'n'));
    }
    unset($bar);
    return $bars;
}
