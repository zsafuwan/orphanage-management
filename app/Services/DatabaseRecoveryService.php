<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

class DatabaseRecoveryService
{
    public function __construct(
        private WelfareRequestRecords $welfare,
    ) {}

    public function findLatestBackupPath(): ?string
    {
        $hourlyRoot = database_path('backups/hourly');
        if (! is_dir($hourlyRoot)) {
            return null;
        }

        $candidates = [];
        foreach (scandir($hourlyRoot) ?: [] as $name) {
            if ($name === '.' || $name === '..' || ! str_starts_with($name, 'backup_')) {
                continue;
            }
            $full = $hourlyRoot.DIRECTORY_SEPARATOR.$name;
            $candidates[] = [
                'path' => $full,
                'mtime' => (int) @filemtime($full),
                'name' => $name,
            ];
        }

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, fn ($a, $b) => [$b['mtime'], $b['name']] <=> [$a['mtime'], $a['name']]);

        return $candidates[0]['path'];
    }

    public function recover(
        ?string $backupPath = null,
        string $targetDb = 'all',
        bool $recreateDb = false,
        bool $restoreFiles = true
    ): array {
        $startedAt = microtime(true);
        $resolvedPath = $backupPath ?: $this->findLatestBackupPath();
        if (! $resolvedPath || (! is_file($resolvedPath) && ! is_dir($resolvedPath))) {
            throw new RuntimeException('No backup archive or folder found to recover from.');
        }

        $tempDir = null;
        $workDir = $resolvedPath;

        if (is_file($resolvedPath)) {
            if (! class_exists(ZipArchive::class)) {
                throw new RuntimeException('PHP ZipArchive extension is required to extract backup ZIP.');
            }
            $tempDir = storage_path('app'.DIRECTORY_SEPARATOR.'recovery_tmp_'.uniqid('', true));
            if (! is_dir($tempDir)) {
                @mkdir($tempDir, 0775, true);
            }
            $zip = new ZipArchive();
            if ($zip->open($resolvedPath) !== true) {
                throw new RuntimeException("Failed to open backup archive: {$resolvedPath}");
            }
            $zip->extractTo($tempDir);
            $zip->close();
            $workDir = $tempDir;
        }

        try {
            $manifestPath = $workDir.DIRECTORY_SEPARATOR.'manifest.json';
            $manifest = is_file($manifestPath)
                ? (json_decode((string) file_get_contents($manifestPath), true) ?: [])
                : [];

            $targetKeys = $targetDb === 'all'
                ? ['pgsql_local', 'pgsql_remote', 'sqlsrv', 'mysql', 'mariadb']
                : [$targetDb];

            $results = [];
            foreach ($targetKeys as $key) {
                $dbMeta = null;
                foreach ($manifest['databases'] ?? [] as $entry) {
                    if (($entry['key'] ?? '') === $key) {
                        $dbMeta = $entry;
                        break;
                    }
                }

                $jsonPath = $workDir.DIRECTORY_SEPARATOR.'databases'.DIRECTORY_SEPARATOR.$key.'.json';
                $schemaPath = $workDir.DIRECTORY_SEPARATOR.'databases'.DIRECTORY_SEPARATOR.$key.'.schema.sql';

                if (! is_file($jsonPath) && ! is_file($schemaPath)) {
                    $results[] = [
                        'key' => $key,
                        'label' => $dbMeta['label'] ?? $key,
                        'status' => 'skipped_not_in_backup',
                        'db_recreated' => false,
                        'tables_restored' => 0,
                        'rows_restored' => 0,
                        'error' => $dbMeta['error'] ?? 'Not included in this backup.',
                    ];
                    continue;
                }

                $results[] = $this->recoverSingleDatabase($key, $dbMeta ?? [], $jsonPath, $schemaPath, $recreateDb);
            }

            $filesRestored = 0;
            if ($restoreFiles) {
                $filesRestored = $this->restoreMetaAndFiles($workDir);
            }

            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->appendRecoveryLog($resolvedPath, $results, $filesRestored, $durationMs);

            return [
                'backup_path' => $resolvedPath,
                'duration_ms' => $durationMs,
                'databases' => $results,
                'files_restored' => $filesRestored,
            ];
        } finally {
            if ($tempDir && is_dir($tempDir)) {
                $this->deleteDirectory($tempDir);
            }
        }
    }

    private function recoverSingleDatabase(
        string $key,
        array $dbMeta,
        string $jsonPath,
        string $schemaPath,
        bool $recreateDb
    ): array {
        $label = $dbMeta['label'] ?? $key;
        $data = is_file($jsonPath) ? (json_decode((string) file_get_contents($jsonPath), true) ?: []) : [];
        $schemaSql = is_file($schemaPath) ? (string) file_get_contents($schemaPath) : '';

        try {
            return match ($key) {
                'pgsql_local' => $this->recoverPgsql('pgsql', $label, $data, $schemaSql, FullDatabaseBackupService::PGSQL_LOCAL_TABLES, fn (string $r) => $r, $recreateDb),
                'pgsql_remote' => $this->recoverPgsql('pgsql_remote', $label, $data, $schemaSql, $this->orderWithPk(FullDatabaseBackupService::PGSQL_REMOTE_ORDER, InventoryRecords::TABLES), fn (string $r) => InventoryRecords::TABLES[$r][0] ?? $r, $recreateDb),
                'mysql' => $this->recoverMysqlLike('mysql', $label, $data, $schemaSql, FullDatabaseBackupService::MYSQL_ORDER, StaffVolunteerRecords::TABLES, $recreateDb),
                'mariadb' => $this->recoverMysqlLike('mariadb', $label, $data, $schemaSql, FullDatabaseBackupService::MARIADB_ORDER, DonationRecords::TABLES, $recreateDb),
                'sqlsrv' => $this->recoverSqlsrv($label, $data, $schemaSql, $recreateDb),
                default => throw new RuntimeException("Unsupported database key: {$key}"),
            };
        } catch (\Throwable $e) {
            return [
                'key' => $key,
                'label' => $label,
                'status' => 'failed',
                'db_recreated' => false,
                'tables_restored' => 0,
                'rows_restored' => 0,
                'error' => $e->getMessage(),
            ];
        }
    }

    private function orderWithPk(array $order, array $tableMeta): array
    {
        $map = [];
        foreach ($order as $r) {
            $map[$r] = $tableMeta[$r][1] ?? null;
        }

        return $map;
    }

    private function recoverPgsql(
        string $connName,
        string $label,
        array $data,
        string $schemaSql,
        array $orderWithPk,
        callable $tableNameResolver,
        bool $recreateDb
    ): array {
        $opts = config("database.connections.{$connName}.options", []);
        $opts[PDO::ATTR_TIMEOUT] = 4;
        config(["database.connections.{$connName}.options" => $opts, "database.connections.{$connName}.connect_timeout" => 4]);

        $dbName = (string) config("database.connections.{$connName}.database");
        $dbRecreated = $this->ensurePgsqlDatabaseExists($connName, $dbName, $recreateDb);

        DB::purge($connName);
        $conn = DB::connection($connName);
        $conn->getPdo();

        if (trim($schemaSql) !== '') {
            foreach ($this->splitSqlStatements($schemaSql) as $stmt) {
                $conn->unprepared($stmt);
            }
        }

        $orderedResources = array_keys($orderWithPk);
        // Clear existing data in child-before-parent order for idempotent recovery
        foreach (array_reverse($orderedResources) as $resource) {
            $table = $tableNameResolver($resource);
            try {
                $conn->table($table)->delete();
            } catch (\Throwable) {
            }
        }

        $tablesRestored = 0;
        $rowsRestored = 0;

        foreach ($orderedResources as $resource) {
            $rows = $data[$resource] ?? [];
            $table = $tableNameResolver($resource);
            $pk = $orderWithPk[$resource] ?? null;
            $tablesRestored++;

            if (is_array($rows) && ! empty($rows)) {
                foreach (array_chunk($rows, 100) as $chunk) {
                    $conn->table($table)->insert(array_map(fn ($r) => (array) $r, $chunk));
                    $rowsRestored += count($chunk);
                }
            }

            if ($pk) {
                try {
                    $qPk = str_replace("'", "''", $pk);
                    $conn->statement(
                        "SELECT setval(pg_get_serial_sequence('\"{$table}\"', '{$qPk}'), COALESCE((SELECT MAX(\"{$pk}\") FROM \"{$table}\"), 1), true) WHERE pg_get_serial_sequence('\"{$table}\"', '{$qPk}') IS NOT NULL"
                    );
                } catch (\Throwable) {
                }
            }
        }

        return [
            'key' => $connName === 'pgsql' ? 'pgsql_local' : $connName,
            'label' => $label,
            'status' => 'recovered',
            'db_recreated' => $dbRecreated,
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
            'error' => null,
        ];
    }

    private function ensurePgsqlDatabaseExists(string $connName, string $dbName, bool $forceCheck): bool
    {
        if (! $forceCheck) {
            try {
                DB::connection($connName)->getPdo();

                return false;
            } catch (\Throwable $e) {
                $msg = strtolower($e->getMessage());
                if (! str_contains($msg, 'does not exist') && ! str_contains($msg, '3d000')) {
                    throw $e;
                }
            }
        }

        $baseCfg = config("database.connections.{$connName}");
        $maintDb = strtolower($dbName) === 'postgres' ? 'template1' : 'postgres';
        $maintConnName = $connName.'_maint_'.uniqid();
        config(["database.connections.{$maintConnName}" => array_merge($baseCfg, ['database' => $maintDb])]);

        try {
            $maint = DB::connection($maintConnName);
            $exists = $maint->selectOne('SELECT 1 FROM pg_database WHERE datname = ?', [$dbName]);
            if (! $exists) {
                $safeDb = str_replace('"', '""', $dbName);
                $maint->statement("CREATE DATABASE \"{$safeDb}\"");

                return true;
            }

            return false;
        } finally {
            DB::purge($maintConnName);
        }
    }

    private function recoverMysqlLike(
        string $connName,
        string $label,
        array $data,
        string $schemaSql,
        array $order,
        array $tableMeta,
        bool $recreateDb
    ): array {
        $baseCfg = config("database.connections.{$connName}");
        $dbName = (string) ($baseCfg['database'] ?? '');
        $dbRecreated = false;

        $maintConnName = $connName.'_maint_'.uniqid();
        config(["database.connections.{$maintConnName}" => array_merge($baseCfg, ['database' => ''])]);
        try {
            $maint = DB::connection($maintConnName);
            $exists = $maint->selectOne('SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?', [$dbName]);
            if (! $exists) {
                $safeDb = str_replace('`', '``', $dbName);
                $maint->statement("CREATE DATABASE IF NOT EXISTS `{$safeDb}`");
                $dbRecreated = true;
            }
        } catch (\Throwable $e) {
            if ($recreateDb) {
                throw $e;
            }
        } finally {
            DB::purge($maintConnName);
        }

        DB::purge($connName);
        $conn = DB::connection($connName);
        $conn->getPdo();
        $conn->statement('SET FOREIGN_KEY_CHECKS=0');

        try {
            if (trim($schemaSql) !== '') {
                foreach ($this->splitSqlStatements($schemaSql) as $stmt) {
                    $conn->unprepared($stmt);
                }
            }

            foreach (array_reverse($order) as $resource) {
                $table = $tableMeta[$resource][0] ?? $resource;
                try {
                    $conn->table($table)->delete();
                } catch (\Throwable) {
                }
            }

            $tablesRestored = 0;
            $rowsRestored = 0;
            foreach ($order as $resource) {
                $table = $tableMeta[$resource][0] ?? $resource;
                $rows = $data[$resource] ?? [];
                $tablesRestored++;
                if (is_array($rows) && ! empty($rows)) {
                    foreach (array_chunk($rows, 100) as $chunk) {
                        $conn->table($table)->insert(array_map(fn ($r) => (array) $r, $chunk));
                        $rowsRestored += count($chunk);
                    }
                }
            }
        } finally {
            $conn->statement('SET FOREIGN_KEY_CHECKS=1');
        }

        return [
            'key' => $connName,
            'label' => $label,
            'status' => 'recovered',
            'db_recreated' => $dbRecreated,
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
            'error' => null,
        ];
    }

    private function recoverSqlsrv(string $label, array $data, string $schemaSql, bool $recreateDb): array
    {
        $dbName = (string) config('database.connections.sqlsrv.database', 'QUERY_DB');
        $dbRecreated = false;

        if ($recreateDb) {
            config(['database.connections.sqlsrv.database' => 'master']);
            try {
                $safeDb = str_replace(']', ']]', $dbName);
                $safeLiteral = str_replace("'", "''", $dbName);
                $res = $this->welfare->query("SELECT DB_ID('{$safeLiteral}') AS id");
                if (empty($res[0]['id'])) {
                    $this->welfare->statement("CREATE DATABASE [{$safeDb}]");
                    $dbRecreated = true;
                }
            } finally {
                config(['database.connections.sqlsrv.database' => $dbName]);
            }
        }

        if (trim($schemaSql) !== '') {
            foreach ($this->splitSqlStatements($schemaSql) as $stmt) {
                $this->welfare->statement($stmt);
            }
        }

        foreach (array_reverse(FullDatabaseBackupService::SQLSRV_ORDER) as $resource) {
            [$table] = WelfareRequestRecords::TABLES[$resource];
            $this->welfare->statement("DELETE FROM {$table}");
        }

        $tablesRestored = 0;
        $rowsRestored = 0;
        foreach (FullDatabaseBackupService::SQLSRV_ORDER as $resource) {
            [$table, $pk] = WelfareRequestRecords::TABLES[$resource];
            $rows = $data[$resource] ?? [];
            $tablesRestored++;
            if (! is_array($rows) || empty($rows)) {
                continue;
            }
            $this->welfare->statement("SET IDENTITY_INSERT {$table} ON");
            try {
                foreach ($rows as $row) {
                    $arr = (array) $row;
                    if (empty($arr)) {
                        continue;
                    }
                    $cols = implode(', ', array_map(fn ($c) => "[{$c}]", array_keys($arr)));
                    $paramNames = [];
                    $params = [];
                    foreach ($arr as $col => $val) {
                        $pName = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $col);
                        $paramNames[] = '@'.$pName;
                        $params[$pName] = $val;
                    }
                    $this->welfare->statement(
                        "INSERT INTO {$table} ({$cols}) VALUES (".implode(', ', $paramNames).')',
                        $params
                    );
                    $rowsRestored++;
                }
            } finally {
                $this->welfare->statement("SET IDENTITY_INSERT {$table} OFF");
            }
        }

        return [
            'key' => 'sqlsrv',
            'label' => $label,
            'status' => 'recovered',
            'db_recreated' => $dbRecreated,
            'tables_restored' => $tablesRestored,
            'rows_restored' => $rowsRestored,
            'error' => null,
        ];
    }

    private function splitSqlStatements(string $sql): array
    {
        $parts = preg_split('/;\s*(?:\r?\n|$)/', trim($sql)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn ($s) => $s !== '' && ! str_starts_with($s, '--')));
    }

    private function restoreMetaAndFiles(string $workDir): int
    {
        $count = 0;
        foreach (['user_profiles.json', 'staff_resumes.json'] as $file) {
            $src = $workDir.DIRECTORY_SEPARATOR.'meta'.DIRECTORY_SEPARATOR.$file;
            if (is_file($src)) {
                @copy($src, storage_path('app'.DIRECTORY_SEPARATOR.$file));
                $count++;
            }
        }

        foreach (['child-photos', 'staff-resumes'] as $folder) {
            $srcDir = $workDir.DIRECTORY_SEPARATOR.'files'.DIRECTORY_SEPARATOR.$folder;
            if (! is_dir($srcDir)) {
                continue;
            }
            $destDir = storage_path('app'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.$folder);
            if (! is_dir($destDir)) {
                @mkdir($destDir, 0775, true);
            }
            foreach (scandir($srcDir) ?: [] as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                $srcPath = $srcDir.DIRECTORY_SEPARATOR.$item;
                if (is_file($srcPath)) {
                    @copy($srcPath, $destDir.DIRECTORY_SEPARATOR.$item);
                    $count++;
                }
            }
        }

        return $count;
    }

    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getRealPath());
            } else {
                @unlink($item->getRealPath());
            }
        }
        @rmdir($dir);
    }

    private function appendRecoveryLog(string $backupPath, array $results, int $filesRestored, int $durationMs): void
    {
        $summary = implode(', ', array_map(
            fn ($r) => "{$r['key']}:{$r['status']}({$r['tables_restored']}t/{$r['rows_restored']}r)",
            $results
        ));
        $line = sprintf(
            "[%s] Recovery from %s -> %s | files=%d | %dms\n",
            now()->toDateTimeString(),
            basename($backupPath),
            $summary,
            $filesRestored,
            $durationMs
        );
        @file_put_contents(storage_path('logs'.DIRECTORY_SEPARATOR.'database-recovery.log'), $line, FILE_APPEND);
    }
}
