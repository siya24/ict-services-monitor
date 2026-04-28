<?php
declare(strict_types=1);

/**
 * ICT Services Monitor - Application Configuration
 */

defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));

if (!function_exists('loadEnvFile')) {
    function loadEnvFile(string $envFile): void
    {
        if (!file_exists($envFile)) {
            return;
        }

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\0\x0B\"'");

            if ($key === '' || array_key_exists($key, $_SERVER) || array_key_exists($key, $_ENV)) {
                continue;
            }

            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
        }
    }
}

if (!function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? getenv($key);
        return $value === false ? $default : $value;
    }
}

loadEnvFile(BASE_PATH . '/.env');

$dbDriver = strtolower((string) env('DB_DRIVER', 'mysql'));
$dbPath = BASE_PATH . '/' . ltrim((string) env('DB_PATH', 'storage/monitor.db'), "/\\");

return [
    'app_name'       => env('APP_NAME', 'ICT Services Monitor'),
    'app_url'        => env('APP_URL', 'http://localhost'),
    'timezone'       => env('APP_TIMEZONE', 'Africa/Johannesburg'),
    'db' => [
        'driver'   => $dbDriver,
        'dsn'      => env('DB_DSN', ''),
        'path'     => $dbPath,
        'host'     => env('DB_HOST', '127.0.0.1'),
        'port'     => (int) env('DB_PORT', 3306),
        'database' => env('DB_DATABASE', 'ict_services_monitor'),
        'username' => env('DB_USERNAME', 'root'),
        'password' => env('DB_PASSWORD', ''),
        'charset'  => env('DB_CHARSET', 'utf8mb4'),
    ],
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

    // Authentication modes: local | ldap | hybrid
    'auth_mode'      => env('AUTH_MODE', 'hybrid'),
    'admin_password' => env('ADMIN_PASSWORD', 'changeme123'),
    'session_secret' => env('SESSION_SECRET', 'default-secret-please-change'),

    'ldap_host'             => env('LDAP_HOST', ''),
    'ldap_port'             => (int) env('LDAP_PORT', 389),
    'ldap_base_dn'          => env('LDAP_BASE_DN', ''),
    'ldap_domain'           => env('LDAP_DOMAIN', ''),
    'ldap_bind_pattern'     => env('LDAP_BIND_PATTERN', '%s'),
    'ldap_service_user'     => env('LDAP_SERVICE_USER', ''),
    'ldap_service_password' => env('LDAP_SERVICE_PASSWORD', ''),
    'ldap_use_tls'          => filter_var(env('LDAP_USE_TLS', 'false'), FILTER_VALIDATE_BOOLEAN),
    'ldap_allowed_groups'   => env('LDAP_ALLOWED_GROUPS', ''),
    'ldap_allowed_ous'      => env('LDAP_ALLOWED_OUS', ''),
];
