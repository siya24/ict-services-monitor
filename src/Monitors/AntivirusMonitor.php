<?php

namespace ICTMonitor\Monitors;

use ICTMonitor\Core\BaseMonitor;

/**
 * AntivirusMonitor — verifies antivirus solutions are active and up to date.
 *
 * Supported config keys:
 *   type:         "api" | "ping" | "http" (default: ping)
 *   api_key:      string  — API key for AV management console
 *   expected_key: string  — JSON key in response to check (e.g. "status")
 *   expected_val: string  — expected value (e.g. "active")
 *   max_definition_age: int — max hours since last definition update (default: 48)
 */
class AntivirusMonitor extends BaseMonitor
{
    protected function check(array $monitor): array
    {
        $config = json_decode($monitor['config'] ?? '{}', true) ?: [];
        $target = trim($monitor['target']);
        $type   = $config['type'] ?? 'ping';

        return match ($type) {
            'api'   => $this->apiCheck($target, $config),
            'http'  => $this->httpStatusCheck($target, $config),
            default => $this->pingCheck($target, $monitor['name']),
        };
    }

    private function pingCheck(string $host, string $name): array
    {
        $up = $this->pingHost($host);
        return [
            'status'  => $up ? 'up' : 'down',
            'message' => $up
                ? "AV host {$name} ({$host}) is reachable"
                : "AV host {$name} ({$host}) is unreachable — may be offline or AV removed",
        ];
    }

    private function httpStatusCheck(string $url, array $config): array
    {
        $result = $this->checkHttpEndpoint($url, 10, [200, 204]);

        if (!$result['up']) {
            return ['status' => 'down', 'message' => "AV management console unreachable: {$result['message']}"];
        }

        return ['status' => 'up', 'message' => "AV console responding — {$result['message']}"];
    }

    private function apiCheck(string $url, array $config): array
    {
        $apiKey      = $config['api_key'] ?? '';
        $expectedKey = $config['expected_key'] ?? 'status';
        $expectedVal = $config['expected_val'] ?? 'active';
        $maxDefAge   = (int)($config['max_definition_age'] ?? 48);

        $ch = curl_init($url);
        $headers = ['Accept: application/json'];
        if (!empty($apiKey)) {
            $headers[] = 'Authorization: Bearer ' . $apiKey;
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT      => 'ICT-Monitor/1.0',
        ]);

        $body  = curl_exec($ch);
        $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error || $code === 0) {
            return ['status' => 'down', 'message' => "API unreachable: {$error}"];
        }

        if ($code >= 400) {
            return ['status' => 'down', 'message' => "API error HTTP {$code}"];
        }

        $data = @json_decode($body, true);
        if (!is_array($data)) {
            return ['status' => 'warning', 'message' => "API responded but returned non-JSON body"];
        }

        // Check expected status field
        $actualVal = $data[$expectedKey] ?? null;
        if ($actualVal !== null && (string)$actualVal !== $expectedVal) {
            return [
                'status'  => 'warning',
                'message' => "AV status: {$expectedKey}={$actualVal} (expected {$expectedVal})",
            ];
        }

        // Check definition age if available
        $defUpdated = $data['definitions_updated_at'] ?? $data['last_update'] ?? null;
        if ($defUpdated) {
            $ageHours = (time() - strtotime($defUpdated)) / 3600;
            if ($ageHours > $maxDefAge) {
                return [
                    'status'  => 'warning',
                    'message' => "Definitions last updated " . round($ageHours) . "h ago (max: {$maxDefAge}h)",
                ];
            }
        }

        return ['status' => 'up', 'message' => 'Antivirus active and up to date'];
    }
}
