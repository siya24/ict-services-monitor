<?php
/**
 * Bootstrap — shared initialization for all API endpoints and views.
 */

// Allow callers (views, cron, api) to define BASE_PATH themselves before requiring this file
defined('BASE_PATH') || define('BASE_PATH', __DIR__);

// PSR-4 autoloader (without Composer vendor — fallback manual loader)
spl_autoload_register(function (string $class): void {
    $prefix = 'ICTMonitor\\';
    $base   = BASE_PATH . '/src/';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    $file     = $base . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});

// If Composer autoloader exists, prefer it
if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
    require BASE_PATH . '/vendor/autoload.php';
}

$config = require BASE_PATH . '/config/app.php';
date_default_timezone_set($config['timezone']);

use ICTMonitor\Core\Database;
use ICTMonitor\Core\Logger;

$db     = Database::getInstance($config['db']);
$logger = new Logger(BASE_PATH . '/storage/logs');

return [$config, $db, $logger];
