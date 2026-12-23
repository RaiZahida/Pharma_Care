<?php
/**
 * Shared page layout.
 */

/** Start of a signed-in page: side menu and any saved message. */
function page_header(string $title): void
{
    $f = flash();
    $current = substr($_SERVER['SCRIPT_NAME'], strlen(url()));   // for example sales/pos.php
    if ($current === 'stock/medicine_form.php') $current = 'stock/medicines.php';
    $groups = [
        'Sell' => ['index.php' => 'Dashboard', 'sales/pos.php' => 'Point of Sale', 'sales/sales.php' => 'Sales'],
        'Stock' => ['stock/medicines.php' => 'Medicines', 'stock/inventory.php' => 'Inventory'],
    ];
    if (is_admin()) {
        $groups['Stock']['stock/stock_in.php'] = 'Stock In';
        $groups['Manage'] = ['reports/reports.php' => 'Reports', 'stock/suppliers.php' => 'Suppliers'];
    }
    $link = fn($file, $label) => '<a href="' . url($file) . '"' . ($current === $file ? ' class="active" aria-current="page"' : '') . '>' . $label . '</a>';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' - ' . e(SITE_NAME) . '</title><link rel="stylesheet" href="' . url('assets/style.css') . '?v=5"></head><body>';
    echo '<div class="app"><header class="sidebar"><a class="brand" href="' . url('index.php') . '">&#10010; PharmaCare</a><nav aria-label="Main menu">';
    foreach ($groups as $name => $links) {
        echo '<p>' . $name . '</p>';
        foreach ($links as $file => $label) echo $link($file, $label);
    }
    echo '</nav><div class="user"><strong>' . e($_SESSION['full_name'] ?? '') . '</strong><span>' . (is_admin() ? 'Administrator' : 'Cashier') . '</span>';
    echo $link('auth/account.php', 'My account') . '<a href="' . url('auth/logout.php') . '">Sign out</a></div></header><div><main>';
    if ($f) echo '<div class="alert ' . e($f['type']) . '" role="status">' . e($f['msg']) . '</div>';
}

/** End of a signed-in page. $scripts are extra files from assets/, for example ['pos.js']. */
function page_footer(array $scripts = []): void
{
    echo '</main><footer>&copy; ' . date('Y') . ' ' . e(SITE_NAME) . '</footer></div></div><script src="' . url('assets/app.js') . '?v=5"></script>';
    foreach ($scripts as $script) echo '<script src="' . url('assets/' . $script) . '?v=5"></script>';
    echo '</body></html>';
}

/** Coloured label: Expired, days left, or OK. */
function expiry_badge(string $expiry): string
{
    $st = expiry_status($expiry);
    $days = days_to_expiry($expiry);
    $text = $st === 'expired' ? 'Expired' : ($st === 'near' ? $days . ' day' . ($days === 1 ? '' : 's') . ' left' : 'OK');
    return '<span class="badge ' . $st . '">' . $text . '</span>';
}
