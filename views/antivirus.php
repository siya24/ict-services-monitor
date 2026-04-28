<?php
define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';
$pageTitle  = 'Antivirus Monitors';
$activePage = 'antivirus';
$filterType = 'antivirus';
?>
<?php include __DIR__ . '/layout/header.php'; ?>
<?php include __DIR__ . '/partials/monitor_list.php'; ?>
<script>window.ACTIVE_PAGE='antivirus'; window.FILTER_TYPE='antivirus';</script>
<?php include __DIR__ . '/layout/footer.php'; ?>
