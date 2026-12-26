<?php
// Add or edit a medicine (administrators only).
require __DIR__ . '/../config.php';
require_admin();
$pdo = db();
$id = (int) ($_GET['id'] ?? 0);
$m = ['barcode' => '', 'generic_name' => '', 'brand_name' => '', 'strength' => '', 'dosage_form' => 'Tablet', 'unit' => 'tab',
      'category_id' => '', 'price' => '', 'reorder_level' => 20, 'requires_rx' => 0, 'is_active' => 1];
if ($id) {
    $s = $pdo->prepare('SELECT * FROM medicines WHERE id = ?');
    $s->execute([$id]);
    $m = $s->fetch() ?: exit('Medicine not found.');
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach (['barcode', 'generic_name', 'brand_name', 'strength', 'dosage_form', 'unit'] as $f) $m[$f] = trim($_POST[$f] ?? '');
    $m['category_id'] = (int) ($_POST['category_id'] ?? 0) ?: null;
    $m['price'] = $_POST['price'] ?? '';
    $m['reorder_level'] = (int) ($_POST['reorder_level'] ?? 0);
    $m['requires_rx'] = isset($_POST['requires_rx']) ? 1 : 0;
    $m['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    if (!preg_match('/^[0-9A-Za-z-]{4,40}$/', $m['barcode'])) $errors[] = 'Barcode must be 4 to 40 letters, digits or dashes.';
    if ($m['generic_name'] === '') $errors[] = 'Generic name is required.';
    if ($m['dosage_form'] === '' || $m['unit'] === '') $errors[] = 'Dosage form and unit are required.';
    if (!is_numeric($m['price']) || $m['price'] < 0) $errors[] = 'Enter a valid selling price.';
    if ($m['reorder_level'] < 0) $errors[] = 'Reorder level cannot be negative.';
    if (!$errors) {
        $vals = [$m['barcode'], $m['generic_name'], $m['brand_name'], $m['strength'], $m['dosage_form'], $m['unit'], $m['category_id'],
                 round((float) $m['price'], 2), $m['reorder_level'], $m['requires_rx'], $m['is_active']];
        try {
            if ($id) {
                $vals[] = $id;
                $pdo->prepare('UPDATE medicines SET barcode=?, generic_name=?, brand_name=?, strength=?, dosage_form=?, unit=?, category_id=?, price=?, reorder_level=?, requires_rx=?, is_active=? WHERE id=?')->execute($vals);
            } else {
                $pdo->prepare('INSERT INTO medicines (barcode, generic_name, brand_name, strength, dosage_form, unit, category_id, price, reorder_level, requires_rx, is_active) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute($vals);
            }
            flash('Medicine saved: ' . medicine_label($m) . '.');
            redirect('stock/medicines.php');
        } catch (PDOException $ex) {
            if ($ex->errorInfo[1] != 1062) throw $ex;
            $errors[] = 'Another medicine already uses this barcode.';
        }
    }
}
$cats = $pdo->query('SELECT * FROM categories ORDER BY name')->fetchAll();
page_header($id ? 'Edit Medicine' : 'Add Medicine');
?>
<?php foreach ($errors as $er): ?><div class="alert error"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" class="form">
    <?= csrf_field() ?>
    <div class="grid2">
    <section class="panel">
    <h2>Medicine</h2>
    <div class="row">
        <label>Barcode <input type="text" name="barcode" value="<?= e($m['barcode']) ?>" required></label>
        <label>Category <select name="category_id"><option value="">- None -</option>
            <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (int) $m['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
        </select></label>
    </div>
    <div class="row">
        <label>Generic name <input type="text" name="generic_name" value="<?= e($m['generic_name']) ?>" required></label>
        <label>Brand name (optional) <input type="text" name="brand_name" value="<?= e($m['brand_name']) ?>"></label>
    </div>
    <div class="row">
        <label>Strength <input type="text" name="strength" value="<?= e($m['strength']) ?>" placeholder="500 mg"></label>
        <label>Dosage form <input type="text" name="dosage_form" value="<?= e($m['dosage_form']) ?>" placeholder="Tablet, Capsule, Syrup 60 mL" required></label>
        <label>Selling unit <input type="text" name="unit" value="<?= e($m['unit']) ?>" placeholder="tab, cap, bottle" required></label>
    </div>
    </section>
    <section class="panel">
    <h2>Selling and stock</h2>
    <div class="row">
        <label>Selling price (<?= trim(CURRENCY) ?>) <input type="number" step="0.01" min="0" name="price" value="<?= e($m['price']) ?>" required></label>
        <label>Reorder level <input type="number" min="0" name="reorder_level" value="<?= (int) $m['reorder_level'] ?>"></label>
    </div>
    <p class="muted small">You get a low stock notification when the stock falls to the reorder level.</p>
    <label class="check"><input type="checkbox" name="requires_rx" <?= $m['requires_rx'] ? 'checked' : '' ?>> Prescription required (Rx)</label>
    <label class="check"><input type="checkbox" name="is_active" <?= $m['is_active'] ? 'checked' : '' ?>> Active (can be sold)</label>
    </section>
    </div>
    <button class="btn primary">Save Medicine</button> <a class="btn" href="<?= url('stock/medicines.php') ?>">Cancel</a>
</form>
<?php page_footer();
