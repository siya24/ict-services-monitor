<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
session_start();
if (empty($_SESSION['authenticated'])) { header('Location: /views/login.php'); exit; }
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF validation for all POST requests
    if (!\ICTMonitor\Core\Security::validateCsrf()) {
        http_response_code(403);
        exit('Invalid or missing CSRF token.');
    }

    $allowedKeys = ['app_name'];
    $key   = trim($_POST['key'] ?? '');
    $value = trim($_POST['value'] ?? '');
    if ($key && in_array($key, $allowedKeys, true)) {
        $db->upsert('settings', ['skey' => $key, 'value' => $value], 'skey');
        $saved = true;
    }
}

$settings = [];
foreach ($db->fetchAll('SELECT skey, value FROM settings') as $row) {
    $settings[$row['skey']] = $row['value'];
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
    <div class="card">
      <div class="card-header">
        <i class="bi bi-gear me-2"></i>Application Settings
      </div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="_csrf" value="<?= htmlspecialchars($_SESSION['csrf_token'] ?? '') ?>">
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
    <div class="card">
      <div class="card-header">
        <i class="bi bi-shield-lock me-2"></i>Security
      </div>
      <div class="card-body">
        <p class="text-muted small">
          Change the admin password by editing <code>.env</code> and setting
          <code>ADMIN_PASSWORD</code>, then restarting the web server.
        </p>
        <hr>
        <p class="text-muted small mb-0">
          Sessions are valid for 8 hours and expire on browser close.
        </p>
      </div>
    </div>
  </div>

  <div class="col-12">
    <div class="card">
      <div class="card-header">
        <i class="bi bi-info-circle me-2"></i>System Info
      </div>
      <div class="card-body">
        <table class="table table-sm mb-0">
          <tr><td>PHP Version</td><td><?= htmlspecialchars(phpversion()) ?></td></tr>
          <tr><td>Server OS</td><td><?= htmlspecialchars(PHP_OS_FAMILY) ?></td></tr>
          <tr><td>Timezone</td><td><?= htmlspecialchars($config['timezone']) ?></td></tr>
          <tr>
            <td>Database</td>
            <td>
              <?php
                $dbDriver = strtolower((string)($config['db']['driver'] ?? 'mysql'));
                $dbDisplay = $dbDriver === 'sqlite'
                    ? basename((string)($config['db']['path'] ?? 'storage/monitor.db'))
                    : (string)($config['db']['database'] ?? '');
                echo htmlspecialchars($dbDisplay);
              ?>
            </td>
          </tr>
          <tr><td>Check Interval</td><td><?= (int)$config['check_interval'] ?>s</td></tr>
          <tr>
            <td>cURL</td>
            <td><?= function_exists('curl_init') ? '<span class="text-success">Available</span>' : '<span class="text-danger">Missing</span>' ?></td>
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
