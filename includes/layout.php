<?php
/**
 * Shared page layout.
 */

/** Start of a signed-in page: side menu, top bar and any saved message. $actions is ready-made HTML shown beside the title. */
function page_header(string $title, string $actions = ''): void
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
    echo '<title>' . e($title) . ' - ' . e(SITE_NAME) . '</title><link rel="stylesheet" href="' . url('assets/style.css') . '?v=8"></head><body>';
    echo '<div class="app"><header class="sidebar"><a class="brand" href="' . url('index.php') . '">&#10010; PharmaCare</a><nav aria-label="Main menu">';
    foreach ($groups as $name => $links) {
        echo '<p>' . $name . '</p>';
        foreach ($links as $file => $label) echo $link($file, $label);
    }
    echo '</nav><div class="user"><strong>' . e($_SESSION['full_name'] ?? '') . '</strong><span>' . (is_admin() ? 'Administrator' : 'Cashier') . '</span>';
    echo $link('auth/account.php', 'My account') . '<a href="' . url('auth/logout.php') . '">Sign out</a></div></header><div class="content">';
    echo '<div class="topbar"><h1>' . e($title) . '</h1><div class="topbar-actions">' . $actions . '</div>' . $notifications . '</div><main>';
    if ($f) echo '<div class="alert ' . e($f['type']) . '" role="status">' . e($f['msg']) . '</div>';
}

/** Notification dropdown shared by the application layout and printable receipt page. */
function notification_bell(): string
{
    $summary = notification_summary(db());
    $today = date('Y-m-d');
    $todaySalesUrl = url('sales/sales.php?from=' . $today . '&to=' . $today);
    // Accounts waiting for approval always count as new: they need a decision, not only a look.
    $unread = notification_unread_counts($summary['alert_items']) + ['waiting' => $summary['waiting']];
    // alert type => [title, how many, names of the most urgent ones, tone]
    $groups = [
        'expired' => ['Expired, remove from shelf', $summary['expired'], $summary['expired_names'], 'danger'],
        'out_of_stock' => ['Out of stock', $summary['out_of_stock'], $summary['out_names'], 'danger'],
        'low_stock' => ['Low stock', $summary['low_stock'], $summary['low_names'], 'warning'],
        'expiring_soon' => ['Expiring within ' . NEAR_EXPIRY_DAYS . ' days', $summary['expiring_soon'], $summary['expiring_names'], 'warning'],
    ];
    if (is_admin()) $groups['waiting'] = ['Accounts waiting for approval', $summary['waiting'], $summary['waiting_names'], 'info'];
    $groups = array_filter($groups, fn($g) => $g[1] > 0);
    $total = array_sum(array_column($groups, 1));
    $new = array_sum(array_intersect_key($unread, $groups));
    $status = $total ? $total . ' need attention' . ($new ? ', ' . $new . ' new' : '') : 'nothing needs attention';

    $html = '<details class="notification-dropdown"><summary class="notification-bell" aria-label="Notifications: ' . $status . '">';
    $html .= '<svg aria-hidden="true" viewBox="0 0 24 24"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>';
    if ($new) $html .= '<span class="notification-count">' . ($new > 99 ? '99+' : $new) . '</span>';
    $html .= '</summary><div class="notification-menu"><div class="notification-head"><h2>Notifications</h2><span>' . ($total ? $status : 'All clear') . '</span></div>';
    foreach ($groups as $type => [$label, $count, $names, $tone]) {
        $more = $count - count($names);
        $class = 'notification-row ' . $tone . ($unread[$type] ? '' : ' seen');
        $row = '<b>' . $count . '</b><span><strong>' . e($label) . '</strong>';
        foreach ($names as $name) $row .= '<small>' . e($name) . '</small>';
        if ($more > 0) $row .= '<small class="notification-more">and ' . $more . ' more</small>';
        $row .= '</span>';
        // Opening a stock or expiry alert also marks it as seen, so it is a small form.
        $html .= $type === 'waiting'
            ? '<a class="' . $class . '" href="' . e(url('auth/users.php')) . '">' . $row . '</a>'
            : '<form class="notification-form" method="post" action="' . e(url('notification_seen.php')) . '">' . csrf_field()
                . '<input type="hidden" name="alert" value="' . $type . '"><button class="' . $class . '" type="submit">' . $row . '</button></form>';
    }
    if (!$groups) $html .= '<p class="notification-empty">Stock and expiry dates are fine. New alerts will appear here.</p>';
    $metrics = [['Items sold today', $summary['items_sold'], $todaySalesUrl], ['Sales today', money($summary['sales']), $todaySalesUrl]];
    if (is_admin()) $metrics[] = ['Profit today', money($summary['profit']), url('reports/reports.php?from=' . $today . '&to=' . $today)];
    $html .= '<div class="notification-summary">';
    foreach ($metrics as [$label, $value, $href]) $html .= '<a href="' . e($href) . '"><span>' . e($label) . '</span><strong>' . e($value) . '</strong></a>';
    return $html . '</div></div></details>';
}

/** End of a signed-in page. $scripts are extra files from assets/, for example ['pos.js']. */
function page_footer(array $scripts = []): void
{
    echo '</main><footer>&copy; ' . date('Y') . ' ' . e(SITE_NAME) . '</footer></div></div><script src="' . url('assets/app.js') . '?v=8"></script>';
    foreach ($scripts as $script) echo '<script src="' . url('assets/' . $script) . '?v=8"></script>';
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
