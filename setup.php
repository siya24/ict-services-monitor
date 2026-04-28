<?php
/**
 * Setup Script — Run once to initialise the database and seed demo monitors.
 *
 * Access via browser:  http://localhost/setup.php
 * Or CLI:              php setup.php
 */

define('BASE_PATH', __DIR__);

[$config, $db, $logger] = require __DIR__ . '/bootstrap.php';

echo PHP_SAPI === 'cli' ? '' : '<pre style="font-family:monospace;padding:2rem;background:#0d1117;color:#c9d1d9;min-height:100vh">';

function step(string $msg): void { echo "[✓] {$msg}\n"; }
function info(string $msg): void { echo "    {$msg}\n"; }

step('Initialising database schema…');
step('Database schema is managed automatically by Migration::run() on boot.');

// Seed demo monitors if table is empty
$count = $db->fetchOne("SELECT COUNT(*) as cnt FROM monitors")['cnt'] ?? 0;
if ($count === 0) {
    step('Seeding demo monitors…');

    $seeds = [
        // Network
        ['name' => 'Google DNS',         'type' => 'network',   'target' => '8.8.8.8',            'config' => ['type' => 'ping']],
        ['name' => 'Internet Gateway',   'type' => 'network',   'target' => '192.168.1.1',         'config' => ['type' => 'ping']],
        ['name' => 'Corporate Website',  'type' => 'network',   'target' => 'https://example.com', 'config' => ['type' => 'http', 'expected_code' => 200]],

        // Servers
        ['name' => 'File Server',        'type' => 'server',    'target' => '192.168.1.10',        'config' => ['type' => 'ping']],
        ['name' => 'Web Server',         'type' => 'server',    'target' => '192.168.1.20',        'config' => ['type' => 'tcp', 'port' => 80]],
        ['name' => 'Mail Server',        'type' => 'server',    'target' => '192.168.1.30',        'config' => ['type' => 'tcp', 'port' => 25]],

        // Databases
        ['name' => 'MySQL Production',   'type' => 'database',  'target' => '192.168.1.50',        'config' => ['driver' => 'mysql', 'port' => 3306, 'username' => 'monitor', 'password' => '']],
        ['name' => 'SQL Server',         'type' => 'database',  'target' => '192.168.1.51',        'config' => ['driver' => 'sqlsrv', 'port' => 1433, 'username' => 'sa', 'password' => '']],

        // Antivirus
        ['name' => 'AV Management Console', 'type' => 'antivirus', 'target' => '192.168.1.60',    'config' => ['type' => 'ping']],
        ['name' => 'Endpoint AV Server',    'type' => 'antivirus', 'target' => '192.168.1.61',    'config' => ['type' => 'ping']],

        // VPN
        ['name' => 'VPN Gateway',        'type' => 'vpn',       'target' => '10.0.0.1',            'config' => ['type' => 'ping']],
        ['name' => 'SSL VPN Portal',     'type' => 'vpn',       'target' => '10.0.0.2',            'config' => ['type' => 'tcp', 'port' => 443]],

        // Devices
        ['name' => 'Reception PC',       'type' => 'device',    'target' => '192.168.1.100',       'config' => ['type' => 'ping', 'location' => 'Reception']],
        ['name' => 'IT Manager Laptop',  'type' => 'device',    'target' => '192.168.1.101',       'config' => ['type' => 'ping', 'location' => 'IT Office']],
        ['name' => 'Finance PC',         'type' => 'device',    'target' => '192.168.1.102',       'config' => ['type' => 'ping', 'location' => 'Finance Dept']],
        ['name' => 'HR Workstation',     'type' => 'device',    'target' => '192.168.1.103',       'config' => ['type' => 'ping', 'location' => 'HR Dept']],
        ['name' => 'Network Printer',    'type' => 'device',    'target' => '192.168.1.200',       'config' => ['type' => 'tcp', 'port' => 9100, 'location' => 'Print Room']],
    ];

    foreach ($seeds as $seed) {
        $db->execute(
            "INSERT INTO monitors (name, type, target, config) VALUES (:name, :type, :target, :config)",
            [
                ':name'   => $seed['name'],
                ':type'   => $seed['type'],
                ':target' => $seed['target'],
                ':config' => json_encode($seed['config']),
            ]
        );
        info("Added: {$seed['name']} ({$seed['type']})");
    }

    step('Demo monitors seeded (' . count($seeds) . ' items).');
} else {
    info("Database already has {$count} monitors — skipping seed.");
}

step('Setup complete!');
echo "\n";
info("Admin password: " . $config['admin_password']);
info("Edit .env to change it.");
echo "\n";

if (PHP_SAPI !== 'cli') {
    echo '</pre>';
    echo '<p style="font-family:sans-serif;padding:1rem;background:#0d1117;color:#58a6ff">';
    echo '<a href="/">→ Go to Dashboard</a></p>';
}
