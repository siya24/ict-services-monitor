<?php

namespace ICTMonitor\Monitors;

use ICTMonitor\Core\BaseMonitor;

/**
 * ServerMonitor — checks server availability via HTTP health endpoints or ICMP.
 *
 * Supported config keys:
 *   type: "ping" | "http" | "tcp"
 *   port: int
 *   health_path: string  — HTTP path to check (e.g. "/health", "/status")
 *   cpu_threshold: int   — % threshold to trigger warning (if API returns metrics)
 *   disk_threshold: int
 */
class ServerMonitor extends BaseMonitor
{
    protected function check(array $monitor): array
    {
        $config = json_decode($monitor['config'] ?? '{}', true) ?: [];
        $target = trim($monitor['target']);
        $type   = $config['type'] ?? 'ping';

        return match ($type) {
            'http'  => $this->httpHealthCheck($target, $config),
            'tcp'   => $this->tcpPortCheck($target, (int)($config['port'] ?? 22)),
            'wmi'   => $this->wmiCheck($target, $config),
            default => $this->pingCheck($target),
        };
    }

    private function pingCheck(string $host): array
    {
        $up = $this->pingHost($host);
        return [
            'status'  => $up ? 'up' : 'down',
            'message' => $up ? "Server {$host} is online" : "Server {$host} is unreachable",
        ];
    }

    private function httpHealthCheck(string $host, array $config): array
    {
        $path    = ltrim($config['health_path'] ?? '/health', '/');
        $scheme  = $config['scheme'] ?? 'http';
        $port    = isset($config['port']) ? ':' . $config['port'] : '';
        $url     = "{$scheme}://{$host}{$port}/{$path}";
        $timeout = (int)($config['timeout'] ?? 10);

        $result = $this->checkHttpEndpoint($url, $timeout, [200, 204]);

        if (!$result['up']) {
            // Try ping as fallback
            $pingUp = $this->pingHost($host);
            if ($pingUp) {
                return [
                    'status'  => 'warning',
                    'message' => "Server is pingable but health endpoint failed: {$result['message']}",
                ];
            }
            return ['status' => 'down', 'message' => "Server unreachable: {$result['message']}"];
        }

        // If the response body contains JSON metrics, parse them
        $body    = $result['body'] ?? '';
        $metrics = @json_decode($body, true);
        if (is_array($metrics)) {
            return $this->evaluateMetrics($host, $metrics, $config);
        }

        return ['status' => 'up', 'message' => "Server {$host} health OK — {$result['message']}"];
    }

    private function tcpPortCheck(string $host, int $port, int $timeout = 5): array
    {
        $conn = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if ($conn) {
            fclose($conn);
            return ['status' => 'up', 'message' => "Server {$host} port {$port} open"];
        }
        return ['status' => 'down', 'message' => "Server {$host} port {$port} unreachable — {$errstr}"];
    }

    private function evaluateMetrics(string $host, array $metrics, array $config): array
    {
        $warnings = [];
        $cpuThreshold  = (int)($config['cpu_threshold']  ?? 90);
        $diskThreshold = (int)($config['disk_threshold'] ?? 90);
        $ramThreshold  = (int)($config['ram_threshold']  ?? 90);

        if (isset($metrics['cpu_percent']) && $metrics['cpu_percent'] > $cpuThreshold) {
            $warnings[] = "CPU at {$metrics['cpu_percent']}%";
        }
        if (isset($metrics['disk_percent']) && $metrics['disk_percent'] > $diskThreshold) {
            $warnings[] = "Disk at {$metrics['disk_percent']}%";
        }
        if (isset($metrics['ram_percent']) && $metrics['ram_percent'] > $ramThreshold) {
            $warnings[] = "RAM at {$metrics['ram_percent']}%";
        }

        if (!empty($warnings)) {
            return ['status' => 'warning', 'message' => implode(', ', $warnings)];
        }

        return ['status' => 'up', 'message' => "Server {$host} OK — all metrics within thresholds"];
    }
}
