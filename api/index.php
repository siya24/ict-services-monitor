<?php

declare(strict_types=1);

/**
 * API Router — dispatches JSON API requests.
 */

define('BASE_PATH', dirname(__DIR__));

// ── Autoloader — must be registered before any class reference ────────────
if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
} else {
    spl_autoload_register(function (string $class): void {
        $prefix = 'ICTMonitor\\';
        $base   = BASE_PATH . '/src/';
        if (!str_starts_with($class, $prefix)) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $file     = $base . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
        if (file_exists($file)) {
            require $file;
        }
    });
}

use ICTMonitor\Core\Database;
use ICTMonitor\Core\LdapAuthService;
use ICTMonitor\Core\LdapDiscovery;
use ICTMonitor\Core\Security;
use ICTMonitor\Monitors\NetworkMonitor;
use ICTMonitor\Monitors\ServerMonitor;
use ICTMonitor\Monitors\DatabaseMonitor;
use ICTMonitor\Monitors\AntivirusMonitor;
use ICTMonitor\Monitors\VPNMonitor;
use ICTMonitor\Monitors\DeviceMonitor;

// ── Bootstrap ─────────────────────────────────────────────────────────────
Security::configureSession();
session_start();
Security::sendHeaders();
header('Content-Type: application/json');

[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

// ── Auth guard ────────────────────────────────────────────────────────────
$publicActions = ['login', 'logout'];
if (!in_array($action, $publicActions, true) && empty($_SESSION['authenticated'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthenticated']);
    exit;
}

// ── CSRF guard on state-changing requests ─────────────────────────────────
// Read-only actions are exempt; all POST mutations require a valid CSRF token.
$csrfExempt = ['login', 'status', 'monitors', 'alerts', 'history', 'ad_discover', 'monitor_detail'];
if ($method === 'POST' && !in_array($action, $csrfExempt, true) && !Security::validateCsrf()) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid or missing CSRF token']);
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
        'monitor_detail' => actionMonitorDetail($db),
        'ad_discover'    => actionAdDiscover($config, $db),
        'ad_import'      => actionAdImport($config, $db, $logger),
        'login'          => actionLogin($config, $db, $logger),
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

function actionMonitorDetail(Database $db): array
{
        $id = (int)($_GET['id'] ?? 0);
        if (!$id) throw new \InvalidArgumentException('id required');

        $monitor = $db->fetchOne("SELECT * FROM monitors WHERE id = :id", [':id' => $id]);
        if (!$monitor) throw new \InvalidArgumentException("Monitor {$id} not found");

        // Latest check result
        $latest = $db->fetchOne(
            "SELECT status, response_time, message, checked_at
             FROM check_results WHERE monitor_id = :id ORDER BY checked_at DESC LIMIT 1",
            [':id' => $id]
        );

        // Last 20 check results for mini-history
        $history = $db->fetchAll(
            "SELECT status, response_time, message, checked_at
             FROM check_results WHERE monitor_id = :id ORDER BY checked_at DESC LIMIT 20",
            [':id' => $id]
        );

        // Recent alerts for this monitor
        $alerts = $db->fetchAll(
            "SELECT status, message, created_at, acknowledged
             FROM alerts WHERE monitor_id = :id ORDER BY created_at DESC LIMIT 5",
            [':id' => $id]
        );

        return [
            'monitor' => $monitor,
            'latest'  => $latest,
            'history' => $history,
            'alerts'  => $alerts,
        ];
}

function actionLogin(array $config, Database $db, \ICTMonitor\Core\Logger $logger): array
{
    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $identifier = trim((string)($data['username'] ?? $data['email'] ?? ''));
    $password   = (string)($data['password'] ?? '');

    if ($identifier === '' || $password === '') {
        http_response_code(400);
        return ['success' => false, 'error' => 'Username and password are required'];
    }

    // Rate limiting — throttle by client IP
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $ip = trim(explode(',', $ip)[0]); // Take first IP if behind proxy

    if (Security::isLoginThrottled($db, $ip)) {
        $remaining = Security::lockoutSecondsRemaining($db, $ip);
        $logger->warning('Login throttled', ['ip' => $ip, 'user' => $identifier]);
        http_response_code(429);
        return [
            'success' => false,
            'error'   => "Too many failed attempts. Try again in {$remaining} seconds.",
        ];
    }

    $mode = strtolower(trim($config['auth_mode'] ?? 'hybrid'));
    $authenticated = false;
    $profile       = null;

    // ── LDAP authentication ────────────────────────────────────────────────
    if (in_array($mode, ['ldap', 'hybrid'], true)) {
        $ldap    = new LdapAuthService($config);
        $profile = $ldap->authenticate($identifier, $password);

        if ($profile !== null) {
            // Group / OU authorisation check
            $allowedGroups = array_filter(array_map('trim', explode(',', $config['ldap_allowed_groups'] ?? '')));
            $allowedOus    = array_filter(array_map('trim', explode('|', $config['ldap_allowed_ous']   ?? '')));

            if (!empty($allowedGroups) || !empty($allowedOus)) {
                $userGroups = $profile['groups'] ?? [];
                $userDn     = strtolower($profile['distinguished_name'] ?? '');
                $allowed    = false;

                foreach ($allowedGroups as $group) {
                    if (str_contains($group, 'DC=') || str_contains($group, 'dc=')) {
                        // Full DN comparison
                        foreach ($userGroups as $ug) {
                            if (strcasecmp($ug, $group) === 0) { $allowed = true; break 2; }
                        }
                    } else {
                        // CN-only match
                        foreach ($userGroups as $ug) {
                            if (preg_match('/^CN=' . preg_quote($group, '/') . ',/i', $ug)) {
                                $allowed = true; break 2;
                            }
                        }
                    }
                }

                if (!$allowed) {
                    foreach ($allowedOus as $ou) {
                        if (str_contains($userDn, strtolower($ou))) { $allowed = true; break; }
                    }
                }

                if (!$allowed) {
                    Security::recordLoginAttempt($db, $ip, false);
                    $logger->warning('LDAP user not in allowed group/OU', ['user' => $identifier, 'ip' => $ip]);
                    http_response_code(403);
                    return ['success' => false, 'error' => 'Access denied — account not in an authorised group'];
                }
            }

            $authenticated = true;
        }
    }

    // ── Local admin password fallback ──────────────────────────────────────
    if (!$authenticated && in_array($mode, ['local', 'hybrid'], true)) {
        if (hash_equals($config['admin_password'], $password) && $identifier === 'admin') {
            $authenticated = true;
            $profile = ['name' => 'Administrator', 'username' => 'admin', 'email' => ''];
        }
    }

    if (!$authenticated) {
        Security::recordLoginAttempt($db, $ip, false);
        $logger->warning('Failed login attempt', ['user' => $identifier, 'ip' => $ip]);
        http_response_code(401);
        return ['success' => false, 'error' => 'Invalid credentials'];
    }

    Security::recordLoginAttempt($db, $ip, true);

    // Regenerate session to prevent session fixation
    session_regenerate_id(true);
    Security::rotateCsrf();

    $_SESSION['authenticated'] = true;
    $_SESSION['user_name']     = $profile['name']     ?? $identifier;
    $_SESSION['user_email']    = $profile['email']    ?? '';
    $_SESSION['user_username'] = $profile['username'] ?? $identifier;
    $_SESSION['login_at']      = time();

    $logger->info('Successful login', ['user' => $identifier, 'ip' => $ip]);

    return [
        'success'    => true,
        'csrf_token' => $_SESSION['csrf_token'] ?? '',
        'user'       => ['name' => $_SESSION['user_name'], 'username' => $_SESSION['user_username']],
    ];
}

function actionLogout(): array
{
    session_destroy();
    session_unset();
    return ['success' => true];
}

// ── AD Discovery ──────────────────────────────────────────────────────────

/**
 * Discover computer objects from Active Directory.
 * Marks each as already_monitored=true if a monitor with the same
 * name (case-insensitive) already exists in the database.
 */
function actionAdDiscover(array $config, Database $db): array
{
    $discovery = new LdapDiscovery($config);

    if (!$discovery->isConfigured()) {
        http_response_code(503);
        return ['error' => 'LDAP is not configured. Set LDAP_HOST, LDAP_BASE_DN, LDAP_SERVICE_USER and LDAP_SERVICE_PASSWORD in .env.'];
    }

    $searchBase = trim($_GET['base_dn'] ?? '');
    $limit      = min((int)($_GET['limit'] ?? 2000), 5000);

    $computers = $discovery->discoverComputers($searchBase, $limit);

    // Build a lowercase name → id map of existing monitors for fast lookup
    $existing = [];
    foreach ($db->fetchAll('SELECT id, name, type FROM monitors') as $m) {
        $existing[strtolower($m['name'])] = $m['id'];
    }

    foreach ($computers as &$c) {
        $c['already_monitored'] = isset($existing[strtolower($c['name'])]);
        $c['monitor_id']        = $existing[strtolower($c['name'])] ?? null;
    }
    unset($c);

    $stats = [
        'total'      => count($computers),
        'servers'    => count(array_filter($computers, fn($c) => $c['type'] === 'server')),
        'devices'    => count(array_filter($computers, fn($c) => $c['type'] === 'device')),
        'network'    => count(array_filter($computers, fn($c) => $c['type'] === 'network')),
        'new'        => count(array_filter($computers, fn($c) => !$c['already_monitored'])),
        'monitored'  => count(array_filter($computers, fn($c) => $c['already_monitored'])),
        'disabled'   => count(array_filter($computers, fn($c) => $c['disabled'])),
    ];

    return ['computers' => $computers, 'stats' => $stats];
}

/**
 * Import selected (or all new) computers from AD as monitor records.
 * POST body: { "names": ["PC01","SERVER01",...] }  — import specific computers
 *        or: { "import_all_new": true }            — import every undiscovered computer
 *        or: { "computers": [{...},...] }          — import from a pre-fetched list
 */
function actionAdImport(array $config, Database $db, $logger): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new \InvalidArgumentException('POST required');
    }

    $data = json_decode(file_get_contents('php://input'), true) ?? $_POST;

    $importAll = !empty($data['import_all_new']);
    $names     = array_filter(array_map('trim', (array)($data['names'] ?? [])));

    // If a pre-fetched list was sent, use it directly; otherwise re-query AD.
    $toImport = [];

    if (!empty($data['computers']) && is_array($data['computers'])) {
        // Client sent full computer records — import them as-is (no extra AD query).
        $toImport = $data['computers'];
    } else {
        $discovery = new LdapDiscovery($config);
        if (!$discovery->isConfigured()) {
            http_response_code(503);
            return ['error' => 'LDAP is not configured.'];
        }
        $candidates = $discovery->discoverComputers();

        // Filter candidates to those requested
        if ($importAll) {
            // Already-monitored check via DB
            $existingNames = array_map(
                'strtolower',
                array_column($db->fetchAll('SELECT name FROM monitors'), 'name')
            );
            $toImport = array_filter(
                $candidates,
                fn($c) => !in_array(strtolower($c['name']), $existingNames, true)
            );
        } elseif (!empty($names)) {
            $nameIndex = array_flip(array_map('strtolower', $names));
            $toImport  = array_filter(
                $candidates,
                fn($c) => isset($nameIndex[strtolower($c['name'])])
            );
        } else {
            throw new \InvalidArgumentException('Provide "names", "import_all_new", or "computers".');
        }
    }

    $imported = 0;
    $skipped  = 0;

    foreach ($toImport as $c) {
        $name   = $c['name'];
        $type   = $c['type'];
        $target = $c['target'];

        // Skip disabled AD accounts
        if ($c['disabled'] ?? false) {
            $skipped++;
            continue;
        }

        // Check for an existing monitor with the same name to avoid duplicates
        $exists = $db->fetchOne(
            'SELECT id FROM monitors WHERE name = :name LIMIT 1',
            [':name' => $name]
        );
        if ($exists) {
            $skipped++;
            continue;
        }

        $adMeta = json_encode([
            'source'     => 'ad_discovery',
            'os'         => $c['os']          ?? '',
            'os_version' => $c['os_version']  ?? '',
            'ou'         => $c['ou']          ?? '',
            'fqdn'       => $c['fqdn']        ?? '',
            'last_logon' => $c['last_logon']  ?? null,
        ], JSON_UNESCAPED_SLASHES);

        $interval = $type === 'device' ? 600 : 300; // workstations polled less often

        $db->execute(
            "INSERT INTO monitors (name, type, target, config, enabled, check_interval)
             VALUES (:name, :type, :target, :config, 1, :interval)",
            [
                ':name'     => $name,
                ':type'     => $type,
                ':target'   => $target,
                ':config'   => $adMeta,
                ':interval' => $interval,
            ]
        );
        $imported++;
        $logger->info('AD import', ['name' => $name, 'type' => $type, 'target' => $target]);
    }

    return [
        'imported' => $imported,
        'skipped'  => $skipped,
        'total'    => $imported + $skipped,
    ];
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
