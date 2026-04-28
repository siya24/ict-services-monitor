<?php
/**
 * ICT Services Monitor — Application Configuration
 */

defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));

// Load .env file if present
$envFile = BASE_PATH . '/.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        if (str_starts_with(trim($line), '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key   = trim($key);
        $value = trim($value, " \t\n\r\0\x0B\"'");
        if (!array_key_exists($key, $_SERVER) && !array_key_exists($key, $_ENV)) {
            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
    }
}

function env(string $key, mixed $default = null): mixed
{
    return $_ENV[$key] ?? getenv($key) ?: $default;
}

return [
    'app_name'       => env('APP_NAME', 'ICT Services Monitor'),
    'app_url'        => env('APP_URL', 'http://localhost'),
    'timezone'       => env('APP_TIMEZONE', 'Africa/Johannesburg'),
    'db_path'        => BASE_PATH . '/' . ltrim(env('DB_PATH', 'storage/monitor.db'), '/'),
    'check_interval' => (int) env('CHECK_INTERVAL', 300),
    'alert_email'    => env('ALERT_EMAIL', ''),
    'smtp' => [
        'host'      => env('SMTP_HOST', ''),
        'port'      => (int) env('SMTP_PORT', 587),
        'user'      => env('SMTP_USER', ''),
        'pass'      => env('SMTP_PASS', ''),
        'from'      => env('SMTP_FROM', 'ict-monitor@localhost'),
        'from_name' => env('SMTP_FROM_NAME', 'ICT Monitor'),
    ],

    // ── Authentication ────────────────────────────────────────────────────────
    // Options: "local" | "ldap" | "hybrid"
    //   local  — admin password only (ADMIN_PASSWORD in .env)
    //   ldap   — Active Directory / LDAP only
    //   hybrid — try LDAP first, fall back to local admin password
    'auth_mode'      => env('AUTH_MODE', 'hybrid'),
    'admin_password' => env('ADMIN_PASSWORD', 'changeme123'),
    'session_secret' => env('SESSION_SECRET', 'default-secret-please-change'),

    // ── LDAP / Active Directory ───────────────────────────────────────────────
    'ldap_host'             => env('LDAP_HOST',             ''),
    'ldap_port'             => (int) env('LDAP_PORT',       389),
    'ldap_base_dn'          => env('LDAP_BASE_DN',          ''),
    'ldap_domain'           => env('LDAP_DOMAIN',           ''),
    'ldap_bind_pattern'     => env('LDAP_BIND_PATTERN',     '%s'),
    'ldap_service_user'     => env('LDAP_SERVICE_USER',     ''),
    'ldap_service_password' => env('LDAP_SERVICE_PASSWORD', ''),
    'ldap_use_tls'          => filter_var(env('LDAP_USE_TLS', 'false'), FILTER_VALIDATE_BOOLEAN),
    // Comma-separated AD group CNs or full DNs allowed to access this tool
    // Leave empty to allow any authenticated LDAP user
    'ldap_allowed_groups'   => env('LDAP_ALLOWED_GROUPS', ''),
    // Pipe-separated OU substrings matched against distinguishedName
    'ldap_allowed_ous'      => env('LDAP_ALLOWED_OUS', ''),
];
