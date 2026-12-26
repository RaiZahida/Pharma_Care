<?php
require __DIR__ . '/config.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Method not allowed.');
}
verify_csrf();

$targets = [
    'out_of_stock' => 'stock/medicines.php?stock=out',
    'low_stock' => 'stock/medicines.php?stock=low_only',
    'expired' => 'stock/inventory.php?filter=expired',
    'expiring_soon' => 'stock/inventory.php?filter=near',
];
$type = $_POST['alert'] ?? '';
if (!is_string($type) || !array_key_exists($type, $targets)) {
    http_response_code(400);
    exit('Invalid notification alert.');
}

notification_mark_seen(notification_alert_items(db()), $type);
redirect($targets[$type]);
