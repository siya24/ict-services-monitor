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
