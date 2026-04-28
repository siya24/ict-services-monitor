<?php

declare(strict_types=1);

namespace ICTMonitor\Core;

use PDO;
use PDOException;

/**
 * Database - PDO singleton with automatic schema migration.
 */
class Database
{
    private static ?self $instance = null;
    private PDO $pdo;
    private string $driver = 'mysql';

    private function __construct(array $config)
    {
        $driver = strtolower((string)($config['driver'] ?? 'mysql'));
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];

        try {
            if ($driver === 'mysql') {
                $this->connectMySql($config, $options);
            } elseif ($driver === 'pgsql' || $driver === 'postgres' || $driver === 'postgresql') {
                $driver = 'pgsql';
                $this->connectPostgreSql($config, $options);
            } elseif ($driver === 'sqlite') {
                $this->connectSqlite($config, $options);
            } elseif ($driver === 'sqlsrv' || $driver === 'mssql' || $driver === 'sqlserver') {
                $driver = 'sqlsrv';
                $this->connectSqlSrv($config, $options);
            } elseif ($driver === 'oci' || $driver === 'oracle') {
                $driver = 'oci';
                $this->connectOracle($config, $options);
            } else {
                $this->connectUsingDsn($config, $options, $driver);
            }
        } catch (PDOException $e) {
            throw new \RuntimeException('Database connection failed: ' . $e->getMessage());
        }

        $this->driver = $driver;

        // Auto-migrate on every boot - idempotent, safe to re-run.
        Migration::run($this->pdo, $driver);
    }

    private function connectMySql(array $config, array $options): void
    {
        if (!extension_loaded('pdo_mysql')) {
            throw new \RuntimeException('pdo_mysql extension is required for DB_DRIVER=mysql.');
        }

        $host = (string)($config['host'] ?? '127.0.0.1');
        $port = (int)($config['port'] ?? 3306);
        $name = (string)($config['database'] ?? 'ict_services_monitor');
        $user = (string)($config['username'] ?? 'root');
        $pass = (string)($config['password'] ?? '');
        $charset = (string)($config['charset'] ?? 'utf8mb4');

        $serverDsn = "mysql:host={$host};port={$port};charset={$charset}";
        $serverPdo = new PDO($serverDsn, $user, $pass, $options + [PDO::ATTR_EMULATE_PREPARES => false]);

        $safeDbName = str_replace('`', '``', $name);
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$safeDbName}` CHARACTER SET {$charset} COLLATE {$charset}_unicode_ci");

        $dbDsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";
        $this->pdo = new PDO($dbDsn, $user, $pass, $options + [PDO::ATTR_EMULATE_PREPARES => false]);
    }

    private function connectPostgreSql(array $config, array $options): void
    {
        if (!extension_loaded('pdo_pgsql')) {
            throw new \RuntimeException('pdo_pgsql extension is required for DB_DRIVER=pgsql.');
        }

        $host = (string)($config['host'] ?? '127.0.0.1');
        $port = (int)($config['port'] ?? 5432);
        $name = (string)($config['database'] ?? 'ict_services_monitor');
        $user = (string)($config['username'] ?? 'postgres');
        $pass = (string)($config['password'] ?? '');

        $adminDsn = "pgsql:host={$host};port={$port};dbname=postgres";
        $adminPdo = new PDO($adminDsn, $user, $pass, $options + [PDO::ATTR_EMULATE_PREPARES => false]);

        $stmt = $adminPdo->prepare('SELECT 1 FROM pg_database WHERE datname = :name');
        $stmt->execute([':name' => $name]);
        if (!$stmt->fetchColumn()) {
            $safeDbName = str_replace('"', '""', $name);
            $adminPdo->exec("CREATE DATABASE \"{$safeDbName}\"");
        }

        $dbDsn = "pgsql:host={$host};port={$port};dbname={$name}";
        $this->pdo = new PDO($dbDsn, $user, $pass, $options + [PDO::ATTR_EMULATE_PREPARES => false]);
    }

    private function connectSqlite(array $config, array $options): void
    {
        if (!extension_loaded('pdo_sqlite')) {
            throw new \RuntimeException('pdo_sqlite extension is required for DB_DRIVER=sqlite.');
        }

        $dbPath = (string)($config['path'] ?? BASE_PATH . '/storage/monitor.db');
        $dir = dirname($dbPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $this->pdo = new PDO('sqlite:' . $dbPath, null, null, $options);
        $this->pdo->exec('PRAGMA journal_mode=WAL;');
        $this->pdo->exec('PRAGMA foreign_keys=ON;');
    }

    private function connectSqlSrv(array $config, array $options): void
    {
        if (!extension_loaded('pdo_sqlsrv') && !extension_loaded('pdo_odbc')) {
            throw new \RuntimeException('pdo_sqlsrv or pdo_odbc extension is required for DB_DRIVER=sqlsrv.');
        }

        $host   = (string)($config['host']     ?? '127.0.0.1');
        $port   = (int)($config['port']         ?? 1433);
        $name   = (string)($config['database']  ?? 'ict_services_monitor');
        $user   = (string)($config['username']  ?? 'sa');
        $pass   = (string)($config['password']  ?? '');
        $safeDb = str_replace(']', ']]', $name);

        if (extension_loaded('pdo_sqlsrv')) {
            $masterDsn = "sqlsrv:Server={$host},{$port};Database=master";
            $mainDsn   = "sqlsrv:Server={$host},{$port};Database={$name}";
        } else {
            $driver17  = 'ODBC Driver 17 for SQL Server';
            $masterDsn = "odbc:Driver={$driver17};Server={$host},{$port};Database=master";
            $mainDsn   = "odbc:Driver={$driver17};Server={$host},{$port};Database={$name}";
        }

        $masterPdo = new PDO($masterDsn, $user, $pass, $options);
        $exists    = $masterPdo
            ->query("SELECT name FROM sys.databases WHERE name = N'{$name}'")
            ->fetchColumn();
        if (!$exists) {
            $masterPdo->exec("CREATE DATABASE [{$safeDb}]");
        }

        $this->pdo = new PDO($mainDsn, $user, $pass, $options);
    }

    private function connectOracle(array $config, array $options): void
    {
        if (!extension_loaded('pdo_oci')) {
            throw new \RuntimeException('pdo_oci extension is required for DB_DRIVER=oci.');
        }

        $host    = (string)($config['host']    ?? '127.0.0.1');
        $port    = (int)($config['port']        ?? 1521);
        $service = (string)($config['database'] ?? 'XE');   // Oracle service name or SID
        $user    = (string)($config['username'] ?? '');
        $pass    = (string)($config['password'] ?? '');

        // Oracle schemas/users are provisioned by the DBA; we connect directly.
        $dsn       = "oci:dbname=//{$host}:{$port}/{$service}";
        $this->pdo = new PDO($dsn, $user, $pass, $options);
    }

    private function connectUsingDsn(array $config, array $options, string $driver): void
    {
        $dsn = trim((string)($config['dsn'] ?? ''));
        if ($dsn === '') {
            throw new \RuntimeException(
                "Unsupported DB driver: {$driver}. Set DB_DSN for custom PDO drivers, "
                . 'or use: mysql, sqlite, pgsql, sqlsrv, oci.'
            );
        }

        $user = (string)($config['username'] ?? '');
        $pass = (string)($config['password'] ?? '');
        $this->pdo = new PDO($dsn, $user !== '' ? $user : null, $pass !== '' ? $pass : null, $options);
    }

    public static function getInstance(array $config = []): self
    {
        if (self::$instance === null) {
            if (empty($config)) {
                throw new \RuntimeException('Database configuration must be provided on first call.');
            }
            self::$instance = new self($config);
        }
        return self::$instance;
    }

    public function getPdo(): PDO
    {
        return $this->pdo;
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $sql  = $this->normalizeSql($sql);
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    public function fetchAll(string $sql, array $params = []): array
    {
        return $this->query($sql, $params)->fetchAll();
    }

    public function fetchOne(string $sql, array $params = []): array|false
    {
        return $this->query($sql, $params)->fetch();
    }

    public function execute(string $sql, array $params = []): bool
    {
        return $this->query($sql, $params)->rowCount() >= 0;
    }

    public function lastInsertId(): string|false
    {
        return $this->pdo->lastInsertId();
    }

    /** Return the normalised driver name (mysql | pgsql | sqlite | sqlsrv | oci | …). */
    public function driver(): string
    {
        return $this->driver;
    }

    /**
     * Cross-driver INSERT-or-UPDATE (upsert).
     *
     * @param string          $table       Target table name.
     * @param array           $data        Associative array of column => value.
     * @param string|string[] $conflictOn  Column(s) that form the unique / PK constraint.
     */
    public function upsert(string $table, array $data, string|array $conflictOn): bool
    {
        $cols         = array_keys($data);
        $conflictCols = (array) $conflictOn;
        $updateCols   = array_values(array_diff($cols, $conflictCols));
        $colList      = implode(', ', $cols);
        $valList      = implode(', ', array_map(fn($c) => ":{$c}", $cols));
        $insertParams = array_combine(array_map(fn($c) => ":{$c}", $cols), array_values($data));

        if ($this->driver === 'mysql') {
            // ON DUPLICATE KEY UPDATE with aliased params to avoid re-binding same name.
            $updatePairs  = [];
            $updateParams = [];
            foreach ($updateCols as $c) {
                $updatePairs[]         = "{$c} = :{$c}_upd";
                $updateParams[":{$c}_upd"] = $data[$c];
            }
            $sql = "INSERT INTO {$table} ({$colList}) VALUES ({$valList})"
                 . ' ON DUPLICATE KEY UPDATE ' . implode(', ', $updatePairs);
            return $this->execute($sql, array_merge($insertParams, $updateParams));
        }

        if ($this->driver === 'pgsql' || $this->driver === 'sqlite') {
            $onCols  = implode(', ', $conflictCols);
            $updates = implode(', ', array_map(fn($c) => "{$c} = EXCLUDED.{$c}", $updateCols));
            $sql     = "INSERT INTO {$table} ({$colList}) VALUES ({$valList})"
                     . " ON CONFLICT ({$onCols}) DO UPDATE SET {$updates}";
            return $this->execute($sql, $insertParams);
        }

        // Fallback for sqlsrv, oci, and any custom driver:
        // attempt INSERT; on duplicate-key violation fall back to UPDATE.
        try {
            return $this->execute(
                "INSERT INTO {$table} ({$colList}) VALUES ({$valList})",
                $insertParams
            );
        } catch (\PDOException) {
            $updatePairs  = [];
            $updateParams = [];
            foreach ($updateCols as $c) {
                $updatePairs[]         = "{$c} = :{$c}_upd";
                $updateParams[":{$c}_upd"] = $data[$c];
            }
            $wherePairs  = [];
            $whereParams = [];
            foreach ($conflictCols as $c) {
                $wherePairs[]          = "{$c} = :{$c}_wh";
                $whereParams[":{$c}_wh"] = $data[$c];
            }
            return $this->execute(
                "UPDATE {$table} SET " . implode(', ', $updatePairs)
                . ' WHERE ' . implode(' AND ', $wherePairs),
                array_merge($updateParams, $whereParams)
            );
        }
    }

    // ── SQL dialect normalisation ────────────────────────────────────────

    /**
     * Rewrite driver-incompatible SQL fragments before preparing a statement.
     *
     * Currently handles LIMIT / OFFSET clause translation:
     *   - SQL Server 2012+  : LIMIT n [OFFSET m]  →  OFFSET m ROWS FETCH NEXT n ROWS ONLY
     *   - Oracle 12c+       : LIMIT n [OFFSET m]  →  [OFFSET m ROWS] FETCH FIRST n ROWS ONLY
     * MySQL, PostgreSQL, and SQLite support LIMIT/OFFSET natively; no rewrite needed.
     */
    private function normalizeSql(string $sql): string
    {
        if ($this->driver === 'sqlsrv') {
            // LIMIT n OFFSET m  →  OFFSET m ROWS FETCH NEXT n ROWS ONLY
            $sql = preg_replace_callback(
                '/\bLIMIT\s+(\d+|:\w+)\s+OFFSET\s+(\d+|:\w+)/i',
                fn($m) => "OFFSET {$m[2]} ROWS FETCH NEXT {$m[1]} ROWS ONLY",
                $sql
            ) ?? $sql;
            // LIMIT n  →  OFFSET 0 ROWS FETCH NEXT n ROWS ONLY
            $sql = preg_replace_callback(
                '/\bLIMIT\s+(\d+|:\w+)/i',
                fn($m) => "OFFSET 0 ROWS FETCH NEXT {$m[1]} ROWS ONLY",
                $sql
            ) ?? $sql;
            // SQL Server requires ORDER BY before OFFSET; inject a stable no-op if absent.
            if (preg_match('/\bOFFSET\b/i', $sql) && !preg_match('/\bORDER\s+BY\b/i', $sql)) {
                $sql = preg_replace('/\bOFFSET\b/i', 'ORDER BY (SELECT NULL) OFFSET', $sql, 1) ?? $sql;
            }
        } elseif ($this->driver === 'oci') {
            // LIMIT n OFFSET m  →  OFFSET m ROWS FETCH FIRST n ROWS ONLY
            $sql = preg_replace_callback(
                '/\bLIMIT\s+(\d+|:\w+)\s+OFFSET\s+(\d+|:\w+)/i',
                fn($m) => "OFFSET {$m[2]} ROWS FETCH FIRST {$m[1]} ROWS ONLY",
                $sql
            ) ?? $sql;
            // LIMIT n  →  FETCH FIRST n ROWS ONLY
            $sql = preg_replace_callback(
                '/\bLIMIT\s+(\d+|:\w+)/i',
                fn($m) => "FETCH FIRST {$m[1]} ROWS ONLY",
                $sql
            ) ?? $sql;
        }

        return $sql;
    }
}
