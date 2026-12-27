<?php
/**
 * Daily briefing: yesterday's sales and the stock that needs attention, emailed as a PDF each morning.
 * scripts/send_daily_briefing.php sends it. Users turn it on in My account.
 * Code that needs the PDF itself also loads includes/briefing_pdf.php.
 */

/** False until database/upgrade_daily_briefing.sql has been run on an older database. */
function briefing_installed(PDO $pdo): bool
{
    return (bool) $pdo->query("SHOW TABLES LIKE 'briefing_subscribers'")->fetchColumn();
}

function briefing_is_on(PDO $pdo, int $userId): bool
{
    $s = $pdo->prepare('SELECT 1 FROM briefing_subscribers WHERE user_id = ?');
    $s->execute([$userId]);
    return (bool) $s->fetchColumn();
}

function briefing_turn(PDO $pdo, int $userId, bool $on): void
{
    if (!$on) {
        $pdo->prepare('DELETE FROM briefing_subscribers WHERE user_id = ?')->execute([$userId]);
        return;
    }
    // Turned on after today's sending time: count today as done, so the first email comes tomorrow morning.
    $lastSent = briefing_is_due() ? date('Y-m-d') : null;
    $pdo->prepare('INSERT IGNORE INTO briefing_subscribers (user_id, last_sent_on) VALUES (?, ?)')->execute([$userId, $lastSent]);
}

/** True from BRIEFING_TIME until midnight. */
function briefing_is_due(): bool
{
    return date('H:i') >= BRIEFING_TIME;
}

/** Everything shown in the briefing. "Yesterday" is the last full day of sales. */
function briefing_data(PDO $pdo): array
{
    $day = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS amount FROM sales
        WHERE status = 'completed' AND sold_at >= CURDATE() - INTERVAL ? DAY AND sold_at < CURDATE() - INTERVAL ? DAY");
    $range = function (int $from, int $to) use ($day): array {
        $day->execute([$from, $to]);
        return $day->fetch();
    };
    $yesterday = $range(1, 0);
    $dayBefore = $range(2, 1);
    $week = $range(7, 0);

    $top = $pdo->query("SELECT m.*, SUM(si.qty) AS qty, SUM(si.line_total) AS amount
        FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN medicines m ON m.id = si.medicine_id
        WHERE s.status = 'completed' AND s.sold_at >= CURDATE() - INTERVAL 1 DAY AND s.sold_at < CURDATE()
        GROUP BY m.id ORDER BY amount DESC LIMIT 5")->fetchAll();

    $low = array_values(array_filter(medicines_with_stock('m.is_active = 1'), fn($m) => $m['stock'] <= $m['reorder_level']));
    usort($low, fn($a, $b) => $a['stock'] / max(1, $a['reorder_level']) <=> $b['stock'] / max(1, $b['reorder_level']));

    $batches = $pdo->query('SELECT b.*, m.generic_name, m.brand_name, m.strength, m.dosage_form, m.unit
        FROM batches b JOIN medicines m ON m.id = b.medicine_id
        WHERE b.qty_remaining > 0 AND b.expiry_date <= CURDATE() + INTERVAL ' . (int) NEAR_EXPIRY_DAYS . ' DAY ORDER BY b.expiry_date')->fetchAll();

    return [
        'date' => new DateTimeImmutable('today'),
        'yesterday' => $yesterday,
        'day_before' => $dayBefore,
        'week' => $week,
        'top' => $top,
        'low' => $low,
        'expired' => array_values(array_filter($batches, fn($b) => expiry_status($b['expiry_date']) === 'expired')),
        'expiring' => array_values(array_filter($batches, fn($b) => expiry_status($b['expiry_date']) === 'near')),
    ];
}

function briefing_filename(array $data): string
{
    return 'daily-briefing-' . $data['date']->format('Y-m-d') . '.pdf';
}

/** Email the briefing to one address. */
function briefing_send(string $email, array $data, string $pdf): bool
{
    $date = $data['date']->format('l, j F Y');
    $message = 'Here is your briefing for ' . $date . '. The full lists are in the attached PDF.';
    $details = implode("\n", [
        'Sales yesterday: ' . money($data['yesterday']['amount']) . ' from ' . $data['yesterday']['n'] . ' sales',
        'Low or out of stock: ' . count($data['low']) . ' medicines',
        'Expired batches on the shelf: ' . count($data['expired']),
        'Batches expiring within ' . NEAR_EXPIRY_DAYS . ' days: ' . count($data['expiring']),
        '',
        'To stop these emails, open My account and turn off the daily briefing.',
    ]);
    return send_app_email($email, 'Daily briefing for ' . $data['date']->format('j F Y') . ' - ' . SITE_NAME,
        app_email_template('Daily briefing', $message, $details), $message . "\n\n" . $details,
        [['name' => briefing_filename($data), 'type' => 'application/pdf', 'data' => $pdf]]);
}

/**
 * Send today's briefing to every subscriber who has not had it yet. $resend sends it again to everyone.
 * Returns ['sent' => .., 'failed' => ..].
 */
function briefing_send_all(PDO $pdo, bool $resend = false): array
{
    $result = ['sent' => 0, 'failed' => 0];
    $today = date('Y-m-d');
    $s = $pdo->prepare("SELECT b.user_id, b.last_sent_on, u.email FROM briefing_subscribers b JOIN users u ON u.id = b.user_id
        WHERE u.status = 'active' AND u.email IS NOT NULL AND u.email <> '' AND (? = 1 OR b.last_sent_on IS NULL OR b.last_sent_on < ?)");
    $s->execute([(int) $resend, $today]);
    $people = $s->fetchAll();
    if (!$people) return $result;

    $data = briefing_data($pdo);
    $pdf = briefing_pdf($data);
    // Mark first, then send: if two copies of the script run at once, only one of them gets each person.
    $claim = $pdo->prepare('UPDATE briefing_subscribers SET last_sent_on = ? WHERE user_id = ? AND (last_sent_on IS NULL OR last_sent_on < ?)');
    $undo = $pdo->prepare('UPDATE briefing_subscribers SET last_sent_on = ? WHERE user_id = ?');
    foreach ($people as $p) {
        $claim->execute([$today, $p['user_id'], $today]);
        if (!$resend && $claim->rowCount() !== 1) continue;
        if (briefing_send($p['email'], $data, $pdf)) {
            $result['sent']++;
        } else {
            $undo->execute([$p['last_sent_on'], $p['user_id']]);   // tried again on the next run
            $result['failed']++;
        }
    }
    return $result;
}
