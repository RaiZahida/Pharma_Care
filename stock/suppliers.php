<?php
// Suppliers and medicine categories (administrators only).
require __DIR__ . '/../config.php';
require_admin();
$pdo = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        if (($_POST['action'] ?? '') === 'supplier') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new RuntimeException('Supplier name is required.');
            $pdo->prepare('INSERT INTO suppliers (name, contact_person, phone, address) VALUES (?, ?, ?, ?)')
                ->execute([$name, trim($_POST['contact_person'] ?? ''), trim($_POST['phone'] ?? ''), trim($_POST['address'] ?? '')]);
            flash('Supplier added: ' . $name . '.');
        } elseif (($_POST['action'] ?? '') === 'category') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') throw new RuntimeException('Category name is required.');
            $pdo->prepare('INSERT INTO categories (name) VALUES (?)')->execute([$name]);
            flash('Category added: ' . $name . '.');
        }
    } catch (PDOException $ex) {   // PDOException extends RuntimeException, so catch it first
        if ($ex->errorInfo[1] != 1062) throw $ex;
        flash('That name already exists.', 'error');
    } catch (RuntimeException $ex) {
        flash($ex->getMessage(), 'error');
    }
    redirect('stock/suppliers.php');
}
$sups = $pdo->query('SELECT s.*, COUNT(b.id) AS deliveries, MAX(b.received_at) AS last_delivery FROM suppliers s LEFT JOIN batches b ON b.supplier_id = s.id GROUP BY s.id ORDER BY s.name')->fetchAll();
$cats = $pdo->query('SELECT c.*, COUNT(m.id) AS medicines FROM categories c LEFT JOIN medicines m ON m.category_id = c.id GROUP BY c.id ORDER BY c.name')->fetchAll();
page_header('Suppliers and Categories');
?>
<h1>Suppliers and Categories</h1>
<div class="grid3">
<div>
    <form method="post" class="panel form">
        <h2>Add supplier</h2>
        <?= csrf_field() ?><input type="hidden" name="action" value="supplier">
        <label>Supplier name <input type="text" name="name" required></label>
        <label>Contact person <input type="text" name="contact_person"></label>
        <label>Phone <input type="text" name="phone"></label>
        <label>Address <input type="text" name="address"></label>
        <button class="btn primary">Add Supplier</button>
    </form>
    <form method="post" class="panel form">
        <h2>Add category</h2>
        <?= csrf_field() ?><input type="hidden" name="action" value="category">
        <label>Category name <input type="text" name="name" required></label>
        <button class="btn primary">Add Category</button>
    </form>
</div>
<div>
    <div class="panel">
        <h2>Suppliers</h2>
        <table>
            <tr><th>Name</th><th>Contact</th><th>Phone</th><th>Address</th><th class="num">Deliveries</th><th>Last delivery</th></tr>
            <?php foreach ($sups as $s): ?>
                <tr><td><?= e($s['name']) ?></td><td><?= e($s['contact_person']) ?></td><td><?= e($s['phone']) ?></td><td><?= e($s['address']) ?></td>
                    <td class="num"><?= (int) $s['deliveries'] ?></td><td><?= $s['last_delivery'] ? e(date('M j, Y', strtotime($s['last_delivery']))) : '-' ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
    <div class="panel">
        <h2>Categories</h2>
        <table>
            <tr><th>Category</th><th class="num">Medicines</th></tr>
            <?php foreach ($cats as $c): ?><tr><td><?= e($c['name']) ?></td><td class="num"><?= (int) $c['medicines'] ?></td></tr><?php endforeach; ?>
        </table>
    </div>
</div>
</div>
<?php page_footer();
