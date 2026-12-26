<?php
/**
 * Unit tests for the stock and sales rules (FEFO, totals, checkout, void).
 * Uses a separate database so your real data is never touched:
 *   1. Create an empty database named pharmacy_test (same user as config.php).
 *   2. Run: php tests/logic_test.php
 */
putenv('DB_NAME=' . (getenv('TEST_DB_NAME') ?: 'pharmacy_test'));
require __DIR__ . '/../config.php';
$pdo = db();

// Build the tables from database.sql (schema part only, without CREATE DATABASE / USE / sample data).
$sql = file_get_contents(__DIR__ . '/../database/database.sql');
$sql = substr($sql, 0, strpos($sql, '-- ---------------- Sample data'));
$sql = preg_replace('/^(CREATE DATABASE|USE) .*$/m', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
    if (!str_starts_with($stmt, '--') || str_contains($stmt, "\n")) $pdo->exec($stmt);
}

$passed = $failed = 0;
function check(string $name, bool $ok): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n";
}
function throws(callable $fn, string $contains): bool
{
    try { $fn(); return false; } catch (RuntimeException $e) { return str_contains($e->getMessage(), $contains); }
}
function stock(int $batchId): int
{
    return (int) db()->query("SELECT qty_remaining FROM batches WHERE id = $batchId")->fetchColumn();
}

// ---- Fixtures ----
$pdo->exec("INSERT INTO users (id, username, full_name, password_hash, role) VALUES (1, 'admin', 'Admin', 'x', 'admin')");
$pdo->exec("INSERT INTO medicines (id, barcode, generic_name, strength, dosage_form, unit, price, requires_rx) VALUES
    (1, '1001', 'Paracetamol', '500 mg', 'Tablet', 'tab', 4.50, 0),
    (2, '1002', 'Amoxicillin', '500 mg', 'Capsule', 'cap', 8.00, 1)");
// Batch 1 expired yesterday, batch 2 expires TODAY (also expired), batch 3 in 30 days, batch 4 in 400 days, batch 5 in 10 days but empty.
$pdo->exec("INSERT INTO batches (id, medicine_id, batch_no, expiry_date, qty_received, qty_remaining, cost_price, received_at) VALUES
    (1, 1, 'A', CURDATE() - INTERVAL 1 DAY, 50, 50, 3, NOW()),
    (2, 1, 'B', CURDATE(), 20, 20, 3, NOW()),
    (3, 1, 'C', CURDATE() + INTERVAL 30 DAY, 10, 10, 3, NOW()),
    (4, 1, 'D', CURDATE() + INTERVAL 400 DAY, 100, 100, 3, NOW()),
    (5, 1, 'E', CURDATE() + INTERVAL 10 DAY, 10, 0, 3, NOW()),
    (6, 2, 'F', CURDATE() + INTERVAL 200 DAY, 30, 30, 5, NOW())");

// ---- Expiry rules ----
$today = date('Y-m-d');
check('expires today = expired', expiry_status($today) === 'expired');
check('expired yesterday = expired', expiry_status(date('Y-m-d', strtotime('-1 day'))) === 'expired');
check('tomorrow = near expiry', expiry_status(date('Y-m-d', strtotime('+1 day'))) === 'near');
check('exactly 90 days = near expiry', expiry_status(date('Y-m-d', strtotime('+90 day'))) === 'near');
check('91 days = ok', expiry_status(date('Y-m-d', strtotime('+91 day'))) === 'ok');
check('days_to_expiry is negative when expired', days_to_expiry(date('Y-m-d', strtotime('-5 day'))) === -5);

// ---- Totals ----
$t = compute_totals([['price' => 4.50, 'qty' => 10], ['price' => 65.00, 'qty' => 1]]);
check('subtotal 4.50 x 10 + 65.00 = 110.00', $t['subtotal'] == 110.00 && $t['discount'] == 0 && $t['total'] == 110.00);
$t = compute_totals([['price' => 4.50, 'qty' => 10], ['price' => 65.00, 'qty' => 1]], 'senior');
check('senior citizen discount 20% of 110.00 = 22.00', $t['discount'] == 22.00 && $t['total'] == 88.00);
$t = compute_totals([['price' => 7.00, 'qty' => 3]], 'pwd');
check('PWD discount rounds to centavos (21.00 -> 4.20)', $t['discount'] == 4.20 && $t['total'] == 16.80);
check('unknown discount type gives no discount', compute_totals([['price' => 10, 'qty' => 1]], 'vip')['discount'] == 0);

// ---- FEFO allocation ----
$pdo->beginTransaction();
$plan = fefo_allocate($pdo, 1, 5);
check('FEFO skips expired batches and takes the earliest unexpired (C)', $plan === [['batch_id' => 3, 'qty' => 5]]);
$plan = fefo_allocate($pdo, 1, 25);
check('FEFO splits across batches: 10 from C then 15 from D', $plan === [['batch_id' => 3, 'qty' => 10], ['batch_id' => 4, 'qty' => 15]]);
check('FEFO returns null when unexpired stock (110) is not enough', fefo_allocate($pdo, 1, 111) === null);
check('FEFO rejects zero quantity', fefo_allocate($pdo, 1, 0) === null);
$pdo->commit();
check('stock helper shows 110 sellable (expired 70 excluded)', (int) find_medicine(1)['stock'] === 110 && (int) find_medicine(1)['expired_stock'] === 70);

// ---- Checkout ----
$id = checkout($pdo, [1 => 12], 'none', 100, '', '', 1);
check('checkout saves the sale', $id > 0);
check('checkout took 10 from C and 2 from D', stock(3) === 0 && stock(4) === 98);
check('expired batches untouched', stock(1) === 50 && stock(2) === 20);
$sale = $pdo->query("SELECT * FROM sales WHERE id = $id")->fetch();
check('sale total 54.00, change 46.00', $sale['total'] == 54.00 && $sale['change_due'] == 46.00);
check('two sale_items rows (one per batch)', (int) $pdo->query("SELECT COUNT(*) FROM sale_items WHERE sale_id = $id")->fetchColumn() === 2);
check('Rx medicine without prescription is rejected', throws(fn() => checkout($pdo, [2 => 2], 'none', 100, '', '', 1), 'prescription'));
check('rejected sale did not change stock', stock(6) === 30);
check('discount without customer name is rejected', throws(fn() => checkout($pdo, [1 => 2], 'senior', 100, '', '', 1), 'customer name'));
check('cash less than amount due is rejected', throws(fn() => checkout($pdo, [1 => 10], 'none', 44.99, '', '', 1), 'less than'));
check('selling more than unexpired stock is rejected', throws(fn() => checkout($pdo, [1 => 99], 'none', 1000, '', '', 1), 'Not enough'));
check('failed checkout rolled back (D still 98)', stock(4) === 98 && !$pdo->inTransaction());
check('empty cart is rejected', throws(fn() => checkout($pdo, [], 'none', 0, '', '', 1), 'empty'));
$id2 = checkout($pdo, [2 => 10, 1 => 10], 'senior', 200, 'Lourdes Santos (SC ID 012345)', 'Dr. A. Navarro / Rx 1234', 1);
$s2 = $pdo->query("SELECT * FROM sales WHERE id = $id2")->fetch();
check('senior sale with Rx: subtotal 125.00, discount 25.00, total 100.00', $s2['subtotal'] == 125.00 && $s2['discount'] == 25.00 && $s2['total'] == 100.00);
check('Rx stock deducted', stock(6) === 20 && stock(4) === 88);

// ---- Void ----
check('void needs a reason', throws(fn() => void_sale($pdo, $id2, 1, ' '), 'reason'));
void_sale($pdo, $id2, 1, 'Wrong item');
check('void restores every unit to its batch', stock(6) === 30 && stock(4) === 98);
check('voided sale is marked voided', $pdo->query("SELECT status FROM sales WHERE id = $id2")->fetchColumn() === 'voided');
check('a sale cannot be voided twice', throws(fn() => void_sale($pdo, $id2, 1, 'again'), 'Only completed'));

// ---- Database guards ----
try { $pdo->exec('UPDATE batches SET qty_remaining = -1 WHERE id = 4'); $ok = false; } catch (PDOException $e) { $ok = true; }
check('database CHECK blocks negative stock', $ok && stock(4) === 98);
try { $pdo->exec("INSERT INTO batches (medicine_id, batch_no, expiry_date, qty_received, qty_remaining, received_at) VALUES (1, 'D', CURDATE(), 1, 1, NOW())"); $ok = false; } catch (PDOException $e) { $ok = $e->errorInfo[1] == 1062; }
check('same batch number cannot be received twice for one medicine', $ok);

// ---- Helpers ----
check('csv_safe neutralizes =HYPERLINK()', csv_safe('=HYPERLINK("x")') === "'=HYPERLINK(\"x\")");
check('csv_safe leaves normal text', csv_safe('Paracetamol') === 'Paracetamol');
check('or_number pads to 6 digits', or_number(42) === 'OR-000042');

// ---- Notification seen state ----
$_SESSION['user_id'] = 1;
$_SESSION['notification_seen'] = [];
$alertItems = [
    'out_of_stock' => [10, 11],
    'low_stock' => [20],
    'expired' => [30],
    'expiring_soon' => [40],
];
check('notification badge initially counts all current alert items', array_sum(notification_unread_counts($alertItems)) === 5);
notification_mark_seen($alertItems, 'out_of_stock');
check('marking one alert seen removes its item IDs from the unread count', notification_unread_counts($alertItems)['out_of_stock'] === 0);
$alertItems['out_of_stock'][] = 12;
check('a newly added item in a seen alert is unread while the row count grows', notification_unread_counts($alertItems)['out_of_stock'] === 1 && count($alertItems['out_of_stock']) === 3);
$_SESSION['user_id'] = 2;
check('notification seen state is isolated by user', notification_unread_counts($alertItems)['out_of_stock'] === 3);

echo "\n$passed passed, $failed failed\n";
exit($failed ? 1 : 0);
