<?php
/**
 * ICT Services Monitor — Main Entry Point
 *
 * Redirects to the dashboard if authenticated, else to login.
 * The database is created and migrated automatically on first boot
 * inside Database::getInstance() - no manual setup step required.
 */

define('BASE_PATH', __DIR__);

// Autoloader needed before session so Security::configureSession() is available
if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(function (string $class): void {
        $prefix = 'ICTMonitor\\';
        $base   = BASE_PATH . '/src/';
        if (!str_starts_with($class, $prefix)) return;
        $file = $base . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
        if (file_exists($file)) require $file;
    });
}

\ICTMonitor\Core\Security::configureSession();
session_start();

if (empty($_SESSION['authenticated'])) {
    header('Location: /views/login.php');
    exit;
}

header('Location: /views/dashboard.php');
exit;
