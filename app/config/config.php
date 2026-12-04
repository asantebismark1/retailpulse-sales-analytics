<?php
/**
 * Central application configuration.
 * Edit these values for your deployment.
 */

// Base URL of the app, no trailing slash (e.g. http://localhost/retailpulse-sales-analytics/public)
define('BASE_URL', 'http://localhost/retailpulse-sales-analytics/public');

define('APP_NAME', 'RetailPulse');
define('APP_ROOT', dirname(__DIR__, 2)); // project root, one level above /app
define('STORAGE_PATH', APP_ROOT . '/storage');
define('DEFAULT_CURRENCY_SYMBOL', '₵');

// Decline-alert thresholds (percentage drop that triggers an alert)
define('ALERT_BRANCH_DECLINE_THRESHOLD', 15);
define('ALERT_PRODUCT_DECLINE_THRESHOLD', 20);
define('ALERT_CATEGORY_DECLINE_THRESHOLD', 15);

// Session
ini_set('session.cookie_httponly', 1);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Africa/Accra');
error_reporting(E_ALL & ~E_DEPRECATED);
