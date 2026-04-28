<?php
define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';
$pageTitle  = 'Alerts';
$activePage = 'alerts';
?>
<?php include __DIR__ . '/layout/header.php'; ?>

<div class="card bg-dark border-secondary">
  <div class="card-header border-secondary">
    <i class="bi bi-bell me-2 text-warning"></i>All Alerts
  </div>
  <div class="card-body p-0">
    <table class="table table-dark table-hover mb-0" id="alerts-table">
      <thead class="table-secondary">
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
