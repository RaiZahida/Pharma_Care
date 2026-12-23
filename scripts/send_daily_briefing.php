<?php
/**
 * Emails the daily briefing PDF. Run it every few minutes with cron or Docker:
 * it does nothing before BRIEFING_TIME (config.php) and sends once per person per day.
 * If the computer was off at that time, the briefing goes out on the first run afterwards.
 *
 *   php scripts/send_daily_briefing.php              normal use
 *   php scripts/send_daily_briefing.php --now        send now, even if it is early or already sent (for testing)
 *   php scripts/send_daily_briefing.php --pdf=x.pdf  only save the PDF to a file, send nothing
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config.php';
require __DIR__ . '/../includes/briefing_pdf.php';

$options = getopt('', ['now', 'pdf:']);
$log = fn(string $line) => print(date('Y-m-d H:i:s ') . $line . "\n");

try {
    if (isset($options['pdf'])) {
        if (file_put_contents($options['pdf'], briefing_pdf(briefing_data(db()))) === false) exit(1);
        $log('Saved ' . $options['pdf'] . '.');
        exit;
    }
    $now = isset($options['now']);
    if (!$now && !briefing_is_due()) exit;
    if (!briefing_installed(db())) {
        $log('Run database/upgrade_daily_briefing.sql first.');
        exit(1);
    }
    $result = briefing_send_all(db(), $now);
    if ($result['sent'] || $result['failed']) $log("Daily briefing: {$result['sent']} sent, {$result['failed']} failed.");
    elseif ($now) $log('Nobody has turned the daily briefing on. Do that in My account.');
    exit($result['failed'] ? 1 : 0);
} catch (Throwable $ex) {
    $log('Daily briefing stopped: ' . $ex->getMessage());
    exit(1);
}
