<?php
/**
 * Loads every shared function file. config.php includes this once, so pages only need config.php.
 */
require __DIR__ . '/database.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/stock.php';
require __DIR__ . '/sales.php';
require __DIR__ . '/dashboard.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/briefing.php';
require __DIR__ . '/layout.php';
