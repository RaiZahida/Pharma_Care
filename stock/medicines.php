<?php
// Medicine list with search, category and stock filters.
require __DIR__ . '/../config.php';
require_login();
$q = trim($_GET['q'] ?? '');
$cat = (int) ($_GET['category'] ?? 0);
$where = '1';
$params = [];
if ($q !== '') {
    $where .= ' AND (m.generic_name LIKE ? OR m.brand_name LIKE ? OR m.barcode = ?)';
    array_push($params, "%$q%", "%$q%", $q);
}
if ($cat) {
    $where .= ' AND m.category_id = ?';
    $params[] = $cat;
}
$meds = medicines_with_stock($where, $params);
$stock = $_GET['stock'] ?? '';
if ($stock === 'low') $meds = array_filter($meds, fn($m) => $m['is_active'] && $m['stock'] <= $m['reorder_level']);
if ($stock === 'low_only') $meds = array_filter($meds, fn($m) => $m['is_active'] && $m['stock'] > 0 && $m['stock'] <= $m['reorder_level']);
if ($stock === 'out') $meds = array_filter($meds, fn($m) => $m['is_active'] && $m['stock'] == 0);
$cats = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();
page_header('Medicines');
?>
<div class="title-row"><h1>Medicines</h1><?php if (is_admin()): ?><a class="btn primary" href="<?= url('stock/medicine_form.php') ?>">Add medicine</a><?php endif; ?></div>
<form method="get" class="search">
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search generic name, brand or barcode">
    <select name="category" aria-label="Category"><option value="0">All categories</option>
        <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select>
    <select name="stock" aria-label="Stock level"><option value="">Any stock level</option><option value="low" <?= $stock === 'low' ? 'selected' : '' ?>>Low or out of stock</option><option value="low_only" <?= $stock === 'low_only' ? 'selected' : '' ?>>Low stock</option><option value="out" <?= $stock === 'out' ? 'selected' : '' ?>>Out of stock</option></select>
    <button class="btn primary">Search</button>
    <?php if ($q !== '' || $cat || $stock !== ''): ?><a href="<?= url('stock/medicines.php') ?>">Clear filters</a><?php endif; ?>
</form>
<table>
    <tr><th>Barcode</th><th>Medicine</th><th>Category</th><th class="num">Price</th><th class="num">Stock</th><th>Next expiry</th><th>Status</th><?php if (is_admin()): ?><th></th><?php endif; ?></tr>
    <?php foreach ($meds as $m): ?>
        <tr class="<?= $m['is_active'] ? '' : 'disabled' ?>">
            <td class="small"><?= e($m['barcode']) ?></td>
            <td><?= e(medicine_label($m)) ?><?= $m['requires_rx'] ? ' <span class="badge rx">Rx</span>' : '' ?></td>
            <td><?= e($m['category']) ?></td>
            <td class="num"><?= money($m['price']) ?> / <?= e($m['unit']) ?></td>
            <td class="num"><?= (int) $m['stock'] ?><?= $m['expired_stock'] > 0 ? '<br><span class="small red">+' . (int) $m['expired_stock'] . ' expired</span>' : '' ?></td>
            <td><?= $m['next_expiry'] ? e(date('M j, Y', strtotime($m['next_expiry']))) . ' ' . expiry_badge($m['next_expiry']) : '<span class="muted">-</span>' ?></td>
            <td><?php if (!$m['is_active']): ?><span class="badge inactive">Inactive</span>
                <?php elseif ($m['stock'] == 0): ?><span class="badge expired">Out of stock</span>
                <?php elseif ($m['stock'] <= $m['reorder_level']): ?><span class="badge near">Low stock</span>
                <?php else: ?><span class="badge ok">In stock</span><?php endif; ?></td>
            <?php if (is_admin()): ?><td class="actions"><a class="btn small" href="<?= url('stock/medicine_form.php') ?>?id=<?= $m['id'] ?>">Edit</a> <a class="btn small" href="<?= url('stock/stock_in.php') ?>?medicine_id=<?= $m['id'] ?>">Stock In</a></td><?php endif; ?>
        </tr>
    <?php endforeach; ?>
    <?php if (!$meds): ?><tr><td colspan="8" class="muted">No medicines match these filters.</td></tr><?php endif; ?>
</table>
<?php page_footer();
