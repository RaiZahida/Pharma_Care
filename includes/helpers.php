<?php
/**
 * Small helpers used on every page: output, links, messages and dates.
 */

/** Escape text for HTML. Use it on every value that is printed. */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function money($amount): string
{
    return CURRENCY . number_format((float) $amount, 2);
}

/** Address of a page or asset, wherever the project folder is installed. $path starts at the project root. */
function url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $root = str_replace('\\', '/', dirname(__DIR__));
        $file = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $page = substr($file, strlen($root));   // for example /sales/pos.php
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $base = str_starts_with($file, $root . '/') && str_ends_with($script, $page) ? substr($script, 0, -strlen($page)) : '';
    }
    return $base . '/' . $path;
}

/** Go to another page of the app. $path starts at the project root. */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/** Save a message for the next page, or read and clear the saved one when called without a message. */
function flash(?string $message = null, string $type = 'success')
{
    if ($message !== null) {
        $_SESSION['flash'] = ['msg' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/** True for a real calendar date written as YYYY-MM-DD. */
function valid_date(string $value): bool
{
    $d = DateTime::createFromFormat('!Y-m-d', $value);
    return $d && $d->format('Y-m-d') === $value;
}

/** Keep CSV cells that start with = + - @ from running as spreadsheet formulas. */
function csv_safe($value): string
{
    $value = (string) $value;
    return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
}
