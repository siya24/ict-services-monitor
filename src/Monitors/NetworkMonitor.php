<?php

namespace ICTMonitor\Monitors;

use ICTMonitor\Core\BaseMonitor;

/**
 * NetworkMonitor — ping hosts and check HTTP/HTTPS services on the network.
 *
 * Supported config keys (JSON in monitors.config):
 *   type: "ping"  — ICMP ping check (default)
 *   type: "http"  — HTTP/HTTPS availability check
 *   port: int     — TCP port connectivity check
 *   expected_code: int — expected HTTP status code (default 200)
 */
class NetworkMonitor extends BaseMonitor
{
    protected function check(array $monitor): array
    {
        $config = json_decode($monitor['config'] ?? '{}', true) ?: [];
        $target = trim($monitor['target']);
        $checkType = $config['type'] ?? 'ping';

        return match ($checkType) {
            'http'  => $this->httpCheck($target, $config),
            'tcp'   => $this->tcpCheck($target, (int)($config['port'] ?? 80)),
            default => $this->icmpPingCheck($target),
        };
    }

    private function icmpPingCheck(string $host): array
    {
        $reachable = $this->pingHost($host);
        return [
            'status'  => $reachable ? 'up' : 'down',
            'message' => $reachable
                ? "Host {$host} is reachable"
                : "Host {$host} did not respond to ping",
        ];
    }

    private function httpCheck(string $url, array $config): array
    {
        $expectedCode = (int)($config['expected_code'] ?? 200);
        $timeout      = (int)($config['timeout'] ?? 10);
        $result       = $this->checkHttpEndpoint($url, $timeout, [$expectedCode]);

        if ($result['up']) {
            return ['status' => 'up', 'message' => "Service OK — {$result['message']}"];
        }

        if ($result['code'] > 0) {
            return [
                'status'  => 'warning',
                'message' => "Unexpected response: {$result['message']} (expected HTTP {$expectedCode})",
            ];
        }

        return ['status' => 'down', 'message' => "Service unreachable: {$result['message']}"];
    }

    private function tcpCheck(string $host, int $port, int $timeout = 5): array
    {
        $conn = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if ($conn) {
            fclose($conn);
            return ['status' => 'up', 'message' => "TCP {$host}:{$port} open"];
        }
        return ['status' => 'down', 'message' => "TCP {$host}:{$port} refused — {$errstr}"];
    }
}
