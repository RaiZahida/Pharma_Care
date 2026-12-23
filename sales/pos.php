<?php
// Point of sale. The cart is kept in the session until the sale is saved.
require __DIR__ . '/../config.php';
require_login();
$pdo = db();
$_SESSION['cart'] ??= [];
$cart = &$_SESSION['cart'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add' || $action === 'barcode') {
        if ($action === 'barcode') {
            $s = $pdo->prepare('SELECT id FROM medicines WHERE barcode = ? AND is_active = 1');
            $s->execute([trim($_POST['barcode'] ?? '')]);
            $id = (int) $s->fetchColumn();
            $qty = 1;
        } else {
            $id = (int) ($_POST['medicine_id'] ?? 0);
            $qty = (int) ($_POST['qty'] ?? 1);
        }
        $m = $id ? find_medicine($id) : null;
        if (!$m || !$m['is_active']) {
            flash('Medicine not found. Check the barcode or search by name.', 'error');
        } elseif ($qty < 1) {
            flash('Quantity must be at least 1.', 'error');
        } elseif (($cart[$id] ?? 0) + $qty > $m['stock']) {
            flash('Only ' . (int) $m['stock'] . ' ' . $m['unit'] . ' of ' . medicine_label($m) . ' in stock (unexpired).', 'error');
        } else {
            $cart[$id] = ($cart[$id] ?? 0) + $qty;
            flash('Added ' . $qty . ' x ' . medicine_label($m) . '.');
        }
        redirect('sales/pos.php' . (isset($_POST['q']) && $_POST['q'] !== '' ? '?q=' . urlencode($_POST['q']) : ''));
    }
    if ($action === 'update') {
        foreach ($_POST['qty'] ?? [] as $id => $qty) {
            $id = (int) $id; $qty = (int) $qty;
            if (!isset($cart[$id])) continue;
            $m = find_medicine($id);
            if ($qty <= 0) unset($cart[$id]);
            elseif ($m && $qty <= $m['stock']) $cart[$id] = $qty;
            else flash('Not enough stock for ' . medicine_label($m) . '. Quantity was not changed.', 'error');
        }
        redirect('sales/pos.php');
    }
    if ($action === 'remove') {
        unset($cart[(int) ($_POST['medicine_id'] ?? 0)]);
        redirect('sales/pos.php');
    }
    if ($action === 'clear') {
        $cart = [];
        redirect('sales/pos.php');
    }
    if ($action === 'checkout') {
        try {
            $saleId = checkout($pdo, $cart, $_POST['discount_type'] ?? 'none', (float) ($_POST['cash'] ?? 0),
                $_POST['customer_name'] ?? '', $_POST['rx_reference'] ?? '', (int) $_SESSION['user_id']);
            $cart = [];
            flash('Sale saved. ' . or_number($saleId) . ' is ready to print.');
            redirect('sales/receipt.php?id=' . $saleId);
        } catch (PDOException $ex) {
            $error = 'The sale could not be saved because of a database error. Please try again.';
        } catch (RuntimeException $ex) {
            $error = $ex->getMessage();
        }
    }
}

$q = trim($_GET['q'] ?? '');
$results = [];
if ($q !== '') {
    $like = '%' . $q . '%';
    $results = medicines_with_stock('m.is_active = 1 AND (m.generic_name LIKE ? OR m.brand_name LIKE ? OR m.barcode = ?)', [$like, $like, $q]);
} else {
    // Before a search, offer the medicines sold most often in the last 30 days.
    $ids = $pdo->query("SELECT si.medicine_id FROM sale_items si JOIN sales s ON s.id = si.sale_id
        WHERE s.status = 'completed' AND s.sold_at >= CURDATE() - INTERVAL 30 DAY
        GROUP BY si.medicine_id ORDER BY COUNT(DISTINCT s.id) DESC, si.medicine_id LIMIT 8")->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $results = medicines_with_stock('m.is_active = 1 AND m.id IN (' . implode(',', array_map('intval', $ids)) . ')');
        $results = array_filter($results, fn($m) => $m['stock'] > 0);
    }
}
$lines = [];
$needsRx = false;
foreach ($cart as $id => $qty) {
    $m = find_medicine((int) $id);
    if (!$m) { unset($cart[$id]); continue; }
    $lines[] = ['m' => $m, 'qty' => $qty, 'price' => $m['price']];
    $needsRx = $needsRx || $m['requires_rx'];
}
$discountType = $_POST['discount_type'] ?? 'none';
$totals = compute_totals($lines, $discountType);

page_header('Point of Sale');
?>
<h1>Point of Sale</h1>
<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
<div class="grid3 pos">
    <div>
        <div class="panel">
            <form method="post" class="search">
                <?= csrf_field() ?><input type="hidden" name="action" value="barcode">
                <label>Barcode <input type="text" name="barcode" class="big" placeholder="Scan or type, then press Enter" autocomplete="off" autofocus></label>
                <button class="btn">Add</button>
            </form>
            <form method="get" class="search" id="find">
                <label>Medicine name <input type="search" name="q" value="<?= e($q) ?>" placeholder="Generic or brand name" autocomplete="off"></label>
                <button class="btn">Search</button>
            </form>
            <div id="results" aria-live="polite">
            <?php if ($q !== '' || $results): ?>
            <h2><?= $q !== '' ? 'Results for "' . e($q) . '"' : 'Often sold' ?></h2>
            <table>
                <tr><th>Medicine</th><th class="num">Price</th><th class="num">Stock</th><th></th></tr>
                <?php foreach ($results as $m): ?>
                    <tr class="<?= $m['stock'] > 0 ? '' : 'disabled' ?>">
                        <td><?= e(medicine_label($m)) ?><?= $m['requires_rx'] ? ' <span class="badge rx">Rx</span>' : '' ?></td>
                        <td class="num"><?= money($m['price']) ?></td>
                        <td class="num"><?= (int) $m['stock'] ?> <?= e($m['unit']) ?></td>
                        <td class="actions"><?php if ($m['stock'] > 0): ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="add"><input type="hidden" name="q" value="<?= e($q) ?>">
                                <input type="hidden" name="medicine_id" value="<?= $m['id'] ?>"><input type="number" name="qty" value="1" min="1" max="<?= (int) $m['stock'] ?>" class="qty" aria-label="Quantity of <?= e(medicine_label($m)) ?>">
                                <button class="btn small primary">Add</button></form>
                        <?php else: ?><span class="muted">Out of stock</span><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$results): ?><tr><td colspan="4" class="muted">No medicine matches "<?= e($q) ?>".</td></tr><?php endif; ?>
            </table>
            <?php else: ?><p class="empty">Scan a barcode or type a medicine name.</p><?php endif; ?>
            </div>
            <p class="muted small">Only unexpired stock can be sold. The batch that expires first is used first.</p>
        </div>
    </div>
    <div>
        <div class="panel">
            <div class="title-row"><h2>Cart</h2><?php if ($lines): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="clear"><button class="btn small danger" onclick="return confirm('Remove every item from the cart?')">Clear cart</button></form><?php endif; ?></div>
            <?php if (!$lines): ?><p class="empty">The cart is empty.<br>Add a medicine to start the sale.</p><?php else: ?>
            <form method="post" id="cart"><?= csrf_field() ?><input type="hidden" name="action" value="update">
            <table>
                <tr><th>Item</th><th class="num">Qty</th><th class="num">Amount</th></tr>
                <?php foreach ($lines as $l): ?>
                    <tr><td><?= e(medicine_label($l['m'])) ?><?= $l['m']['requires_rx'] ? ' <span class="badge rx">Rx</span>' : '' ?><br><span class="muted small"><?= money($l['price']) ?> / <?= e($l['m']['unit']) ?></span> <button type="button" class="link remove" hidden aria-label="Remove <?= e(medicine_label($l['m'])) ?>">Remove</button></td>
                        <td class="num"><span class="stepper"><button type="button" data-step="-1" aria-label="One less">&minus;</button><input type="number" class="qty" aria-label="Quantity" name="qty[<?= $l['m']['id'] ?>]" value="<?= (int) $l['qty'] ?>" min="0" max="<?= (int) $l['m']['stock'] ?>"><button type="button" data-step="1" aria-label="One more">+</button></span></td>
                        <td class="num"><?= money($l['price'] * $l['qty']) ?></td></tr>
                <?php endforeach; ?>
            </table>
            <noscript><button class="btn small">Update quantities</button> <span class="muted small">Set a quantity to 0 to remove the item.</span></noscript>
            </form>
            <form method="post" class="form checkout" data-error="<?= $error ? 1 : 0 ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="checkout">
                <label>Discount
                    <select name="discount_type">
                        <?php foreach (['none' => 'No discount', 'senior' => 'Senior Citizen (' . DISCOUNT_RATE * 100 . '%)', 'pwd' => 'PWD (' . DISCOUNT_RATE * 100 . '%)'] as $k => $v): ?>
                            <option value="<?= $k ?>" <?= $discountType === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                        <?php endforeach; ?>
                    </select></label>
                <label>Customer name and ID no. <span class="muted small disc-note" <?= $discountType === 'none' ? 'hidden' : '' ?>>(required for discounts)</span>
                    <input type="text" name="customer_name" value="<?= e($_POST['customer_name'] ?? '') ?>" placeholder="e.g. Lourdes Santos (SC ID 012345)"></label>
                <?php if ($needsRx): ?>
                <label>Prescription reference <span class="badge rx">Rx required</span>
                    <input type="text" name="rx_reference" value="<?= e($_POST['rx_reference'] ?? '') ?>" placeholder="Doctor name / Rx number" required></label>
                <?php endif; ?>
                <table class="fee" id="totals" data-subtotal="<?= $totals['subtotal'] ?>" data-rate="<?= DISCOUNT_RATE ?>" data-currency="<?= e(CURRENCY) ?>">
                    <tr><td>Subtotal</td><td class="num"><?= money($totals['subtotal']) ?></td></tr>
                    <tr><td>Discount</td><td class="num" id="t-discount"><?= money($totals['discount']) ?></td></tr>
                    <tr class="total"><td>Amount due</td><td class="num" id="t-total"><?= money($totals['total']) ?></td></tr>
                </table>
                <label>Cash received <input type="number" name="cash" step="0.01" min="0" value="<?= e($_POST['cash'] ?? '') ?>" inputmode="decimal" required></label>
                <div class="quick" id="quick"></div>
                <div class="change" id="change" aria-live="polite" hidden><span></span><span></span></div>
                <button class="btn success full">Complete sale</button>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php page_footer(['pos.js']);
