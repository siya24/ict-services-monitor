<?php

declare(strict_types=1);

namespace ICTMonitor\Core;

/**
 * LdapDiscovery — queries Active Directory for computer objects and
 * normalises them into monitor-ready records.
 *
 * Works with the same LDAP service-account credentials used for authentication.
 * Requires the ldap PHP extension and a service account with read access to the
 * computer objects in the target OU/domain.
 */
final class LdapDiscovery
{
    public function __construct(private readonly array $config)
    {
    }

    /**
     * Returns true when the minimum LDAP settings are present.
     */
    public function isConfigured(): bool
    {
        return trim($this->config['ldap_host']             ?? '') !== ''
            && trim($this->config['ldap_base_dn']          ?? '') !== ''
            && trim($this->config['ldap_service_user']     ?? '') !== ''
            && trim($this->config['ldap_service_password'] ?? '') !== '';
    }

    /**
     * Query Active Directory and return all computer objects as normalised records.
     *
     * @param string $searchBase  Override the base DN (e.g. to restrict to an OU).
     *                            Falls back to ldap_base_dn from config.
     * @param int    $limit       Maximum number of objects to retrieve (default 2000).
     *
     * @return list<array{
     *   name:string, fqdn:string, target:string, type:string,
     *   os:string, os_version:string, ou:string, dn:string,
     *   description:string, last_logon:string|null
     * }>
     * @throws \RuntimeException on connection / bind / search errors
     */
    public function discoverComputers(string $searchBase = '', int $limit = 2000): array
    {
        if (!function_exists('ldap_connect')) {
            throw new \RuntimeException('The ldap PHP extension is not loaded.');
        }

        $host   = trim($this->config['ldap_host']             ?? '');
        $port   = (int)($this->config['ldap_port']             ?? 389);
        $baseDn = $searchBase !== '' ? $searchBase
                : trim($this->config['ldap_base_dn']           ?? '');
        $user   = trim($this->config['ldap_service_user']      ?? '');
        $pass   = trim($this->config['ldap_service_password']  ?? '');
        $useTls = (bool)($this->config['ldap_use_tls']         ?? false);

        if ($host === '' || $baseDn === '' || $user === '' || $pass === '') {
            throw new \RuntimeException(
                'LDAP service account not fully configured. '
                . 'Set LDAP_HOST, LDAP_BASE_DN, LDAP_SERVICE_USER, LDAP_SERVICE_PASSWORD.'
            );
        }

        $conn = @ldap_connect($host, $port);
        if ($conn === false) {
            throw new \RuntimeException("Cannot connect to LDAP server: {$host}:{$port}");
        }

        @ldap_set_option($conn, LDAP_OPT_PROTOCOL_VERSION, 3);
        @ldap_set_option($conn, LDAP_OPT_REFERRALS, 0);
        @ldap_set_option($conn, LDAP_OPT_TIMELIMIT, 30);

        if ($useTls) {
            @ldap_start_tls($conn);
        }

        if (!@ldap_bind($conn, $user, $pass)) {
            @ldap_unbind($conn);
            throw new \RuntimeException(
                'LDAP service-account bind failed. '
                . 'Verify LDAP_SERVICE_USER and LDAP_SERVICE_PASSWORD.'
            );
        }

        $filter = '(&(objectCategory=computer)(objectClass=computer))';
        $attrs  = [
            'cn', 'dNSHostName', 'operatingSystem', 'operatingSystemVersion',
            'distinguishedName', 'description', 'lastLogonTimestamp', 'whenCreated',
            'userAccountControl',
        ];

        $search = @ldap_search($conn, $baseDn, $filter, $attrs, 0, $limit);
        if ($search === false) {
            $err = ldap_error($conn);
            @ldap_unbind($conn);
            throw new \RuntimeException("LDAP computer search failed: {$err}");
        }

        $entries = @ldap_get_entries($conn, $search);
        @ldap_unbind($conn);

        if (!is_array($entries)) {
            return [];
        }

        $computers = [];
        $count     = (int)($entries['count'] ?? 0);
        for ($i = 0; $i < $count; $i++) {
            $computers[] = $this->normalizeEntry($entries[$i]);
        }

        // Sort: servers first, then alphabetically by name within each type.
        usort($computers, static fn($a, $b) =>
            strcmp($a['type'] === 'server' ? '0' : '1', $b['type'] === 'server' ? '0' : '1')
            ?: strcasecmp($a['name'], $b['name'])
        );

        return $computers;
    }

    // ── Private helpers ────────────────────────────────────────────────────

    /**
     * Normalise a raw LDAP computer entry into a flat record.
     *
     * @param array<string,mixed> $entry
     * @return array<string,mixed>
     */
    private function normalizeEntry(array $entry): array
    {
        $name    = trim((string)($entry['cn'][0]                      ?? ''));
        $fqdn    = strtolower(trim((string)($entry['dnshostname'][0]  ?? '')));
        $os      = trim((string)($entry['operatingsystem'][0]         ?? ''));
        $osVer   = trim((string)($entry['operatingsystemversion'][0]  ?? ''));
        $dn      = trim((string)($entry['distinguishedname'][0]       ?? ''));
        $desc    = trim((string)($entry['description'][0]             ?? ''));
        $uac     = (int)($entry['useraccountcontrol'][0]              ?? 0);

        // UAC bit 0x0002 = account disabled; bit 0x1000 = workstation trust account (normal)
        $disabled = (bool)($uac & 0x0002);

        $type   = $this->classifyType($os);
        $target = $fqdn !== '' ? $fqdn : strtolower($name);

        // Last logon: Windows FILETIME (100-ns ticks since 1601-01-01 UTC) → Unix timestamp
        $lastLogon   = null;
        $rawLogon    = $entry['lastlogontimestamp'][0] ?? null;
        if ($rawLogon !== null && is_numeric($rawLogon) && (float)$rawLogon > 0) {
            $unixTs    = intval(((float)$rawLogon - 116444736000000000.0) / 10000000);
            $lastLogon = $unixTs > 0 ? date('Y-m-d H:i', $unixTs) : null;
        }

        return [
            'name'        => $name,
            'fqdn'        => $fqdn,
            'target'      => $target,
            'type'        => $type,
            'os'          => $os,
            'os_version'  => $osVer,
            'ou'          => $this->extractOu($dn),
            'dn'          => $dn,
            'description' => $desc,
            'last_logon'  => $lastLogon,
            'disabled'    => $disabled,
        ];
    }

    /**
     * Classify computer type from the operatingSystem AD attribute.
     */
    private function classifyType(string $os): string
    {
        $lower = strtolower($os);
        if (str_contains($lower, 'server')) {
            return 'server';
        }
        if ($os === '') {
            // No OS attribute — likely a printer, switch, or non-Windows device joined to AD
            return 'network';
        }
        // Windows 10 / 11 / 7 / XP / macOS / Linux workstations
        return 'device';
    }

    /**
     * Extract a human-readable OU breadcrumb from a Distinguished Name.
     * Skips the computer CN itself and the DC= domain components.
     *
     * DN:  CN=SERVER01,OU=Servers,OU=Cape Town,DC=legal-aid,DC=co,DC=za
     * Out: Cape Town / Servers
     */
    private function extractOu(string $dn): string
    {
        if ($dn === '') {
            return '';
        }

        $parts  = explode(',', $dn);
        $ous    = [];

        // Skip first (CN of the computer), collect OU= parts, stop at DC=
        foreach (array_slice($parts, 1) as $part) {
            $part = trim($part);
            if (str_starts_with(strtoupper($part), 'DC=')) {
                break;
            }
            if (str_starts_with(strtoupper($part), 'OU=')) {
                $ous[] = trim(substr($part, 3));
            }
        }

        // Reverse so the highest OU (closest to domain root) comes first
        return implode(' / ', array_reverse($ous));
    }
}
