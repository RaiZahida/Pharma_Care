<?php
/**
 * Shared page layout.
 */

/** Start of a signed-in page: side menu and any saved message. */
function page_header(string $title): void
{
    $f = flash();
    $notifications = notification_bell();
    $current = substr($_SERVER['SCRIPT_NAME'], strlen(url()));   // for example sales/pos.php
    if ($current === 'stock/medicine_form.php') $current = 'stock/medicines.php';
    $groups = [
        'Sell' => ['index.php' => 'Dashboard', 'sales/pos.php' => 'Point of Sale', 'sales/sales.php' => 'Sales'],
        'Stock' => ['stock/medicines.php' => 'Medicines', 'stock/inventory.php' => 'Inventory'],
    ];
    if (is_admin()) {
        $groups['Stock']['stock/stock_in.php'] = 'Stock In';
        $groups['Manage'] = ['reports/reports.php' => 'Reports', 'stock/suppliers.php' => 'Suppliers'];
        $waiting = (int) db()->query("SELECT COUNT(*) FROM users WHERE status = 'pending'")->fetchColumn();
        $groups['Manage']['auth/users.php'] = 'Users' . ($waiting ? ' (' . $waiting . ' waiting)' : '');
    }
    $link = fn($file, $label) => '<a href="' . url($file) . '"' . ($current === $file ? ' class="active" aria-current="page"' : '') . '>' . $label . '</a>';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' - ' . e(SITE_NAME) . '</title><link rel="stylesheet" href="' . url('assets/style.css') . '?v=6"></head><body>';
    echo '<div class="app"><header class="sidebar"><a class="brand" href="' . url('index.php') . '">&#10010; PharmaCare</a><nav aria-label="Main menu">';
    foreach ($groups as $name => $links) {
        echo '<p>' . $name . '</p>';
        foreach ($links as $file => $label) echo $link($file, $label);
    }
    echo '</nav><div class="user"><strong>' . e($_SESSION['full_name'] ?? '') . '</strong><span>' . (is_admin() ? 'Administrator' : 'Cashier') . '</span>';
    echo $link('auth/account.php', 'My account') . '<a href="' . url('auth/logout.php') . '">Sign out</a></div></header><div><main>';
    echo '<div class="page-tools">' . $notifications . '</div>';
    if ($f) echo '<div class="alert ' . e($f['type']) . '" role="status">' . e($f['msg']) . '</div>';
}

/** Notification dropdown shared by the application layout and printable receipt page. */
function notification_bell(): string
{
    $summary = notification_summary(db());
    $alerts = $summary['out_of_stock'] + $summary['low_stock'] + $summary['expired'] + $summary['expiring_soon'];
    $today = date('Y-m-d');
    $todaySalesUrl = url('sales/sales.php?from=' . $today . '&to=' . $today);
    $rows = [
        ['Out of stock', 'No sellable stock remaining', $summary['out_of_stock'], 'danger', url('stock/medicines.php?stock=out')],
        ['Low stock', 'At or below the reorder level', $summary['low_stock'], 'warning', url('stock/medicines.php?stock=low_only')],
        ['Expired', 'Expired batches still on the shelf', $summary['expired'], 'danger', url('stock/inventory.php?filter=expired')],
        ['Expiring soon', 'Batches nearing their expiry date', $summary['expiring_soon'], 'warning', url('stock/inventory.php?filter=near')],
    ];

    $html = '<details class="notification-dropdown"><summary class="notification-bell" aria-label="Notifications, ' . $alerts . ' alerts">';
    $html .= '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>';
    if ($alerts > 0) $html .= '<span class="notification-count">' . $alerts . '</span>';
    $html .= '</summary><div class="notification-menu"><h2>Notifications</h2><div class="notification-alerts">';
    foreach ($rows as [$label, $subtitle, $value, $tone, $href]) {
        $html .= '<a class="notification-row" href="' . e($href) . '">';
        $html .= '<svg class="notification-icon ' . $tone . '" aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 7v6m0 4h.01"/></svg>';
        $html .= '<span class="notification-copy"><strong>' . e($label) . '</strong><small>' . e($subtitle) . '</small></span>';
        $html .= '<b class="notification-value">' . e($value) . '</b></a>';
    }
    $html .= '</div><section class="notification-summary"><h3>Today\'s summary</h3><div class="notification-summary-grid">';
    $summaryRows = [
        ['Items sold', $summary['items_sold'], $todaySalesUrl],
        ['Sales', money($summary['sales']), $todaySalesUrl],
    ];
    if (is_admin()) {
        $summaryRows[] = ['Profit', money($summary['profit']), url('reports/reports.php?from=' . $today . '&to=' . $today)];
    }
    foreach ($summaryRows as [$label, $value, $href]) {
        $html .= '<a class="notification-metric" href="' . e($href) . '"><span>' . e($label) . '</span><strong>' . e($value) . '</strong></a>';
    }
    return $html . '</div></section></div></details>';
}

/** End of a signed-in page. $scripts are extra files from assets/, for example ['pos.js']. */
function page_footer(array $scripts = []): void
{
    echo '</main><footer>&copy; ' . date('Y') . ' ' . e(SITE_NAME) . '</footer></div></div><script src="' . url('assets/app.js') . '?v=6"></script>';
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
