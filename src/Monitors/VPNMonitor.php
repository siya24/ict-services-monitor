<?php

namespace ICTMonitor\Monitors;

use ICTMonitor\Core\BaseMonitor;

/**
 * VPNMonitor — monitors VPN tunnel endpoints and gateways.
 *
 * Supported config keys:
 *   type:           "ping" | "tcp" | "http" | "api"  (default: ping)
 *   port:           int   — TCP port to test (common: 1194 OpenVPN, 443 SSL-VPN, 500/4500 IPsec)
 *   protocol:       string — "udp" | "tcp" (informational; actual check uses TCP probe)
 *   api_url:        string — VPN management API endpoint
 *   api_key:        string
 *   expected_state: string — expected tunnel state from API (e.g. "connected", "up")
 */
class VPNMonitor extends BaseMonitor
{
    protected function check(array $monitor): array
    {
        $config = json_decode($monitor['config'] ?? '{}', true) ?: [];
        $target = trim($monitor['target']);
        $type   = $config['type'] ?? 'ping';

        return match ($type) {
            'tcp'   => $this->tcpCheck($target, (int)($config['port'] ?? 1194), $monitor['name']),
            'http'  => $this->httpCheck($target, $config),
            'api'   => $this->apiCheck($config),
            default => $this->pingCheck($target, $monitor['name']),
        };
    }

    private function pingCheck(string $host, string $name): array
    {
        $up = $this->pingHost($host);
        return [
            'status'  => $up ? 'up' : 'down',
            'message' => $up
                ? "VPN endpoint {$name} ({$host}) is reachable"
                : "VPN endpoint {$name} ({$host}) is unreachable",
        ];
    }

    private function tcpCheck(string $host, int $port, string $name): array
    {
        $conn = @fsockopen($host, $port, $errno, $errstr, 5);
        if ($conn) {
            fclose($conn);
            return [
                'status'  => 'up',
                'message' => "VPN {$name} ({$host}:{$port}) — port open",
            ];
        }
        return [
            'status'  => 'down',
            'message' => "VPN {$name} ({$host}:{$port}) — port unreachable: {$errstr}",
        ];
    }

    private function httpCheck(string $url, array $config): array
    {
        $result = $this->checkHttpEndpoint($url, 10, [200, 204, 302]);
        return [
            'status'  => $result['up'] ? 'up' : 'down',
            'message' => $result['up']
                ? "VPN portal responding — {$result['message']}"
                : "VPN portal unreachable — {$result['message']}",
        ];
    }

    private function apiCheck(array $config): array
    {
        $apiUrl        = $config['api_url'] ?? '';
        $apiKey        = $config['api_key'] ?? '';
        $expectedState = strtolower($config['expected_state'] ?? 'connected');

        if (empty($apiUrl)) {
            return ['status' => 'unknown', 'message' => 'VPN API URL not configured'];
        }

        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => array_filter([
                'Accept: application/json',
                $apiKey ? 'Authorization: Bearer ' . $apiKey : null,
            ]),
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'ICT-Monitor/1.0',
        ]);

        $body  = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || $code === 0) {
            return ['status' => 'down', 'message' => "VPN API unreachable: {$error}"];
        }

        $data = @json_decode($body, true);
        if (!is_array($data)) {
            return ['status' => 'warning', 'message' => "VPN API HTTP {$code} — non-JSON response"];
        }

        $state = strtolower($data['state'] ?? $data['status'] ?? $data['connection_state'] ?? '');
        if ($state === $expectedState) {
            return ['status' => 'up', 'message' => "VPN tunnel state: {$state}"];
        }

        if (empty($state)) {
            return ['status' => 'warning', 'message' => 'VPN API responded but no state field found'];
        }

        return ['status' => 'down', 'message' => "VPN tunnel state: {$state} (expected: {$expectedState})"];
    }
}
