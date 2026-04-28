<?php
/**
 * API Router — dispatches JSON API requests.
 * Usage:  /api/?action=status
 *         /api/?action=monitors
 *         /api/?action=run_check&id=1
 *         /api/?action=acknowledge&id=1
 *         /api/?action=add_monitor    (POST)
 *         /api/?action=delete_monitor (POST)
 */

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

define('BASE_PATH', dirname(__DIR__));
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';

use ICTMonitor\Core\Database;
use ICTMonitor\Monitors\NetworkMonitor;
use ICTMonitor\Monitors\ServerMonitor;
use ICTMonitor\Monitors\DatabaseMonitor;
use ICTMonitor\Monitors\AntivirusMonitor;
use ICTMonitor\Monitors\VPNMonitor;
use ICTMonitor\Monitors\DeviceMonitor;

session_start();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

// --- Simple session auth guard ---
$publicActions = ['login', 'logout'];
if (!in_array($action, $publicActions, true) && empty($_SESSION['authenticated'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthenticated']);
    exit;
}

try {
    $response = match ($action) {
        'status'         => actionStatus($db),
        'monitors'       => actionMonitors($db),
        'run_check'      => actionRunCheck($db, $logger, $config),
        'run_all'        => actionRunAll($db, $logger, $config),
        'acknowledge'    => actionAcknowledge($db),
        'alerts'         => actionAlerts($db),
        'add_monitor'    => actionAddMonitor($db),
        'update_monitor' => actionUpdateMonitor($db),
        'delete_monitor' => actionDeleteMonitor($db),
        'history'        => actionHistory($db),
        'login'          => actionLogin($config),
        'logout'         => actionLogout(),
        default          => throw new \InvalidArgumentException("Unknown action: {$action}"),
    };
    echo json_encode($response);
} catch (\InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
} catch (\Throwable $e) {
    $logger->error('API error', ['action' => $action, 'msg' => $e->getMessage()]);
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}

// -------------------------------------------------------------------------
// Action handlers
// -------------------------------------------------------------------------

function actionStatus(Database $db): array
{
    $monitors = $db->fetchAll("
        SELECT m.id, m.name, m.type, m.target, m.enabled,
               r.status, r.response_time, r.message, r.checked_at
        FROM monitors m
        LEFT JOIN check_results r ON r.id = (
            SELECT id FROM check_results WHERE monitor_id = m.id ORDER BY checked_at DESC LIMIT 1
        )
        ORDER BY m.type, m.name
    ");

    $summary = ['up' => 0, 'down' => 0, 'warning' => 0, 'unknown' => 0, 'disabled' => 0];
    foreach ($monitors as &$m) {
        if (!$m['enabled']) { $summary['disabled']++; continue; }
        $s = $m['status'] ?? 'unknown';
        $summary[$s] = ($summary[$s] ?? 0) + 1;
    }

    $unacknowledged = $db->fetchOne(
        "SELECT COUNT(*) as cnt FROM alerts WHERE acknowledged = 0"
    )['cnt'] ?? 0;

    return [
        'monitors' => $monitors,
        'summary'  => $summary,
        'alerts'   => (int)$unacknowledged,
    ];
}

function actionMonitors(Database $db): array
{
    return $db->fetchAll("SELECT * FROM monitors ORDER BY type, name");
}

function actionRunCheck(Database $db, $logger, array $config): array
{
    $id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
    if (!$id) throw new \InvalidArgumentException('Monitor ID required');

    $monitor = $db->fetchOne("SELECT * FROM monitors WHERE id = :id", [':id' => $id]);
    if (!$monitor) throw new \InvalidArgumentException("Monitor {$id} not found");

    $checker = resolveChecker($monitor['type'], $db, $logger);
    return $checker->runCheck($monitor);
}

function actionRunAll(Database $db, $logger, array $config): array
{
    $monitors = $db->fetchAll("SELECT * FROM monitors WHERE enabled = 1");
    $results  = [];
    foreach ($monitors as $monitor) {
        try {
            $checker   = resolveChecker($monitor['type'], $db, $logger);
            $results[] = array_merge(['name' => $monitor['name']], $checker->runCheck($monitor));
        } catch (\Throwable $e) {
            $results[] = ['name' => $monitor['name'], 'status' => 'unknown', 'message' => $e->getMessage()];
        }
    }
    return ['results' => $results, 'ran' => count($results)];
}

function actionAcknowledge(Database $db): array
{
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    if (!$id) throw new \InvalidArgumentException('Alert ID required');
    $db->execute(
        "UPDATE alerts SET acknowledged = 1, acknowledged_at = CURRENT_TIMESTAMP WHERE id = :id",
        [':id' => $id]
    );
    return ['acknowledged' => true];
}

function actionAlerts(Database $db): array
{
    $limit = min((int)($_GET['limit'] ?? 50), 200);
    return $db->fetchAll(
        "SELECT a.*, m.name as monitor_name, m.type as monitor_type
         FROM alerts a JOIN monitors m ON m.id = a.monitor_id
         ORDER BY a.created_at DESC LIMIT :lim",
        [':lim' => $limit]
    );
}

function actionAddMonitor(Database $db): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new \InvalidArgumentException('POST required');

    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $name     = trim($data['name'] ?? '');
    $type     = trim($data['type'] ?? '');
    $target   = trim($data['target'] ?? '');
    $config   = json_encode($data['config'] ?? [], JSON_UNESCAPED_SLASHES);
    $interval = (int)($data['check_interval'] ?? 300);
    $enabled  = isset($data['enabled']) ? (int)(bool)$data['enabled'] : 1;

    if (!$name || !$type || !$target) {
        throw new \InvalidArgumentException('name, type, and target are required');
    }

    $allowed = ['network', 'server', 'database', 'antivirus', 'vpn', 'device'];
    if (!in_array($type, $allowed, true)) {
        throw new \InvalidArgumentException("Invalid type. Allowed: " . implode(', ', $allowed));
    }

    $db->execute(
        "INSERT INTO monitors (name, type, target, config, enabled, check_interval)
         VALUES (:name, :type, :target, :config, :enabled, :interval)",
        [':name' => $name, ':type' => $type, ':target' => $target,
         ':config' => $config, ':enabled' => $enabled, ':interval' => $interval]
    );

    return ['created' => true, 'id' => (int)$db->lastInsertId()];
}

function actionUpdateMonitor(Database $db): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new \InvalidArgumentException('POST required');

    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id   = (int)($data['id'] ?? 0);
    if (!$id) throw new \InvalidArgumentException('id required');

    $fields  = [];
    $params  = [':id' => $id];
    $allowed = ['name', 'type', 'target', 'enabled', 'check_interval'];

    foreach ($allowed as $f) {
        if (array_key_exists($f, $data)) {
            $fields[]   = "{$f} = :{$f}";
            $params[":{$f}"] = $data[$f];
        }
    }
    if (array_key_exists('config', $data)) {
        $fields[]        = 'config = :config';
        $params[':config'] = json_encode($data['config'], JSON_UNESCAPED_SLASHES);
    }

    if (empty($fields)) throw new \InvalidArgumentException('Nothing to update');

    $fields[] = 'updated_at = CURRENT_TIMESTAMP';
    $db->execute("UPDATE monitors SET " . implode(', ', $fields) . " WHERE id = :id", $params);

    return ['updated' => true];
}

function actionDeleteMonitor(Database $db): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') throw new \InvalidArgumentException('POST required');

    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $id   = (int)($data['id'] ?? 0);
    if (!$id) throw new \InvalidArgumentException('id required');

    $db->execute("DELETE FROM monitors WHERE id = :id", [':id' => $id]);
    return ['deleted' => true];
}

function actionHistory(Database $db): array
{
    $monitorId = (int)($_GET['monitor_id'] ?? 0);
    $limit     = min((int)($_GET['limit'] ?? 100), 1000);

    if (!$monitorId) throw new \InvalidArgumentException('monitor_id required');

    return $db->fetchAll(
        "SELECT status, response_time, message, checked_at
         FROM check_results WHERE monitor_id = :mid
         ORDER BY checked_at DESC LIMIT :lim",
        [':mid' => $monitorId, ':lim' => $limit]
    );
}

function actionLogin(array $config): array
{
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;
    $pass = $data['password'] ?? '';

    if (hash_equals($config['admin_password'], $pass)) {
        $_SESSION['authenticated'] = true;
        return ['success' => true];
    }

    http_response_code(401);
    return ['success' => false, 'error' => 'Invalid password'];
}

function actionLogout(): array
{
    session_destroy();
    return ['success' => true];
}

function resolveChecker(string $type, Database $db, $logger): object
{
    return match ($type) {
        'network'   => new NetworkMonitor($db, $logger),
        'server'    => new ServerMonitor($db, $logger),
        'database'  => new DatabaseMonitor($db, $logger),
        'antivirus' => new AntivirusMonitor($db, $logger),
        'vpn'       => new VPNMonitor($db, $logger),
        'device'    => new DeviceMonitor($db, $logger),
        default     => throw new \InvalidArgumentException("Unknown monitor type: {$type}"),
    };
}
