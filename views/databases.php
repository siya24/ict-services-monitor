<?php
define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';
$pageTitle  = 'Database Monitors';
$activePage = 'databases';
$filterType = 'database';
?>
<?php include __DIR__ . '/layout/header.php'; ?>
<?php include __DIR__ . '/partials/monitor_list.php'; ?>
<script>window.ACTIVE_PAGE='databases'; window.FILTER_TYPE='database';</script>
<?php include __DIR__ . '/layout/footer.php'; ?>
