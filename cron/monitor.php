<?php
/**
 * Cron Job — Run all enabled monitor checks on a schedule.
 *
 * Schedule (crontab / Windows Task Scheduler):
 *   Every 5 minutes:  * /5 * * * *  php /path/to/ict-services-monitor/cron/monitor.php
 *
 * Windows Task Scheduler:
 *   Program: php
 *   Arguments: C:\path\to\ict-services-monitor\cron\monitor.php
 *   Trigger: Every 5 minutes
 */

define('BASE_PATH', dirname(__DIR__));
[$config, $db, $logger] = require BASE_PATH . '/bootstrap.php';

use ICTMonitor\Monitors\NetworkMonitor;
use ICTMonitor\Monitors\ServerMonitor;
use ICTMonitor\Monitors\DatabaseMonitor;
use ICTMonitor\Monitors\AntivirusMonitor;
use ICTMonitor\Monitors\VPNMonitor;
use ICTMonitor\Monitors\DeviceMonitor;

$checkers = [
    'network'   => new NetworkMonitor($db, $logger),
    'server'    => new ServerMonitor($db, $logger),
    'database'  => new DatabaseMonitor($db, $logger),
    'antivirus' => new AntivirusMonitor($db, $logger),
    'vpn'       => new VPNMonitor($db, $logger),
    'device'    => new DeviceMonitor($db, $logger),
];

$monitors = $db->fetchAll("SELECT * FROM monitors WHERE enabled = 1");
$ran = 0; $failed = 0;

foreach ($monitors as $monitor) {
    // Respect per-monitor check interval
    $lastCheck = $db->fetchOne(
        "SELECT checked_at FROM check_results WHERE monitor_id = :id ORDER BY checked_at DESC LIMIT 1",
        [':id' => $monitor['id']]
    );

    if ($lastCheck) {
        $elapsed = time() - strtotime($lastCheck['checked_at'] . ' UTC');
        $interval = (int)($monitor['check_interval'] ?? $config['check_interval']);
        if ($elapsed < $interval) {
            continue; // Not due yet
        }
    }

    $type = $monitor['type'];
    if (!isset($checkers[$type])) {
        $logger->warning("No checker for type: {$type}", ['monitor' => $monitor['name']]);
        continue;
    }

    try {
        $checkers[$type]->runCheck($monitor);
        $ran++;
    } catch (\Throwable $e) {
        $logger->error("Check failed for {$monitor['name']}: {$e->getMessage()}");
        $failed++;
    }
}

$logger->info("Cron run complete", ['ran' => $ran, 'failed' => $failed, 'total' => count($monitors)]);
echo "Done. Ran: {$ran}, Failed: {$failed}, Total monitors: " . count($monitors) . PHP_EOL;
