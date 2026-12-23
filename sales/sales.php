<?php
// Sales list with filters. Administrators can void a sale here.
require __DIR__ . '/../config.php';
require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    require_admin();
    try {
        void_sale($pdo, (int) ($_POST['sale_id'] ?? 0), (int) $_SESSION['user_id'], $_POST['reason'] ?? '');
        flash(or_number((int) $_POST['sale_id']) . ' was voided and its items were returned to stock.');
    } catch (PDOException $ex) {
        flash('The sale could not be voided because of a database error. Please try again.', 'error');
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    }
    redirect('sales/sales.php');
}

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-6 day'));
$to = $_GET['to'] ?? date('Y-m-d');
if (!valid_date($from)) $from = date('Y-m-d', strtotime('-6 day'));
if (!valid_date($to)) $to = date('Y-m-d');
$q = trim($_GET['q'] ?? '');
$where = 'DATE(s.sold_at) BETWEEN ? AND ?';
$params = [$from, $to];
if ($q !== '') {
    $where .= ' AND (s.customer_name LIKE ? OR s.rx_reference LIKE ? OR s.id = ?)';
    array_push($params, "%$q%", "%$q%", (int) preg_replace('/\D/', '', $q));
}
$s = $pdo->prepare("SELECT s.*, u.full_name, (SELECT SUM(qty) FROM sale_items WHERE sale_id = s.id) AS items
    FROM sales s LEFT JOIN users u ON u.id = s.user_id WHERE $where ORDER BY s.sold_at DESC, s.id DESC");
$s->execute($params);
$sales = $s->fetchAll();
$completed = array_filter($sales, fn($r) => $r['status'] === 'completed');

page_header('Sales');
?>
<h1>Sales</h1>
<form method="get" class="search">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="OR number, customer or prescription">
    <label>From <input type="date" name="from" value="<?= e($from) ?>"></label>
    <label>To <input type="date" name="to" value="<?= e($to) ?>"></label>
    <button class="btn primary">Filter</button>
</form>
<p class="muted"><?= count($completed) ?> completed sale(s) totaling <strong><?= money(array_sum(array_column($completed, 'total'))) ?></strong><?= count($sales) > count($completed) ? ', ' . (count($sales) - count($completed)) . ' voided' : '' ?>.</p>
<table>
    <tr><th>OR No.</th><th>Date and time</th><th>Cashier</th><th>Customer / Rx</th><th class="num">Items</th><th>Discount</th><th class="num">Total</th><th>Status</th><th></th></tr>
    <?php foreach ($sales as $r): ?>
        <tr class="<?= $r['status'] === 'voided' ? 'disabled' : '' ?>">
            <td><a href="<?= url('sales/receipt.php') ?>?id=<?= $r['id'] ?>"><?= or_number((int) $r['id']) ?></a></td>
            <td><?= e(date('M j, Y g:i A', strtotime($r['sold_at']))) ?></td>
            <td><?= e($r['full_name']) ?></td>
            <td><?= e($r['customer_name']) ?><?= $r['rx_reference'] !== '' ? '<br><span class="muted small">' . e($r['rx_reference']) . '</span>' : '' ?></td>
            <td class="num"><?= (int) $r['items'] ?></td>
            <td><?= $r['discount_type'] === 'none' ? '' : e(discount_label($r['discount_type'])) ?></td>
            <td class="num"><?= money($r['total']) ?></td>
            <td><span class="badge <?= $r['status'] === 'voided' ? 'expired' : 'ok' ?>"><?= ucfirst($r['status']) ?></span></td>
            <td class="actions"><?php if (is_admin() && $r['status'] === 'completed'): ?>
                <form method="post" class="void" data-or="<?= or_number((int) $r['id']) ?>" data-total="<?= money($r['total']) ?>">
                    <?= csrf_field() ?><input type="hidden" name="sale_id" value="<?= $r['id'] ?>"><input type="hidden" name="reason">
                    <button class="btn small danger">Void</button></form>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$sales): ?><tr><td colspan="9" class="muted">No sales found for this period.</td></tr><?php endif; ?>
</table>
<dialog id="void-dialog" aria-labelledby="void-title">
    <form method="dialog" class="form">
        <h2 id="void-title"></h2>
        <p class="muted">The items go back into stock. This cannot be undone.</p>
        <label>Reason <input type="text" id="void-reason" maxlength="200" required></label>
        <div class="dialog-actions"><button type="button" class="btn" id="void-cancel">Keep sale</button><button class="btn danger">Void sale</button></div>
    </form>
</dialog>
<?php page_footer(['sales.js']);
