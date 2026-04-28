<?php

declare(strict_types=1);

namespace ICTMonitor\Core;

use PDO;

/**
 * Migration — idempotent schema initialisation and upgrade runner.
 *
 * Modelled after AnonymousFeedbackTool's Migration class.
 * Called automatically on every bootstrap; all statements are
 * safe to re-execute for supported drivers.
 */
final class Migration
{
    /**
     * Run all schema migrations and seed defaults.
     * Pass the raw PDO instance so this can run before the Database
     * singleton is fully wired.
     */
    public static function run(PDO $pdo, string $driver = 'mysql'): void
    {
        $driver = strtolower($driver);

        // ── 1. Base schema ──────────────────────────────────────────────
        $schemaFile = self::resolveSqlFile('schema', $driver);
        if (!file_exists($schemaFile)) {
            throw new \RuntimeException('schema file not found at: ' . $schemaFile);
        }

        foreach (self::splitSql((string) file_get_contents($schemaFile)) as $stmt) {
            try {
                $pdo->exec($stmt);
            } catch (\PDOException $e) {
                // Oracle: ORA-00955 = object already exists, ORA-01430 = column already exists.
                if ($driver === 'oci' && preg_match('/ORA-0(0955|1430)\b/', $e->getMessage())) {
                    continue;
                }
                throw $e;
            }
        }

        // ── 2. Column renames for in-place schema evolution ─────────────
        // settings.key  →  settings.skey  (v2.0+ avoids T-SQL reserved word).
        // MUST run before seeds so seed INSERTs reference the correct name.
        self::renameColumnIfExists($pdo, $driver, 'settings', 'key', 'skey');

        // ── 3. Default settings seed ────────────────────────────────────
        $seedFile = self::resolveSqlFile('seeds', $driver);
        if (file_exists($seedFile)) {
            foreach (self::splitSql((string) file_get_contents($seedFile)) as $stmt) {
                try {
                    $pdo->exec($stmt);
                } catch (\PDOException $e) {
                    if ($driver === 'oci' && preg_match('/ORA-0(0955|1430)\b/', $e->getMessage())) {
                        continue;
                    }
                    throw $e;
                }
            }
        }

        // ── 4. Runtime column additions (safe ALTER TABLE wrappers) ─────
        self::addColumnIfMissing($pdo, $driver, 'monitors', 'updated_at',
            "ALTER TABLE monitors ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");

        self::addColumnIfMissing($pdo, $driver, 'alerts', 'acknowledged_at',
            "ALTER TABLE alerts ADD COLUMN acknowledged_at DATETIME DEFAULT NULL");

        self::addColumnIfMissing($pdo, $driver, 'settings', 'updated_at',
            "ALTER TABLE settings ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP");
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    /**
     * Split a SQL file into individual executable statements,
     * stripping comments and blank lines.
     *
     * @return string[]
     */
    private static function splitSql(string $sql): array
    {
        // Remove -- line comments
        $sql = preg_replace('/--[^\n]*\n/', "\n", $sql) ?? $sql;
        // Remove /* block comments */
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql) ?? $sql;

        $statements = [];
        foreach (explode(';', $sql) as $stmt) {
            $stmt = trim($stmt);
            if ($stmt !== '') {
                $statements[] = $stmt;
            }
        }
        return $statements;
    }

    /**
     * Add a column to a table only if it does not already exist.
     */
    private static function addColumnIfMissing(PDO $pdo, string $driver, string $table, string $column, string $alterSql): void
    {
        try {
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
                );
                $stmt->execute([':table' => $table, ':column' => $column]);
                $exists = (int) $stmt->fetchColumn() > 0;
            } elseif ($driver === 'sqlite') {
                $cols = $pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC);
                $exists = false;
                foreach ($cols as $col) {
                    if (strtolower((string)($col['name'] ?? '')) === strtolower($column)) {
                        $exists = true;
                        break;
                    }
                }
            } elseif ($driver === 'pgsql') {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM information_schema.columns
                     WHERE table_schema = current_schema() AND table_name = :table AND column_name = :column'
                );
                $stmt->execute([':table' => $table, ':column' => $column]);
                $exists = (int) $stmt->fetchColumn() > 0;
            } elseif ($driver === 'sqlsrv') {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_NAME = :table AND COLUMN_NAME = :column'
                );
                $stmt->execute([':table' => $table, ':column' => $column]);
                $exists = (int) $stmt->fetchColumn() > 0;
            } elseif ($driver === 'oci') {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM user_tab_columns
                     WHERE table_name = UPPER(:table) AND column_name = UPPER(:column)'
                );
                $stmt->execute([':table' => $table, ':column' => $column]);
                $exists = (int) $stmt->fetchColumn() > 0;
            } else {
                // Unknown driver: skip runtime add-column migrations.
                return;
            }

            if (!$exists) {
                $pdo->exec($alterSql);
            }
        } catch (\Throwable) {
            // Table may not exist yet; schema.sql will create it.
        }
    }

    /**
     * Rename a column if the old name exists and the new name does not.
     * Used for non-destructive schema evolution on live deployments.
     */
    private static function renameColumnIfExists(
        PDO    $pdo,
        string $driver,
        string $table,
        string $oldCol,
        string $newCol
    ): void {
        try {
            $oldExists = false;
            $newExists = false;

            if ($driver === 'mysql') {
                $stmt = $pdo->prepare(
                    'SELECT COLUMN_NAME FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :col'
                );
                $stmt->execute([':table' => $table, ':col' => $oldCol]);
                $oldExists = (bool) $stmt->fetchColumn();
                $stmt->execute([':table' => $table, ':col' => $newCol]);
                $newExists = (bool) $stmt->fetchColumn();
            } elseif ($driver === 'sqlite') {
                $cols = $pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($cols as $col) {
                    $name = strtolower((string)($col['name'] ?? ''));
                    if ($name === strtolower($oldCol)) { $oldExists = true; }
                    if ($name === strtolower($newCol)) { $newExists = true; }
                }
            } elseif ($driver === 'pgsql') {
                $stmt = $pdo->prepare(
                    'SELECT column_name FROM information_schema.columns
                     WHERE table_schema = current_schema() AND table_name = :table AND column_name = :col'
                );
                $stmt->execute([':table' => $table, ':col' => $oldCol]);
                $oldExists = (bool) $stmt->fetchColumn();
                $stmt->execute([':table' => $table, ':col' => $newCol]);
                $newExists = (bool) $stmt->fetchColumn();
            } elseif ($driver === 'sqlsrv') {
                $stmt = $pdo->prepare(
                    'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
                     WHERE TABLE_NAME = :table AND COLUMN_NAME = :col'
                );
                $stmt->execute([':table' => $table, ':col' => $oldCol]);
                $oldExists = (bool) $stmt->fetchColumn();
                $stmt->execute([':table' => $table, ':col' => $newCol]);
                $newExists = (bool) $stmt->fetchColumn();
            } elseif ($driver === 'oci') {
                $stmt = $pdo->prepare(
                    'SELECT column_name FROM user_tab_columns
                     WHERE table_name = UPPER(:table) AND column_name = UPPER(:col)'
                );
                $stmt->execute([':table' => $table, ':col' => $oldCol]);
                $oldExists = (bool) $stmt->fetchColumn();
                $stmt->execute([':table' => $table, ':col' => $newCol]);
                $newExists = (bool) $stmt->fetchColumn();
            } else {
                return;
            }

            if (!$oldExists || $newExists) {
                return; // Nothing to rename.
            }

            match ($driver) {
                'mysql'  => $pdo->exec("ALTER TABLE `{$table}` RENAME COLUMN `{$oldCol}` TO `{$newCol}`"),
                'pgsql'  => $pdo->exec("ALTER TABLE \"{$table}\" RENAME COLUMN \"{$oldCol}\" TO \"{$newCol}\""),
                'sqlite' => $pdo->exec("ALTER TABLE \"{$table}\" RENAME COLUMN \"{$oldCol}\" TO \"{$newCol}\""),
                'sqlsrv' => $pdo->exec("EXEC sp_rename '{$table}.{$oldCol}', '{$newCol}', 'COLUMN'"),
                default  => $pdo->exec("ALTER TABLE {$table} RENAME COLUMN {$oldCol} TO {$newCol}"),
            };
        } catch (\Throwable) {
            // Best-effort: fresh installs use correct column names; only live
            // upgrades need this path and older DB versions may not support
            // RENAME COLUMN (e.g. SQLite < 3.25 or MySQL < 8.0).
        }
    }

    private static function resolveSqlFile(string $baseName, string $driver): string
    {
        $driverFile = BASE_PATH . "/database/{$baseName}.{$driver}.sql";
        if (file_exists($driverFile)) {
            return $driverFile;
        }

        if ($driver === 'mysql') {
            return BASE_PATH . "/database/{$baseName}.sql";
        }

        // For non-mysql drivers, require explicit driver-specific SQL files.
        return $driverFile;
    }
}
