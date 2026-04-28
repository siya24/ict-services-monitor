<?php
define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key   = trim($_POST['key'] ?? '');
    $value = trim($_POST['value'] ?? '');
    if ($key) {
        $db->execute(
            "INSERT INTO settings (key, value) VALUES (:k, :v)
             ON CONFLICT(key) DO UPDATE SET value = excluded.value",
            [':k' => $key, ':v' => $value]
        );
        $saved = true;
    }
}

$settings = [];
foreach ($db->fetchAll("SELECT key, value FROM settings") as $row) {
    $settings[$row['key']] = $row['value'];
}

$pageTitle  = 'Settings';
$activePage = 'settings';
?>
<?php include __DIR__ . '/layout/header.php'; ?>

<?php if (!empty($saved)): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    Settings saved. <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card bg-dark border-secondary">
      <div class="card-header border-secondary">
        <i class="bi bi-gear me-2 text-primary"></i>Application Settings
      </div>
      <div class="card-body">
        <form method="POST">
          <div class="mb-3">
            <label class="form-label">App Name</label>
            <input type="hidden" name="key" value="app_name">
            <input type="text" class="form-control" name="value"
              value="<?= htmlspecialchars($settings['app_name'] ?? $config['app_name']) ?>">
          </div>
          <button type="submit" class="btn btn-primary">Save</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card bg-dark border-secondary">
      <div class="card-header border-secondary">
        <i class="bi bi-shield-lock me-2 text-warning"></i>Security
      </div>
      <div class="card-body">
        <p class="text-muted small">
          Change the admin password by editing <code>.env</code> and setting
          <code>ADMIN_PASSWORD</code>, then restarting the web server.
        </p>
        <hr class="border-secondary">
        <p class="text-muted small mb-0">
          Current session will expire when browser is closed.
        </p>
      </div>
    </div>
  </div>

  <div class="col-12">
    <div class="card bg-dark border-secondary">
      <div class="card-header border-secondary">
        <i class="bi bi-info-circle me-2 text-info"></i>System Info
      </div>
      <div class="card-body">
        <table class="table table-dark table-sm mb-0">
          <tr><td>PHP Version</td><td><?= phpversion() ?></td></tr>
          <tr><td>Server OS</td><td><?= PHP_OS_FAMILY ?></td></tr>
          <tr><td>Timezone</td><td><?= $config['timezone'] ?></td></tr>
          <tr><td>Database</td><td><?= htmlspecialchars($config['db_path']) ?></td></tr>
          <tr><td>Check Interval</td><td><?= $config['check_interval'] ?>s</td></tr>
          <tr>
            <td>cURL</td>
            <td><?= function_exists('curl_init') ? '<span class="text-success">Available</span>' : '<span class="text-danger">Missing</span>' ?></td>
          </tr>
          <tr>
            <td>PDO SQLite</td>
            <td><?= extension_loaded('pdo_sqlite') ? '<span class="text-success">Available</span>' : '<span class="text-danger">Missing</span>' ?></td>
          </tr>
          <tr>
            <td>PDO MySQL</td>
            <td><?= extension_loaded('pdo_mysql') ? '<span class="text-success">Available</span>' : '<span class="text-warning">Not loaded</span>' ?></td>
          </tr>
        </table>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/layout/footer.php'; ?>
