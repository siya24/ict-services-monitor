<?php
/**
 * ICT Services Monitor — Main Entry Point
 *
 * Redirects to the dashboard if authenticated, else to login.
 */

define('BASE_PATH', __DIR__);
session_start();

// Run first-time setup if DB doesn't exist
$config = require __DIR__ . '/config/app.php';
if (!file_exists($config['db_path'])) {
    header('Location: /setup.php');
    exit;
}

if (empty($_SESSION['authenticated'])) {
    header('Location: /views/login.php');
    exit;
}

header('Location: /views/dashboard.php');
exit;
