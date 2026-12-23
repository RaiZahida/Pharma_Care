<?php
// Private settings live in config.local.php, which is not committed to Git.
if (is_file(__DIR__ . '/config.local.php')) {
    require __DIR__ . '/config.local.php';
}

// ---- Database settings (edit for your XAMPP / hosting account) ----
defined('DB_HOST') || define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
defined('DB_NAME') || define('DB_NAME', getenv('DB_NAME') ?: 'pharmacy_db');
defined('DB_USER') || define('DB_USER', getenv('DB_USER') ?: 'root');
defined('DB_PASS') || define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

// Secret used to hash reset-request emails and IPs. Set it in config.local.php or the environment.
defined('APP_SECURITY_KEY') || define('APP_SECURITY_KEY', getenv('APP_SECURITY_KEY') ?: '');

define('SITE_NAME', 'SourceCodester Community Pharmacy');
// Update this URL if the project folder name or hosting address changes.
defined('APP_BASE_URL') || define('APP_BASE_URL', getenv('APP_BASE_URL') ?: 'http://localhost/pharmacy-inventory-system');

// SMTP settings: the defaults suit a local Mailpit; override them in config.local.php or the environment for real email.
defined('SMTP_HOST') || define('SMTP_HOST', getenv('SMTP_HOST') ?: '127.0.0.1');
defined('SMTP_PORT') || define('SMTP_PORT', (int) (getenv('SMTP_PORT') ?: 1025));
defined('SMTP_USERNAME') || define('SMTP_USERNAME', getenv('SMTP_USERNAME') ?: '');
defined('SMTP_PASSWORD') || define('SMTP_PASSWORD', getenv('SMTP_PASSWORD') ?: '');
defined('SMTP_ENCRYPTION') || define('SMTP_ENCRYPTION', getenv('SMTP_ENCRYPTION') ?: 'none');
defined('MAIL_FROM_ADDRESS') || define('MAIL_FROM_ADDRESS', getenv('MAIL_FROM_ADDRESS') ?: 'pharmacy@example.test');
defined('MAIL_FROM_NAME') || define('MAIL_FROM_NAME', SITE_NAME);
define('SITE_ADDRESS', 'Rizal Avenue, Poblacion, Sample City');
define('CURRENCY', 'Rs ');
define('NEAR_EXPIRY_DAYS', 90);     // batches expiring within this many days are flagged
define('BRIEFING_TIME', '09:00');   // daily briefing email, 24-hour clock in the time zone below
define('DISCOUNT_RATE', 0.20);      // Senior Citizen / PWD discount rate
date_default_timezone_set('Asia/Karachi');

require __DIR__ . '/includes/functions.php';
