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
