<?php

namespace ICTMonitor\Monitors;

use ICTMonitor\Core\BaseMonitor;

/**
 * DeviceMonitor — tracks whether end-user computers and other devices
 * are present and reachable on the network.
 *
 * Supported config keys:
 *   type:     "ping" | "tcp" | "arp"  (default: ping)
 *   port:     int    — TCP port (e.g. 445 SMB, 3389 RDP, 22 SSH)
 *   mac:      string — MAC address (informational, stored for reference)
 *   location: string — Physical location label
 */
class DeviceMonitor extends BaseMonitor
{
    protected function check(array $monitor): array
    {
        $config = json_decode($monitor['config'] ?? '{}', true) ?: [];
        $target = trim($monitor['target']);
        $type   = $config['type'] ?? 'ping';

        return match ($type) {
            'tcp'  => $this->tcpCheck($target, (int)($config['port'] ?? 445), $monitor['name']),
            'arp'  => $this->arpCheck($target, $monitor['name']),
            'wmi'  => $this->wmiCheck($target, $config),
            default => $this->pingCheck($target, $monitor['name'], $config),
        };
    }

    private function pingCheck(string $host, string $name, array $config): array
    {
        $up = $this->pingHost($host);
        $location = $config['location'] ?? '';
        $label    = $location ? "{$name} @ {$location}" : $name;

        return [
            'status'  => $up ? 'up' : 'down',
            'message' => $up
                ? "Device {$label} ({$host}) — connected to network"
                : "Device {$label} ({$host}) — not reachable (offline or disconnected)",
        ];
    }

    private function tcpCheck(string $host, int $port, string $name): array
    {
        $conn = @fsockopen($host, $port, $errno, $errstr, 3);
        if ($conn) {
            fclose($conn);
            $service = $this->portName($port);
            return [
                'status'  => 'up',
                'message' => "Device {$name} ({$host}) — {$service} port {$port} responding",
            ];
        }

        // Fallback to ping
        $pingUp = $this->pingHost($host);
        if ($pingUp) {
            return [
                'status'  => 'warning',
                'message' => "Device {$name} ({$host}) — online but port {$port} closed",
            ];
        }

        return [
            'status'  => 'down',
            'message' => "Device {$name} ({$host}) — unreachable",
        ];
    }

    private function arpCheck(string $host, string $name): array
    {
        // Try to get ARP entry — works on local subnet
        $output = [];
        if (PHP_OS_FAMILY === 'Windows') {
            exec('arp -a ' . escapeshellarg($host) . ' 2>&1', $output, $code);
        } else {
            exec('arp -n ' . escapeshellarg($host) . ' 2>&1', $output, $code);
        }

        $arpOutput = implode(' ', $output);
        $inArpTable = !str_contains($arpOutput, 'No ARP')
                   && !str_contains($arpOutput, 'no entry')
                   && $code === 0;

        if ($inArpTable) {
            return [
                'status'  => 'up',
                'message' => "Device {$name} ({$host}) — present in ARP table",
            ];
        }

        // Fallback to ping
        $up = $this->pingHost($host);
        return [
            'status'  => $up ? 'up' : 'down',
            'message' => $up
                ? "Device {$name} ({$host}) — reachable via ping"
                : "Device {$name} ({$host}) — not found (offline or not on this subnet)",
        ];
    }

    private function portName(int $port): string
    {
        return match ($port) {
            22   => 'SSH',
            80   => 'HTTP',
            443  => 'HTTPS',
            445  => 'SMB',
            3389 => 'RDP',
            5985 => 'WinRM',
            default => 'TCP',
        };
    }
}
