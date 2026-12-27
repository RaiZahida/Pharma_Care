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

/** Current medicine and batch IDs represented by each stock/expiry alert. */
function notification_alert_items(PDO $pdo): array
{
    $items = [
        'out_of_stock' => [],
        'low_stock' => [],
        'expired' => [],
        'expiring_soon' => [],
    ];
    $stock = $pdo->query("SELECT id, CASE WHEN stock = 0 THEN 'out_of_stock' ELSE 'low_stock' END AS alert_type
        FROM (
            SELECT m.id, m.reorder_level,
                COALESCE(SUM(CASE WHEN b.expiry_date > CURDATE() THEN b.qty_remaining ELSE 0 END), 0) AS stock
            FROM medicines m LEFT JOIN batches b ON b.medicine_id = m.id
            WHERE m.is_active = 1
            GROUP BY m.id
        ) AS inventory
        WHERE stock = 0 OR (stock > 0 AND stock <= reorder_level)")->fetchAll();
    foreach ($stock as $item) {
        $items[$item['alert_type']][] = (int) $item['id'];
    }

    $expiry = $pdo->query("SELECT id, CASE WHEN expiry_date <= CURDATE() THEN 'expired' ELSE 'expiring_soon' END AS alert_type
        FROM batches
        WHERE qty_remaining > 0 AND expiry_date <= CURDATE() + INTERVAL " . (int) NEAR_EXPIRY_DAYS . " DAY")->fetchAll();
    foreach ($expiry as $item) {
        $items[$item['alert_type']][] = (int) $item['id'];
    }

    return $items;
}

/** Mark the current items in one alert as seen for this signed-in user. */
function notification_mark_seen(array $alertItems, string $type): void
{
    if (!array_key_exists($type, $alertItems)) {
        throw new InvalidArgumentException('Unknown notification alert.');
    }

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId < 1) {
        return;
    }

    $seen = $_SESSION['notification_seen'][$userId][$type] ?? [];
    $_SESSION['notification_seen'][$userId][$type] = array_values(array_unique(array_merge($seen, $alertItems[$type])));
}

/** Count current alert items not yet seen by this signed-in user. */
function notification_unread_counts(array $alertItems): array
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $unread = [];
    foreach ($alertItems as $type => $ids) {
        $current = array_values(array_unique(array_map('intval', $ids)));
        $seen = $userId > 0 ? ($_SESSION['notification_seen'][$userId][$type] ?? []) : [];
        $seen = array_values(array_intersect(array_map('intval', $seen), $current));
        if ($userId > 0) {
            $_SESSION['notification_seen'][$userId][$type] = $seen;
        }
        $unread[$type] = count(array_diff($current, $seen));
    }
    return $unread;
}

/** Names shown for each kind of notification; the rest are counted as "and N more". */
const NOTIFICATION_NAMES = 2;

/** Current stock, expiry, waiting accounts and today's sales, used by the signed-in notification bell. */
function notification_summary(PDO $pdo): array
{
    $first = fn(array $rows, callable $text) => array_map($text, array_slice(array_values($rows), 0, NOTIFICATION_NAMES));

    $low = array_filter(medicines_with_stock('m.is_active = 1'), fn($m) => $m['stock'] <= $m['reorder_level']);
    usort($low, fn($a, $b) => $a['stock'] / max(1, $a['reorder_level']) <=> $b['stock'] / max(1, $b['reorder_level']));
    $out = array_filter($low, fn($m) => $m['stock'] == 0);
    $low = array_filter($low, fn($m) => $m['stock'] > 0);

    $batches = $pdo->query('SELECT b.batch_no, b.expiry_date, b.qty_remaining, m.generic_name, m.brand_name, m.strength, m.dosage_form, m.unit
        FROM batches b JOIN medicines m ON m.id = b.medicine_id
        WHERE b.qty_remaining > 0 AND b.expiry_date <= CURDATE() + INTERVAL ' . (int) NEAR_EXPIRY_DAYS . ' DAY ORDER BY b.expiry_date')->fetchAll();
    $expired = array_filter($batches, fn($b) => expiry_status($b['expiry_date']) === 'expired');
    $expiring = array_filter($batches, fn($b) => expiry_status($b['expiry_date']) === 'near');

    $waiting = is_admin() ? $pdo->query("SELECT full_name FROM users WHERE status = 'pending' ORDER BY id")->fetchAll() : [];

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
        'alert_items' => notification_alert_items($pdo),
        'out_of_stock' => count($out),
        'out_names' => $first($out, 'medicine_label'),
        'low_stock' => count($low),
        'low_names' => $first($low, fn($m) => medicine_label($m) . ', ' . $m['stock'] . ' ' . $m['unit'] . ' left'),
        'expired' => count($expired),
        'expired_names' => $first($expired, fn($b) => medicine_label($b) . ', batch ' . $b['batch_no']),
        'expiring_soon' => count($expiring),
        'expiring_names' => $first($expiring, fn($b) => medicine_label($b) . ', ' . days_to_expiry($b['expiry_date']) . ' days left'),
        'waiting' => count($waiting),
        'waiting_names' => $first($waiting, fn($u) => $u['full_name']),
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
