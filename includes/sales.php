<?php
/**
 * Totals, checkout and voiding. A sale and its stock changes are saved together or not at all.
 */

/** Totals for a cart: [['price' => .., 'qty' => ..], ...]. Discount applies to the whole sale. */
function compute_totals(array $items, string $discountType = 'none'): array
{
    $subtotal = 0.0;
    foreach ($items as $it) {
        $subtotal += round((float) $it['price'] * (int) $it['qty'], 2);
    }
    $discount = in_array($discountType, ['senior', 'pwd'], true) ? round($subtotal * DISCOUNT_RATE, 2) : 0.0;
    return ['subtotal' => round($subtotal, 2), 'discount' => $discount, 'total' => round($subtotal - $discount, 2)];
}

function discount_label(string $type): string
{
    return ['senior' => 'Senior Citizen', 'pwd' => 'PWD', 'none' => 'None'][$type] ?? 'None';
}

function or_number(int $saleId): string
{
    return 'OR-' . str_pad((string) $saleId, 6, '0', STR_PAD_LEFT);
}

/**
 * Save a sale. $cart = [medicine_id => qty]. Returns the new sale id.
 * Throws RuntimeException with a friendly message when something is wrong.
 */
function checkout(PDO $pdo, array $cart, string $discountType, float $cash, string $customer, string $rxRef, int $userId): int
{
    if (!$cart) throw new RuntimeException('The cart is empty.');
    if (!in_array($discountType, ['none', 'senior', 'pwd'], true)) $discountType = 'none';
    $pdo->beginTransaction();
    try {
        $lines = [];
        $needsRx = false;
        foreach ($cart as $medId => $qty) {
            $s = $pdo->prepare('SELECT * FROM medicines WHERE id = ? AND is_active = 1');
            $s->execute([(int) $medId]);
            $m = $s->fetch();
            if (!$m) throw new RuntimeException('A medicine in the cart is no longer available.');
            $plan = fefo_allocate($pdo, (int) $medId, (int) $qty);
            if ($plan === null) throw new RuntimeException('Not enough unexpired stock for ' . medicine_label($m) . '.');
            $needsRx = $needsRx || $m['requires_rx'];
            $lines[] = ['m' => $m, 'qty' => (int) $qty, 'plan' => $plan, 'price' => (float) $m['price']];
        }
        if ($needsRx && trim($rxRef) === '') {
            throw new RuntimeException('This sale includes a prescription (Rx) medicine. Enter the prescription reference or doctor name.');
        }
        $t = compute_totals($lines, $discountType);
        if ($discountType !== 'none' && trim($customer) === '') {
            throw new RuntimeException('Enter the customer name and ID for the ' . discount_label($discountType) . ' discount.');
        }
        if ($cash + 0.00001 < $t['total']) throw new RuntimeException('Cash received is less than the amount due (' . money($t['total']) . ').');
        $pdo->prepare('INSERT INTO sales (user_id, customer_name, rx_reference, discount_type, subtotal, discount, total, cash, change_due, sold_at)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())')
            ->execute([$userId, trim($customer), trim($rxRef), $discountType, $t['subtotal'], $t['discount'], $t['total'], $cash, round($cash - $t['total'], 2)]);
        $saleId = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO sale_items (sale_id, medicine_id, batch_id, qty, price, line_total) VALUES (?, ?, ?, ?, ?, ?)');
        $upd = $pdo->prepare('UPDATE batches SET qty_remaining = qty_remaining - ? WHERE id = ? AND qty_remaining >= ?');
        foreach ($lines as $l) {
            foreach ($l['plan'] as $p) {
                $upd->execute([$p['qty'], $p['batch_id'], $p['qty']]);
                if ($upd->rowCount() !== 1) throw new RuntimeException('Stock changed while saving. Please try again.');
                $ins->execute([$saleId, $l['m']['id'], $p['batch_id'], $p['qty'], $l['price'], round($l['price'] * $p['qty'], 2)]);
            }
        }
        $pdo->commit();
        return $saleId;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** Void a completed sale and put every unit back into the batch it came from. */
function void_sale(PDO $pdo, int $saleId, int $userId, string $reason): void
{
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare("SELECT * FROM sales WHERE id = ? FOR UPDATE");
        $s->execute([$saleId]);
        $sale = $s->fetch();
        if (!$sale || $sale['status'] !== 'completed') throw new RuntimeException('Only completed sales can be voided.');
        if (trim($reason) === '') throw new RuntimeException('Please give a reason for voiding this sale.');
        $items = $pdo->prepare('SELECT batch_id, qty FROM sale_items WHERE sale_id = ?');
        $items->execute([$saleId]);
        $upd = $pdo->prepare('UPDATE batches SET qty_remaining = qty_remaining + ? WHERE id = ?');
        foreach ($items->fetchAll() as $it) {
            $upd->execute([$it['qty'], $it['batch_id']]);
        }
        $pdo->prepare("UPDATE sales SET status = 'voided', voided_by = ?, void_reason = ?, voided_at = NOW() WHERE id = ?")
            ->execute([$userId, trim($reason), $saleId]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}
