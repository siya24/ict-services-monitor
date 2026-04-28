<?php

namespace ICTMonitor\Core;

abstract class BaseMonitor
{
    protected Database $db;
    protected Logger $logger;

    public function __construct(Database $db, Logger $logger)
    {
        $this->db     = $db;
        $this->logger = $logger;
    }

    /**
     * Run a check against a monitor record and persist the result.
     */
    public function runCheck(array $monitor): array
    {
        $start  = microtime(true);
        $result = $this->check($monitor);
        $result['response_time'] = round((microtime(true) - $start) * 1000, 2); // ms
        $result['monitor_id']    = $monitor['id'];

        $this->db->execute(
            "INSERT INTO check_results (monitor_id, status, response_time, message, checked_at)
             VALUES (:monitor_id, :status, :response_time, :message, CURRENT_TIMESTAMP)",
            [
                ':monitor_id'    => $monitor['id'],
                ':status'        => $result['status'],
                ':response_time' => $result['response_time'],
                ':message'       => $result['message'] ?? '',
            ]
        );

        // Prune old results (keep last 2880 per monitor — ~10 days at 5min intervals)
        $this->db->execute(
            "DELETE FROM check_results WHERE monitor_id = :id AND id NOT IN (
                SELECT id FROM check_results WHERE monitor_id = :id2
                ORDER BY checked_at DESC LIMIT 2880
             )",
            [':id' => $monitor['id'], ':id2' => $monitor['id']]
        );

        // Generate alert on status change
        $this->handleAlert($monitor, $result);

        $this->logger->info('Check completed', [
            'monitor' => $monitor['name'],
            'status'  => $result['status'],
            'ms'      => $result['response_time'],
        ]);

        return $result;
    }

    abstract protected function check(array $monitor): array;

    protected function pingHost(string $host, int $timeout = 2): bool
    {
        $output = [];
        if (PHP_OS_FAMILY === 'Windows') {
            exec("ping -n 1 -w " . ($timeout * 1000) . " " . escapeshellarg($host) . " 2>&1", $output, $code);
        } else {
            exec("ping -c 1 -W {$timeout} " . escapeshellarg($host) . " 2>&1", $output, $code);
        }
        return $code === 0;
    }

    protected function checkHttpEndpoint(string $url, int $timeout = 10, array $expectedCodes = [200]): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'ICT-Monitor/1.0',
            CURLOPT_NOBODY         => false,
        ]);

        $body    = curl_exec($ch);
        $code    = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error   = curl_error($ch);
        curl_close($ch);

        if ($error) {
            return ['up' => false, 'code' => 0, 'message' => $error];
        }

        return [
            'up'      => in_array($code, $expectedCodes, true),
            'code'    => $code,
            'message' => "HTTP {$code}",
            'body'    => $body,
        ];
    }

    /**
     * Run a PowerShell WMI/CIM check against a remote Windows host.
     * Collects ping, CPU, memory, disk, AV status, and pending updates.
     * Stores structured JSON in the message field so the UI can render rich metrics.
     *
     * Requires wmi_check.ps1 to exist in the cron/ directory and the monitoring
     * server must have WMI/CIM access to the target host.
     */
    protected function wmiCheck(string $host, array $config): array
    {
        // Quick ICMP check first to avoid long CIM timeouts on unreachable hosts
        if (!$this->pingHost($host, 2)) {
            return [
                'status'  => 'down',
                'message' => json_encode(['reachable' => false, 'check_type' => 'wmi']),
            ];
        }

        $script = BASE_PATH . '/cron/wmi_check.ps1';
        if (!file_exists($script)) {
            // Script missing — fall back to ping result
            return [
                'status'  => 'up',
                'message' => json_encode(['reachable' => true, 'check_type' => 'wmi',
                    'wmi_error' => 'wmi_check.ps1 not found']),
            ];
        }

        $cmd    = 'powershell.exe -NoProfile -NonInteractive -ExecutionPolicy Bypass -File '
                . escapeshellarg($script) . ' ' . escapeshellarg($host) . ' 2>&1';
        $output = [];
        exec($cmd, $output);
        $json = implode('', $output);
        $data = @json_decode($json, true);

        if (!is_array($data)) {
            // PowerShell returned garbage — treat host as up but WMI unavailable
            return [
                'status'  => 'up',
                'message' => json_encode(['reachable' => true, 'check_type' => 'wmi',
                    'wmi_error' => 'Could not parse WMI output']),
            ];
        }

        // ── Evaluate thresholds and set status ─────────────────────────────
        $status = 'up';
        $issues = [];
        $suggestions = [];

        $diskWarn  = (int)($config['disk_threshold']   ?? 85);
        $memWarn   = (int)($config['memory_threshold'] ?? 85);
        $cpuWarn   = (int)($config['cpu_threshold']    ?? 90);
        $updateMax = (int)($config['update_threshold'] ?? 10);

        foreach ($data['disks'] ?? [] as $disk) {
            $pct = (float)($disk['used_pct'] ?? 0);
            if ($pct >= $diskWarn) {
                $issues[]      = "Disk {$disk['drive']} is {$pct}% full ({$disk['free_gb']} GB free)";
                $suggestions[] = "Free up space on {$disk['drive']} — consider removing temp files, old logs, or expanding the volume";
                $status = 'warning';
            }
        }

        if (isset($data['memory_used_pct']) && (float)$data['memory_used_pct'] >= $memWarn) {
            $issues[]      = "Memory {$data['memory_used_pct']}% used ({$data['memory_free_gb']} GB free of {$data['memory_total_gb']} GB)";
            $suggestions[] = 'Consider adding RAM or identifying memory-intensive processes';
            if ($status === 'up') $status = 'warning';
        }

        if (isset($data['cpu_pct']) && (float)$data['cpu_pct'] >= $cpuWarn) {
            $issues[]      = "CPU at {$data['cpu_pct']}%";
            $suggestions[] = 'High CPU — check for runaway processes or schedule intensive tasks off-peak';
            if ($status === 'up') $status = 'warning';
        }

        if (isset($data['av_enabled']) && $data['av_enabled'] === false) {
            $issues[]      = 'Antivirus is disabled';
            $suggestions[] = 'Re-enable antivirus immediately — endpoint is unprotected';
            $status = 'warning';
        }

        if (isset($data['av_realtime']) && $data['av_realtime'] === false) {
            $issues[]      = 'Real-time AV protection is off';
            $suggestions[] = 'Enable real-time protection in Windows Defender / AV console';
            if ($status === 'up') $status = 'warning';
        }

        if (isset($data['av_signature_age']) && $data['av_signature_age'] > 7) {
            $days = (int)$data['av_signature_age'];
            $issues[]      = "AV signatures are {$days} day(s) old";
            $suggestions[] = 'Update virus definitions — signatures older than 7 days leave the endpoint exposed';
            if ($status === 'up') $status = 'warning';
        }

        $pending = $data['pending_updates'] ?? -1;
        if ($pending > $updateMax) {
            $issues[]      = "{$pending} pending Windows update(s)";
            $suggestions[] = 'Schedule a maintenance window to apply Windows updates';
            if ($status === 'up') $status = 'warning';
        }

        $data['issues']      = $issues;
        $data['suggestions'] = $suggestions;

        return [
            'status'  => $status,
            'message' => json_encode($data, JSON_UNESCAPED_SLASHES),
        ];
    }

    private function handleAlert(array $monitor, array $result): void
    {
        $last = $this->db->fetchOne(
            "SELECT status FROM check_results
             WHERE monitor_id = :id ORDER BY checked_at DESC LIMIT 1 OFFSET 1",
            [':id' => $monitor['id']]
        );

        $prevStatus = $last['status'] ?? 'unknown';

        if ($result['status'] !== $prevStatus) {
            if ($result['status'] === 'down' || $result['status'] === 'warning') {
                $this->db->execute(
                    "INSERT INTO alerts (monitor_id, status, message) VALUES (:mid, :status, :msg)",
                    [':mid' => $monitor['id'], ':status' => $result['status'], ':msg' => $result['message'] ?? '']
                );
            }
        }
    }
}
