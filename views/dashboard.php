<?php
define('BASE_PATH', dirname(__DIR__));
session_start();

if (empty($_SESSION['authenticated'])) {
    header('Location: /views/login.php');
    exit;
}

[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';

$pageTitle  = $config['app_name'];
$activePage = 'dashboard';
?>
<?php include __DIR__ . '/layout/header.php'; ?>

<!-- Summary Cards -->
<div class="row g-3 mb-4" id="summary-cards">
  <?php
  $cards = [
    ['id' => 'card-up',      'label' => 'Online',   'icon' => 'check-circle-fill',        'color' => '#198754', 'key' => 'up'],
    ['id' => 'card-down',    'label' => 'Offline',  'icon' => 'x-circle-fill',            'color' => '#dc3545', 'key' => 'down'],
    ['id' => 'card-warning', 'label' => 'Warning',  'icon' => 'exclamation-triangle-fill','color' => '#e08c00', 'key' => 'warning'],
    ['id' => 'card-unknown', 'label' => 'Unknown',  'icon' => 'question-circle-fill',     'color' => '#6c757d', 'key' => 'unknown'],
    ['id' => 'card-total',   'label' => 'Total',    'icon' => 'grid-fill',                'color' => 'var(--la-burgundy)', 'key' => 'total'],
    ['id' => 'card-alerts',  'label' => 'Alerts',   'icon' => 'bell-fill',                'color' => 'var(--la-blue)',    'key' => 'alerts'],
  ];
  foreach ($cards as $c): ?>
  <div class="col-sm-6 col-xl-2">
    <div class="card stat-card h-100">
      <div class="card-body d-flex align-items-center gap-3">
        <i class="bi bi-<?= $c['icon'] ?> stat-icon" style="color:<?= $c['color'] ?>"></i>
        <div>
          <div class="stat-value" id="<?= $c['id'] ?>">—</div>
          <div class="stat-label"><?= $c['label'] ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="row g-4 mb-4">
  <!-- Response Time Chart -->
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-activity me-2"></i>Response Times — Last 20 checks</span>
        <select class="form-select form-select-sm w-auto" id="chart-monitor-select">
          <option value="">— select monitor —</option>
        </select>
      </div>
      <div class="card-body">
        <canvas id="response-chart" height="90"></canvas>
      </div>
    </div>
  </div>

  <!-- Status breakdown -->
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header">
        <i class="bi bi-pie-chart me-2"></i>Status Breakdown
      </div>
      <div class="card-body d-flex align-items-center justify-content-center">
        <canvas id="donut-chart" style="max-height:220px"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Monitor Status Table -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-list-check me-2"></i>All Monitors</span>
    <div class="d-flex gap-2">
      <button class="btn btn-sm btn-outline-success" id="run-all-btn">
        <i class="bi bi-play-fill me-1"></i>Run All Checks
      </button>
      <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#addMonitorModal">
        <i class="bi bi-plus me-1"></i>Add Monitor
      </button>
    </div>
  </div>
  <div class="card-body p-0">
    <table class="table table-hover mb-0" id="monitors-table">
      <thead>
        <tr>
          <th>Name</th>
          <th>Type</th>
          <th>Target</th>
          <th>Status</th>
          <th>Response</th>
          <th>Last Check</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="monitors-tbody"></tbody>
    </table>
  </div>
</div>

<!-- Recent Alerts -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-bell me-2"></i>Recent Alerts</span>
    <a href="/views/alerts.php" class="btn btn-sm btn-outline-secondary">View All</a>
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

<script>
  window.ACTIVE_PAGE = 'dashboard';
</script>

<?php include __DIR__ . '/layout/footer.php'; ?>
