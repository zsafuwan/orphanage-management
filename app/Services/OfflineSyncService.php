<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDO;
use Throwable;

class OfflineSyncService
{
    public function __construct(
        private WelfareRequestRecords $welfare,
    ) {}

    /**
     * Replay queued offline writes to any remote databases that are now online.
     *
     * @return array{pending_before: int, total_synced: int, remaining: int, results: array<int, array<string, mixed>>}
     */
    public function syncAll(string $onlyDb = 'all'): array
    {
        $queue = LocalBackupStore::readQueue();
        if (empty($queue)) {
            return [
                'pending_before' => 0,
                'total_synced' => 0,
                'remaining' => 0,
                'results' => [],
            ];
        }

        $this->applyShortTimeouts();

        $targets = [
            InventoryRecords::BACKUP_KEY => [
                'key' => 'pgsql_remote',
                'label' => 'Remote PostgreSQL (workshop2_izzah)',
                'driver' => 'pgsql',
                'conn' => 'pgsql_remote',
                'tables' => InventoryRecords::TABLES,
                'order' => FullDatabaseBackupService::PGSQL_REMOTE_ORDER,
            ],
            StaffVolunteerRecords::BACKUP_KEY => [
                'key' => 'mysql',
                'label' => 'MySQL (orphanage_system)',
                'driver' => 'mysql',
                'conn' => 'mysql',
                'tables' => StaffVolunteerRecords::TABLES,
                'order' => FullDatabaseBackupService::MYSQL_ORDER,
            ],
            DonationRecords::BACKUP_KEY => [
                'key' => 'mariadb',
                'label' => 'MariaDB (iowrms_db)',
                'driver' => 'mysql',
                'conn' => 'mariadb',
                'tables' => DonationRecords::TABLES,
                'order' => FullDatabaseBackupService::MARIADB_ORDER,
            ],
            WelfareRequestRecords::BACKUP_KEY => [
                'key' => 'sqlsrv',
                'label' => 'SQL Server (QUERY_DB)',
                'driver' => 'sqlsrv',
                'conn' => 'sqlsrv',
                'tables' => WelfareRequestRecords::TABLES,
                'order' => FullDatabaseBackupService::SQLSRV_ORDER,
            ],
        ];

        $grouped = [];
        $remainingQueue = [];
        foreach ($queue as $item) {
            $dbKey = (string) ($item['database_key'] ?? '');
            if (! isset($targets[$dbKey])) {
                continue;
            }
            $grouped[$dbKey][] = $item;
        }

        $results = [];
        $totalSynced = 0;

        foreach ($targets as $backupKey => $cfg) {
            $items = $grouped[$backupKey] ?? [];
            if (empty($items)) {
                continue;
            }

            if ($onlyDb !== 'all' && $onlyDb !== $cfg['key'] && $onlyDb !== $backupKey) {
                array_push($remainingQueue, ...$items);
                continue;
            }

            $orderIndex = array_flip($cfg['order']);
            usort($items, function (array $a, array $b) use ($orderIndex): int {
                $ia = $orderIndex[$a['resource'] ?? ''] ?? 999;
                $ib = $orderIndex[$b['resource'] ?? ''] ?? 999;
                if ($ia !== $ib) {
                    return $ia <=> $ib;
                }

                return strcmp((string) ($a['queued_at'] ?? ''), (string) ($b['queued_at'] ?? ''));
            });

            if ($cfg['driver'] === 'sqlsrv') {
                $outcome = $this->syncSqlsrvItems($cfg, $items);
            } else {
                $outcome = $this->syncSqlItems($cfg, $items);
            }

            $totalSynced += $outcome['synced'];
            if (! empty($outcome['remaining_items'])) {
                array_push($remainingQueue, ...$outcome['remaining_items']);
            }
            $results[] = $outcome['summary'];
        }

        LocalBackupStore::writeQueue($remainingQueue);

        if ($totalSynced > 0) {
            $summaryLine = sprintf(
                "[%s] Offline sync replayed %d queued write(s) | remaining=%d\n",
                now()->toDateTimeString(),
                $totalSynced,
                count($remainingQueue)
            );
            @file_put_contents(storage_path('logs'.DIRECTORY_SEPARATOR.'database-backups.log'), $summaryLine, FILE_APPEND);
        }

        return [
            'pending_before' => count($queue),
            'total_synced' => $totalSynced,
            'remaining' => count($remainingQueue),
            'results' => $results,
        ];
    }

    private function applyShortTimeouts(): void
    {
        foreach (['pgsql_remote', 'mysql', 'mariadb'] as $connName) {
            $opts = config("database.connections.{$connName}.options", []);
            $opts[PDO::ATTR_TIMEOUT] = 4;
            config(["database.connections.{$connName}.options" => $opts]);
            config(["database.connections.{$connName}.connect_timeout" => 4]);
        }
        config(['database.connections.sqlsrv.connect_timeout' => 4]);
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  array<int, array<string, mixed>>  $items
     * @return array{synced: int, remaining_items: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    private function syncSqlItems(array $cfg, array $items): array
    {
        $connName = $cfg['conn'];
        try {
            DB::purge($connName);
            $conn = DB::connection($connName);
            $conn->getPdo();
        } catch (Throwable $e) {
            return [
                'synced' => 0,
                'remaining_items' => $items,
                'summary' => [
                    'key' => $cfg['key'],
                    'label' => $cfg['label'],
                    'status' => 'offline',
                    'synced' => 0,
                    'failed' => 0,
                    'remaining' => count($items),
                    'error' => $e->getMessage(),
                ],
            ];
        }

        $synced = 0;
        $failed = 0;
        $remaining = [];
        $lastError = null;
        $colCache = [];

        if ($cfg['driver'] === 'mysql') {
            $conn->statement('SET FOREIGN_KEY_CHECKS=0');
        }

        try {
            foreach ($items as $item) {
                $resource = (string) ($item['resource'] ?? '');
                if (! isset($cfg['tables'][$resource])) {
                    continue;
                }
                [$table, $pkColumn] = $cfg['tables'][$resource];
                $rawRow = (array) ($item['row'] ?? []);
                if (empty($rawRow)) {
                    continue;
                }

                try {
                    if (! isset($colCache[$table])) {
                        $colCache[$table] = array_flip(Schema::connection($connName)->getColumnListing($table));
                    }
                    $validCols = $colCache[$table];
                    $row = array_intersect_key($rawRow, $validCols);
                    if (empty($row)) {
                        continue;
                    }

                    $pkVal = ($pkColumn && isset($row[$pkColumn])) ? $row[$pkColumn] : null;
                    if ($pkColumn && $pkVal !== null && $conn->table($table)->where($pkColumn, $pkVal)->exists()) {
                        $updateData = $row;
                        unset($updateData[$pkColumn]);
                        if (! empty($updateData)) {
                            $conn->table($table)->where($pkColumn, $pkVal)->update($updateData);
                        }
                    } else {
                        $conn->table($table)->insert($row);
                        if ($cfg['driver'] === 'pgsql' && $pkColumn) {
                            $safeTable = str_replace('"', '""', $table);
                            $safePk = str_replace('"', '""', $pkColumn);
                            try {
                                $conn->statement("SELECT setval(pg_get_serial_sequence('\"{$safeTable}\"', '{$safePk}'), COALESCE((SELECT MAX(\"{$safePk}\") FROM \"{$safeTable}\"), 1), true)");
                            } catch (Throwable) {
                            }
                        }
                    }
                    $synced++;
                } catch (Throwable $e) {
                    $failed++;
                    $lastError = $e->getMessage();
                    $remaining[] = $item;
                }
            }
        } finally {
            if ($cfg['driver'] === 'mysql') {
                try {
                    $conn->statement('SET FOREIGN_KEY_CHECKS=1');
                } catch (Throwable) {
                }
            }
        }

        return [
            'synced' => $synced,
            'remaining_items' => $remaining,
            'summary' => [
                'key' => $cfg['key'],
                'label' => $cfg['label'],
                'status' => $failed > 0 ? 'partial' : 'synced',
                'synced' => $synced,
                'failed' => $failed,
                'remaining' => count($remaining),
                'error' => $lastError,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $cfg
     * @param  array<int, array<string, mixed>>  $items
     * @return array{synced: int, remaining_items: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    private function syncSqlsrvItems(array $cfg, array $items): array
    {
        try {
            $this->welfare->query('SELECT 1 AS ok');
        } catch (Throwable $e) {
            return [
                'synced' => 0,
                'remaining_items' => $items,
                'summary' => [
                    'key' => $cfg['key'],
                    'label' => $cfg['label'],
                    'status' => 'offline',
                    'synced' => 0,
                    'failed' => 0,
                    'remaining' => count($items),
                    'error' => $e->getMessage(),
                ],
            ];
        }

        $synced = 0;
        $failed = 0;
        $remaining = [];
        $lastError = null;
        $colCache = [];

        foreach ($items as $item) {
            $resource = (string) ($item['resource'] ?? '');
            if (! isset($cfg['tables'][$resource])) {
                continue;
            }
            [$table, $pkColumn] = $cfg['tables'][$resource];
            $rawRow = (array) ($item['row'] ?? []);
            if (empty($rawRow)) {
                continue;
            }

            try {
                if (! isset($colCache[$table])) {
                    $bare = str_replace(['dbo.[', 'dbo.', ']'], '', $table);
                    $cols = $this->welfare->query(
                        'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = @s AND TABLE_NAME = @t',
                        ['s' => 'dbo', 't' => $bare]
                    );
                    $colCache[$table] = array_flip(array_map(fn (array $r) => (string) $r['COLUMN_NAME'], $cols));
                }

                $row = array_intersect_key($rawRow, $colCache[$table]);
                if (empty($row)) {
                    continue;
                }

                $pkVal = ($pkColumn && isset($row[$pkColumn])) ? $row[$pkColumn] : null;
                $exists = false;
                if ($pkColumn && $pkVal !== null) {
                    $cnt = $this->welfare->query("SELECT COUNT(*) AS c FROM {$table} WHERE [{$pkColumn}] = @pk", ['pk' => $pkVal]);
                    $exists = ((int) ($cnt[0]['c'] ?? 0)) > 0;
                }

                if ($exists) {
                    $sets = [];
                    $params = ['pk' => $pkVal];
                    foreach ($row as $col => $val) {
                        if ($col === $pkColumn) {
                            continue;
                        }
                        $pName = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $col);
                        $sets[] = "[{$col}] = @{$pName}";
                        $params[$pName] = $val;
                    }
                    if (! empty($sets)) {
                        $this->welfare->statement("UPDATE {$table} SET ".implode(', ', $sets)." WHERE [{$pkColumn}] = @pk", $params);
                    }
                } else {
                    $colsSql = implode(', ', array_map(fn ($c) => "[{$c}]", array_keys($row)));
                    $paramNames = [];
                    $params = [];
                    foreach ($row as $col => $val) {
                        $pName = preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $col);
                        $paramNames[] = '@'.$pName;
                        $params[$pName] = $val;
                    }
                    $insertSql = "INSERT INTO {$table} ({$colsSql}) VALUES (".implode(', ', $paramNames).')';
                    if ($pkColumn && $pkVal !== null) {
                        $insertSql = "SET IDENTITY_INSERT {$table} ON; {$insertSql}; SET IDENTITY_INSERT {$table} OFF;";
                    }
                    $this->welfare->statement($insertSql, $params);
                }

                $synced++;
            } catch (Throwable $e) {
                $failed++;
                $lastError = $e->getMessage();
                $remaining[] = $item;
            }
        }

        return [
            'synced' => $synced,
            'remaining_items' => $remaining,
            'summary' => [
                'key' => $cfg['key'],
                'label' => $cfg['label'],
                'status' => $failed > 0 ? 'partial' : 'synced',
                'synced' => $synced,
                'failed' => $failed,
                'remaining' => count($remaining),
                'error' => $lastError,
            ],
        ];
    }
}
