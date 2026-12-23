<?php
/**
 * Medicines, batches, expiry dates and first expiry, first out (FEFO).
 */

function medicine_label(array $m): string
{
    $label = $m['generic_name'] . ' ' . $m['strength'] . ' ' . $m['dosage_form'];
    return trim($m['brand_name'] ?? '') !== '' ? $label . ' (' . $m['brand_name'] . ')' : $label;
}

/** Days from today until the expiry date (negative when already expired). */
function days_to_expiry(string $expiry, string $today = 'today'): int
{
    $d = (new DateTimeImmutable($today))->setTime(0, 0)->diff(new DateTimeImmutable($expiry));
    return $d->invert ? -$d->days : $d->days;
}

/** expired, near (within NEAR_EXPIRY_DAYS) or ok. A batch is expired ON its expiry date. */
function expiry_status(string $expiry, string $today = 'today'): string
{
    $days = days_to_expiry($expiry, $today);
    if ($days <= 0) return 'expired';
    if ($days <= NEAR_EXPIRY_DAYS) return 'near';
    return 'ok';
}

/** Medicines with sellable stock (non-expired batches) and expired stock still on the shelf. */
function medicines_with_stock(string $where = '1', array $params = []): array
{
    $sql = "SELECT m.*, c.name AS category,
              COALESCE(SUM(CASE WHEN b.expiry_date > CURDATE() THEN b.qty_remaining END), 0) AS stock,
              COALESCE(SUM(CASE WHEN b.expiry_date <= CURDATE() THEN b.qty_remaining END), 0) AS expired_stock,
              MIN(CASE WHEN b.expiry_date > CURDATE() AND b.qty_remaining > 0 THEN b.expiry_date END) AS next_expiry
            FROM medicines m
            LEFT JOIN categories c ON c.id = m.category_id
            LEFT JOIN batches b ON b.medicine_id = m.id
            WHERE $where
            GROUP BY m.id ORDER BY m.generic_name, m.strength";
    $s = db()->prepare($sql);
    $s->execute($params);
    return $s->fetchAll();
}

function find_medicine(int $id): ?array
{
    $rows = medicines_with_stock('m.id = ?', [$id]);
    return $rows[0] ?? null;
}

/**
 * First Expiry, First Out: take $qty units from the batches that expire soonest.
 * Expired batches are never used. Call inside a transaction: the rows are locked
 * with FOR UPDATE so two cashiers cannot sell the same last box.
 * Returns [['batch_id' => .., 'qty' => ..], ...] or null when there is not enough stock.
 */
function fefo_allocate(PDO $pdo, int $medicineId, int $qty): ?array
{
    if ($qty <= 0) return null;
    $s = $pdo->prepare('SELECT id, qty_remaining FROM batches
        WHERE medicine_id = ? AND qty_remaining > 0 AND expiry_date > CURDATE()
        ORDER BY expiry_date, id FOR UPDATE');
    $s->execute([$medicineId]);
    $plan = [];
    $need = $qty;
    foreach ($s->fetchAll() as $b) {
        $take = min($need, (int) $b['qty_remaining']);
        $plan[] = ['batch_id' => (int) $b['id'], 'qty' => $take];
        $need -= $take;
        if ($need === 0) return $plan;
    }
    return null;
}
