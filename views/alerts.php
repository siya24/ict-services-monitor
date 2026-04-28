<?php
define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';
$pageTitle  = 'Alerts';
$activePage = 'alerts';
?>
<?php include __DIR__ . '/layout/header.php'; ?>

<div class="card">
  <div class="card-header">
    <i class="bi bi-bell me-2"></i>All Alerts
  </div>
  <div class="card-body p-0">
    <table class="table table-hover mb-0" id="alerts-table">
      <thead>
        <tr>
          <th>Time</th>
          <th>Monitor</th>
          <th>Type</th>
          <th>Status</th>
          <th>Message</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="alerts-tbody"></tbody>
    </table>
  </div>
</div>

<script>window.ACTIVE_PAGE='alerts';</script>
<?php include __DIR__ . '/layout/footer.php'; ?>
