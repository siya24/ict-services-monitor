<?php
define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';
$pageTitle  = 'Server Monitors';
$activePage = 'servers';
$filterType = 'server';
?>
<?php include __DIR__ . '/layout/header.php'; ?>
<?php include __DIR__ . '/partials/monitor_list.php'; ?>
<script>window.ACTIVE_PAGE='servers'; window.FILTER_TYPE='server';</script>
<?php include __DIR__ . '/layout/footer.php'; ?>
