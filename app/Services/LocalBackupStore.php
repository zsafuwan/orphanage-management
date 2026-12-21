<?php

namespace App\Services;

class LocalBackupStore
{
    public const SYNCABLE_KEYS = [
        'sqlsrv_query_db',
        'pgsql_workshop2_izzah',
        'mysql_orphanage_system',
        'mariadb_iowrms_db',
    ];

    public static function path(string $databaseKey): string
    {
        $dir = database_path('backups/latest');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir.DIRECTORY_SEPARATOR.$databaseKey.'.json';
    }

    public static function read(string $databaseKey, array $defaults = []): array
    {
        $path = self::path($databaseKey);
        if (is_file($path)) {
            $raw = @file_get_contents($path);
            $decoded = $raw ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                return array_replace($defaults, $decoded);
            }
        }

        self::write($databaseKey, $defaults);

        return $defaults;
    }

    public static function write(string $databaseKey, array $snapshot): void
    {
        $normalized = [];
        foreach ($snapshot as $key => $rows) {
            if ($rows instanceof \Illuminate\Support\Collection) {
                $rows = $rows->map(fn ($r) => (array) $r)->values()->all();
            } elseif (is_array($rows)) {
                $rows = array_values(array_map(fn ($r) => (array) $r, $rows));
            } else {
                $rows = [];
            }
            $normalized[$key] = $rows;
        }

        @file_put_contents(
            self::path($databaseKey),
            json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    public static function upsert(string $databaseKey, string $resource, ?string $pkColumn, array $payload, ?int $recordId = null, array $defaults = [], bool $enqueue = true): array
    {
        $snapshot = self::read($databaseKey, $defaults);
        $rows = array_values(array_map(fn ($r) => (array) $r, $snapshot[$resource] ?? []));

        if ($pkColumn) {
            $targetId = $recordId ?? (isset($payload[$pkColumn]) ? (int) $payload[$pkColumn] : null);
            if ($targetId) {
                foreach ($rows as $idx => $existing) {
                    if ((int) ($existing[$pkColumn] ?? 0) === $targetId) {
                        $rows[$idx] = array_merge($existing, $payload, [$pkColumn => $targetId]);
                        $snapshot[$resource] = $rows;
                        self::write($databaseKey, $snapshot);
                        if ($enqueue) {
                            self::enqueueOfflineWrite($databaseKey, $resource, $pkColumn, $rows[$idx]);
                        }

                        return $rows[$idx];
                    }
                }
            }

            $maxId = 0;
            foreach ($rows as $existing) {
                $maxId = max($maxId, (int) ($existing[$pkColumn] ?? 0));
            }
            $newId = $targetId ?: ($maxId + 1);
            $newRow = array_merge([$pkColumn => $newId], $payload, [$pkColumn => $newId]);
            array_unshift($rows, $newRow);
            $snapshot[$resource] = $rows;
            self::write($databaseKey, $snapshot);
            if ($enqueue) {
                self::enqueueOfflineWrite($databaseKey, $resource, $pkColumn, $newRow);
            }

            return $newRow;
        }

        array_unshift($rows, $payload);
        $snapshot[$resource] = $rows;
        self::write($databaseKey, $snapshot);
        if ($enqueue) {
            self::enqueueOfflineWrite($databaseKey, $resource, null, $payload);
        }

        return $payload;
    }

    public static function queuePath(): string
    {
        $dir = database_path('backups');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir.DIRECTORY_SEPARATOR.'sync_queue.json';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function readQueue(): array
    {
        $path = self::queuePath();
        if (! is_file($path)) {
            return [];
        }

        $raw = @file_get_contents($path);
        $decoded = $raw ? json_decode($raw, true) : null;

        return is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $entries
     */
    public static function writeQueue(array $entries): void
    {
        @file_put_contents(
            self::queuePath(),
            json_encode(array_values($entries), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    public static function enqueueOfflineWrite(string $databaseKey, string $resource, ?string $pkColumn, array $row): void
    {
        if (! in_array($databaseKey, self::SYNCABLE_KEYS, true)) {
            return;
        }

        $entries = self::readQueue();
        $pkValue = ($pkColumn && isset($row[$pkColumn]) && $row[$pkColumn] !== '') ? (string) $row[$pkColumn] : null;
        $now = now()->toIso8601String();

        if ($pkValue !== null) {
            foreach ($entries as $idx => $existing) {
                if (
                    ($existing['database_key'] ?? null) === $databaseKey
                    && ($existing['resource'] ?? null) === $resource
                    && (string) ($existing['pk_value'] ?? '') === $pkValue
                ) {
                    $entries[$idx]['row'] = array_merge((array) ($existing['row'] ?? []), $row);
                    $entries[$idx]['updated_at'] = $now;
                    self::writeQueue($entries);

                    return;
                }
            }
        }

        $entries[] = [
            'id' => uniqid('sync_', true),
            'database_key' => $databaseKey,
            'resource' => $resource,
            'pk_column' => $pkColumn,
            'pk_value' => $pkValue,
            'row' => $row,
            'queued_at' => $now,
            'updated_at' => $now,
        ];

        self::writeQueue($entries);
    }

    public static function assertTcpReachable(string $connection, string $host, int $port, float $timeout = 1.5): void
    {
        $circuitKey = 'db_tcp_unreachable:'.$connection.':'.$host.':'.$port;
        if (\Illuminate\Support\Facades\Cache::has($circuitKey)) {
            throw new \RuntimeException("Database {$connection} temporarily unreachable at {$host}:{$port} (cached circuit).");
        }

        $fp = @fsockopen($host, $port, $errno, $errstr, $timeout);
        if (! is_resource($fp)) {
            \Illuminate\Support\Facades\Cache::put($circuitKey, true, 30);
            throw new \RuntimeException("Database {$connection} unreachable at {$host}:{$port} ({$errstr}).");
        }
        @fclose($fp);
    }

    public static function findOrCreateBy(string $databaseKey, string $resource, string $pkColumn, string $matchColumn, string $matchValue, array $insertPayload, array $defaults = []): array
    {
        $snapshot = self::read($databaseKey, $defaults);
        $rows = array_values(array_map(fn ($r) => (array) $r, $snapshot[$resource] ?? []));

        foreach ($rows as $existing) {
            if (mb_strtolower(trim((string) ($existing[$matchColumn] ?? ''))) === mb_strtolower(trim($matchValue))) {
                return $existing;
            }
        }

        return self::upsert($databaseKey, $resource, $pkColumn, $insertPayload, null, $defaults);
    }
}
