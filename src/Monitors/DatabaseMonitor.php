<?php

namespace ICTMonitor\Monitors;

use ICTMonitor\Core\BaseMonitor;
use PDO;
use PDOException;

/**
 * DatabaseMonitor — tests connectivity to database servers.
 *
 * Supported config keys:
 *   driver:   mysql | pgsql | sqlsrv | sqlite (default: mysql)
 *   port:     int
 *   dbname:   string
 *   username: string
 *   password: string
 *   charset:  string (for MySQL)
 */
class DatabaseMonitor extends BaseMonitor
{
    protected function check(array $monitor): array
    {
        $config   = json_decode($monitor['config'] ?? '{}', true) ?: [];
        $target   = trim($monitor['target']); // host or file path for sqlite
        $driver   = strtolower($config['driver'] ?? 'mysql');

        return match ($driver) {
            'mysql'  => $this->mysqlCheck($target, $config),
            'pgsql'  => $this->pgsqlCheck($target, $config),
            'sqlsrv' => $this->sqlsrvCheck($target, $config),
            'sqlite' => $this->sqliteCheck($target),
            default  => ['status' => 'unknown', 'message' => "Unsupported driver: {$driver}"],
        };
    }

    private function mysqlCheck(string $host, array $config): array
    {
        if (!extension_loaded('pdo_mysql')) {
            return ['status' => 'warning', 'message' => 'pdo_mysql extension not loaded'];
        }

        $port    = (int)($config['port'] ?? 3306);
        $dbname  = $config['dbname'] ?? '';
        $user    = $config['username'] ?? 'root';
        $pass    = $config['password'] ?? '';
        $charset = $config['charset'] ?? 'utf8mb4';
        $dsn     = "mysql:host={$host};port={$port};charset={$charset}" . ($dbname ? ";dbname={$dbname}" : '');

        return $this->pdoConnect($dsn, $user, $pass, "MySQL {$host}:{$port}");
    }

    private function pgsqlCheck(string $host, array $config): array
    {
        if (!extension_loaded('pdo_pgsql')) {
            return ['status' => 'warning', 'message' => 'pdo_pgsql extension not loaded'];
        }

        $port   = (int)($config['port'] ?? 5432);
        $dbname = $config['dbname'] ?? 'postgres';
        $user   = $config['username'] ?? 'postgres';
        $pass   = $config['password'] ?? '';
        $dsn    = "pgsql:host={$host};port={$port};dbname={$dbname}";

        return $this->pdoConnect($dsn, $user, $pass, "PostgreSQL {$host}:{$port}");
    }

    private function sqlsrvCheck(string $host, array $config): array
    {
        if (!extension_loaded('pdo_sqlsrv') && !extension_loaded('pdo_odbc')) {
            return ['status' => 'warning', 'message' => 'pdo_sqlsrv / pdo_odbc extension not loaded'];
        }

        $port   = (int)($config['port'] ?? 1433);
        $dbname = $config['dbname'] ?? 'master';
        $user   = $config['username'] ?? 'sa';
        $pass   = $config['password'] ?? '';

        if (extension_loaded('pdo_sqlsrv')) {
            $dsn = "sqlsrv:Server={$host},{$port};Database={$dbname}";
        } else {
            $dsn = "odbc:Driver={ODBC Driver 17 for SQL Server};Server={$host},{$port};Database={$dbname}";
        }

        return $this->pdoConnect($dsn, $user, $pass, "MSSQL {$host}:{$port}");
    }

    private function sqliteCheck(string $filePath): array
    {
        if (!file_exists($filePath)) {
            return ['status' => 'down', 'message' => "SQLite file not found: {$filePath}"];
        }

        return $this->pdoConnect("sqlite:{$filePath}", null, null, "SQLite {$filePath}");
    }

    private function pdoConnect(string $dsn, ?string $user, ?string $pass, string $label): array
    {
        try {
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_TIMEOUT    => 5,
                PDO::ATTR_ERRMODE    => PDO::ERRMODE_EXCEPTION,
            ]);
            $pdo->query('SELECT 1');
            return ['status' => 'up', 'message' => "{$label} — connection successful"];
        } catch (PDOException $e) {
            return ['status' => 'down', 'message' => "{$label} — " . $e->getMessage()];
        }
    }
}
