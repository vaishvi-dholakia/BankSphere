<?php
/**
 * BankSphere — Global Application Configuration
 *
 * Centralizes application-wide constants, filesystem paths, and defaults.
 * Keep sensitive database passwords in config/db_credentials.php instead of here.
 */

declare(strict_types=1);

if (!defined('APP_NAME')) {
    define('APP_NAME', 'BankSphere');
}

if (!defined('APP_TAGLINE')) {
    define('APP_TAGLINE', 'Your Money. Your Control.');
}

if (!defined('APP_ENV')) {
    define('APP_ENV', 'development'); // Change to 'production' before deployment
}

// Auto-detect '/banksphere' prefix (XAMPP Alias/Junction) vs root ('php -S ... -t public')

if (!defined('BASE_URL')) {
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');

    $publicPosition = stripos($scriptName, '/public/');

    if ($publicPosition !== false) {
        $basePath = substr($scriptName, 0, $publicPosition);
        define('BASE_URL', $basePath . '/public');
    } else {
        define('BASE_URL', '');
    }
}


if (!defined('CURRENCY_SYMBOL')) {
    define('CURRENCY_SYMBOL', '₹');
}

if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__));
}

if (!defined('PUBLIC_PATH')) {
    define('PUBLIC_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'public');
}

if (!defined('UPLOAD_PATH')) {
    define('UPLOAD_PATH', ROOT_PATH . DIRECTORY_SEPARATOR . 'uploads');
}

date_default_timezone_set('Asia/Kolkata');

if (APP_ENV === 'development') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL);
}
