<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

class FullDatabaseBackupService
{
    /**
     * Parent-before-child table order for Local PostgreSQL (postgres).
     */
    public const PGSQL_LOCAL_TABLES = [
        'Organization' => 'Organization_Id',
        'Subject' => 'Subject_Id',
        'Child' => 'Child_Id',
        'Medical_Record' => 'Medical_Id',
        'Health_Appointment' => 'Appointment_Id',
        'Education_Record' => 'Education_Id',
        'Subject_Result' => null,
        'Welfare_FollowUp' => 'Followup_Id',
    ];

    /**
     * Parent-before-child resource order for Remote PostgreSQL (workshop2_izzah).
     */
    public const PGSQL_REMOTE_ORDER = [
        'item-category',
        'supplier',
        'inventory',
        'stock-receipt',
        'stock-issue',
    ];

    /**
     * Parent-before-child resource order for SQL Server (QUERY_DB).
     */
    public const SQLSRV_ORDER = [
        'user',
        'orphanage',
        'welfare-request',
        'request-item',
        'approval-history',
        'notification',
    ];

    /**
     * Parent-before-child resource order for MySQL (orphanage_system).
     */
    public const MYSQL_ORDER = [
        'staff',
        'volunteer',
        'duty',
        'duty-assignment',
        'qualification',
        'staff-qualification',
        'training',
        'training-record',
        'event',
        'event-registration',
        'volunteer-attendance',
    ];

    /**
     * Parent-before-child resource order for MariaDB (iowrms_db).
     */
    public const MARIADB_ORDER = [
        'donor',
        'donation',
        'donation-item',
        'donation-allocation',
        'donation-receipt',
    ];

    public function __construct(
        private CareRecords $care,
        private InventoryRecords $inventory,
        private WelfareRequestRecords $welfare,
        private StaffVolunteerRecords $staffVolunteer,
        private DonationRecords $donations,
    ) {}

    public function run(int $keepCount = 24, bool $zip = true, bool $onlineOnly = false): array
    {
        $startedAt = microtime(true);
        $keepCount = max(1, $keepCount);
        $timestamp = now()->format('Y-m-d_H-i-s');
        $hourlyRoot = database_path('backups/hourly');
        if (! is_dir($hourlyRoot)) {
            @mkdir($hourlyRoot, 0775, true);
        }

        $stagingDir = $hourlyRoot.DIRECTORY_SEPARATOR.'backup_'.$timestamp;
        if (! is_dir($stagingDir)) {
            @mkdir($stagingDir, 0775, true);
        }

        $this->applyShortTimeouts();

        try {
            app(OfflineSyncService::class)->syncAll();
        } catch (Throwable) {
        }

        $databases = [];

        $databases[] = $this->backupPgsqlLocal($stagingDir, $onlineOnly);

        $databases[] = $this->backupManagedDatabase(
            key: 'pgsql_remote',
            label: 'Remote PostgreSQL (workshop2_izzah)',
            databaseName: (string) config('database.connections.pgsql_remote.database', 'workshop2_izzah'),
            backupKey: InventoryRecords::BACKUP_KEY,
            defaults: InventoryRecords::defaultSnapshot(),
            order: self::PGSQL_REMOTE_ORDER,
            tableMeta: InventoryRecords::TABLES,
            dialect: 'pgsql',
            stagingDir: $stagingDir,
            onlineOnly: $onlineOnly,
            fetcher: function () {
                $conn = $this->inventory->db();
                $out = [];
                foreach (self::PGSQL_REMOTE_ORDER as $resource) {
                    [$table, $pk] = InventoryRecords::TABLES[$resource];
                    $q = $conn->table($table);
                    if ($pk) {
                        $q->orderBy($pk, 'asc');
                    }
                    $out[$resource] = $q->get()->map(fn ($r) => (array) $r)->all();
                }
                LocalBackupStore::write(InventoryRecords::BACKUP_KEY, $out);

                return [$out, $this->buildPgsqlRemoteSchema($conn)];
            },
            fallbackSchemaBuilder: fn () => $this->buildPgsqlRemoteSchema(null)
        );

        $databases[] = $this->backupManagedDatabase(
            key: 'sqlsrv',
            label: 'SQL Server (QUERY_DB)',
            databaseName: (string) config('database.connections.sqlsrv.database', 'QUERY_DB'),
            backupKey: WelfareRequestRecords::BACKUP_KEY,
            defaults: WelfareRequestRecords::defaultSnapshot(),
            order: self::SQLSRV_ORDER,
            tableMeta: WelfareRequestRecords::TABLES,
            dialect: 'sqlsrv',
            stagingDir: $stagingDir,
            onlineOnly: $onlineOnly,
            fetcher: function () {
                $batch = [];
                foreach (self::SQLSRV_ORDER as $resource) {
                    [$table, $key] = WelfareRequestRecords::TABLES[$resource];
                    $batch[] = [
                        'key' => $resource,
                        'sql' => "SELECT * FROM {$table} ORDER BY {$key} ASC",
                        'params' => (object) [],
                        'mode' => 'query',
                    ];
                }
                $res = $this->welfare->executePayload(['batch' => $batch]);
                $raw = $res['results'] ?? [];
                $out = [];
                foreach (self::SQLSRV_ORDER as $resource) {
                    [$table, $key] = WelfareRequestRecords::TABLES[$resource];
                    $val = $raw[$resource] ?? [];
                    if (is_array($val) && isset($val[$key])) {
                        $out[$resource] = [$val];
                    } elseif (is_array($val)) {
                        $out[$resource] = array_values($val);
                    } else {
                        $out[$resource] = [];
                    }
                }
                if (isset($out['user']) && is_array($out['user'])) {
                    $out['user'] = array_map(function ($r) {
                        if (is_array($r)) {
                            unset($r['Remember_Token']);
                        }

                        return $r;
                    }, $out['user']);
                }
                LocalBackupStore::write(WelfareRequestRecords::BACKUP_KEY, $out);

                return [$out, $this->buildSqlsrvSchema()];
            },
            fallbackSchemaBuilder: fn () => $this->buildSqlsrvSchema()
        );

        $databases[] = $this->backupManagedDatabase(
            key: 'mysql',
            label: 'MySQL (orphanage_system)',
            databaseName: (string) config('database.connections.mysql.database', 'orphanage_system'),
            backupKey: StaffVolunteerRecords::BACKUP_KEY,
            defaults: StaffVolunteerRecords::defaultSnapshot(),
            order: self::MYSQL_ORDER,
            tableMeta: StaffVolunteerRecords::TABLES,
            dialect: 'mysql',
            stagingDir: $stagingDir,
            onlineOnly: $onlineOnly,
            fetcher: function () {
                $conn = $this->staffVolunteer->db();
                $out = [];
                foreach (self::MYSQL_ORDER as $resource) {
                    [$table, $pk] = StaffVolunteerRecords::TABLES[$resource];
                    $q = $conn->table($table);
                    if ($pk) {
                        $q->orderBy($pk, 'asc');
                    }
                    $out[$resource] = $q->get()->map(fn ($r) => (array) $r)->all();
                }
                LocalBackupStore::write(StaffVolunteerRecords::BACKUP_KEY, $out);

                return [$out, $this->buildMysqlShowCreateSchema($conn, self::MYSQL_ORDER, StaffVolunteerRecords::TABLES, 'mysql')];
            },
            fallbackSchemaBuilder: fn () => $this->buildMysqlFallbackSchema()
        );

        $databases[] = $this->backupManagedDatabase(
            key: 'mariadb',
            label: 'MariaDB (iowrms_db)',
            databaseName: (string) config('database.connections.mariadb.database', 'iowrms_db'),
            backupKey: DonationRecords::BACKUP_KEY,
            defaults: DonationRecords::defaultSnapshot(),
            order: self::MARIADB_ORDER,
            tableMeta: DonationRecords::TABLES,
            dialect: 'mysql',
            stagingDir: $stagingDir,
            onlineOnly: $onlineOnly,
            fetcher: function () {
                $conn = $this->donations->db();
                $out = [];
                foreach (self::MARIADB_ORDER as $resource) {
                    [$table, $pk] = DonationRecords::TABLES[$resource];
                    $q = $conn->table($table);
                    if ($pk) {
                        $q->orderBy($pk, 'asc');
                    }
                    $out[$resource] = $q->get()->map(fn ($r) => (array) $r)->all();
                }
                LocalBackupStore::write(DonationRecords::BACKUP_KEY, $out);

                return [$out, $this->buildMysqlShowCreateSchema($conn, self::MARIADB_ORDER, DonationRecords::TABLES, 'mariadb')];
            },
            fallbackSchemaBuilder: fn () => $this->buildMariadbFallbackSchema()
        );

        $metaFiles = $this->backupMetaFiles($stagingDir);
        $uploadedFilesCount = $this->backupUploadedFiles($stagingDir);

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $manifest = [
            'created_at' => now()->toIso8601String(),
            'duration_ms' => $durationMs,
            'online_only' => $onlineOnly,
            'databases' => $databases,
            'meta_files' => $metaFiles,
            'uploaded_files_count' => $uploadedFilesCount,
        ];

        file_put_contents(
            $stagingDir.DIRECTORY_SEPARATOR.'manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        $archivePath = $stagingDir;
        $compressed = false;
        if ($zip && class_exists(ZipArchive::class)) {
            $zipPath = $stagingDir.'.zip';
            if ($this->compressDirectory($stagingDir, $zipPath)) {
                $this->deleteDirectory($stagingDir);
                $archivePath = $zipPath;
                $compressed = true;
            }
        }

        $prunedCount = $this->pruneOldBackups($hourlyRoot, $keepCount);
        $syncTargets = ($compressed && is_file($archivePath))
            ? $this->syncToCloudDirs($archivePath, $keepCount)
            : [];
        $sizeBytes = is_file($archivePath) ? (int) filesize($archivePath) : $this->directorySize($archivePath);

        $this->appendLog($archivePath, $databases, $uploadedFilesCount, $durationMs, $prunedCount);

        return [
            'created_at' => $manifest['created_at'],
            'archive_path' => $archivePath,
            'compressed' => $compressed,
            'size_bytes' => $sizeBytes,
            'duration_ms' => $durationMs,
            'databases' => $databases,
            'meta_files' => $metaFiles,
            'uploaded_files_count' => $uploadedFilesCount,
            'pruned_count' => $prunedCount,
            'sync_targets' => $syncTargets,
        ];
    }

    private function applyShortTimeouts(): void
    {
        foreach (['pgsql', 'pgsql_remote', 'mysql', 'mariadb'] as $connName) {
            $opts = config("database.connections.{$connName}.options", []);
            $opts[PDO::ATTR_TIMEOUT] = 4;
            config(["database.connections.{$connName}.options" => $opts]);
            config(["database.connections.{$connName}.connect_timeout" => 4]);
        }
        config(['database.connections.sqlsrv.connect_timeout' => 4]);
    }

    private function backupPgsqlLocal(string $stagingDir, bool $onlineOnly): array
    {
        $key = 'pgsql_local';
        $label = 'Local PostgreSQL (postgres)';
        $dbName = (string) config('database.connections.pgsql.database', 'postgres');
        $order = array_keys(self::PGSQL_LOCAL_TABLES);
        $data = [];
        $status = 'online';
        $source = 'live';
        $error = null;
        $schemaSql = '';

        try {
            $conn = DB::connection('pgsql');
            foreach (self::PGSQL_LOCAL_TABLES as $table => $pk) {
                $q = $conn->table($table);
                if ($pk) {
                    $q->orderBy($pk, 'asc');
                }
                $data[$table] = $q->get()->map(fn ($r) => (array) $r)->all();
            }
            $schemaSql = $this->buildPgsqlLocalSchema($conn);
            LocalBackupStore::write('pgsql_local_postgres', $data);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            if ($onlineOnly) {
                return [
                    'key' => $key,
                    'label' => $label,
                    'database_name' => $dbName,
                    'dialect' => 'pgsql',
                    'status' => 'skipped_offline',
                    'source' => 'skipped',
                    'tables' => 0,
                    'rows' => 0,
                    'order' => $order,
                    'error' => $error,
                ];
            }
            $status = 'offline_cached';
            $source = 'cached_fallback';
            $defaults = array_fill_keys($order, []);
            $data = LocalBackupStore::read('pgsql_local_postgres', $defaults);
            $schemaSql = $this->buildPgsqlLocalSchema(null);
        }

        $this->writeDatabaseDumpFiles(
            $stagingDir,
            $key,
            $dbName,
            $data,
            $order,
            fn (string $t) => $t,
            fn (string $t) => self::PGSQL_LOCAL_TABLES[$t] ?? null,
            'pgsql',
            $schemaSql
        );

        return $this->summarizeDb($key, $label, $dbName, 'pgsql', $status, $source, $data, $order, $error);
    }

    private function backupManagedDatabase(
        string $key,
        string $label,
        string $databaseName,
        string $backupKey,
        array $defaults,
        array $order,
        array $tableMeta,
        string $dialect,
        string $stagingDir,
        bool $onlineOnly,
        callable $fetcher,
        callable $fallbackSchemaBuilder
    ): array {
        $status = 'online';
        $source = 'live';
        $error = null;
        $schemaSql = '';

        try {
            [$data, $schemaSql] = $fetcher();
        } catch (\Throwable $e) {
            $error = $e->getMessage();
            if ($onlineOnly) {
                return [
                    'key' => $key,
                    'label' => $label,
                    'database_name' => $databaseName,
                    'dialect' => $dialect,
                    'status' => 'skipped_offline',
                    'source' => 'skipped',
                    'tables' => 0,
                    'rows' => 0,
                    'order' => $order,
                    'error' => $error,
                ];
            }
            $status = 'offline_cached';
            $source = 'cached_fallback';
            $data = LocalBackupStore::read($backupKey, $defaults);
            $schemaSql = $fallbackSchemaBuilder();
        }

        $this->writeDatabaseDumpFiles(
            $stagingDir,
            $key,
            $databaseName,
            $data,
            $order,
            fn (string $r) => $tableMeta[$r][0] ?? $r,
            fn (string $r) => $tableMeta[$r][1] ?? null,
            $dialect,
            $schemaSql
        );

        return $this->summarizeDb($key, $label, $databaseName, $dialect, $status, $source, $data, $order, $error);
    }

    private function summarizeDb(
        string $key,
        string $label,
        string $databaseName,
        string $dialect,
        string $status,
        string $source,
        array $data,
        array $order,
        ?string $error
    ): array {
        $tables = count($data);
        $rows = 0;
        foreach ($data as $list) {
            if (is_array($list)) {
                $rows += count($list);
            }
        }

        return [
            'key' => $key,
            'label' => $label,
            'database_name' => $databaseName,
            'dialect' => $dialect,
            'status' => $status,
            'source' => $source,
            'tables' => $tables,
            'rows' => $rows,
            'order' => $order,
            'error' => $error,
        ];
    }

    private function writeDatabaseDumpFiles(
        string $stagingDir,
        string $key,
        string $databaseName,
        array $data,
        array $order,
        callable $tableNameResolver,
        callable $pkResolver,
        string $dialect,
        string $schemaSql
    ): void {
        $dbDir = $stagingDir.DIRECTORY_SEPARATOR.'databases';
        if (! is_dir($dbDir)) {
            @mkdir($dbDir, 0775, true);
        }

        file_put_contents(
            $dbDir.DIRECTORY_SEPARATOR.$key.'.json',
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        file_put_contents($dbDir.DIRECTORY_SEPARATOR.$key.'.schema.sql', $schemaSql);

        $sqlLines = [
            "-- HopeHaven Full Recovery Script ({$key} / {$databaseName})",
            '-- Generated at: '.now()->toIso8601String(),
            '',
            '-- 1. Schema DDL (CREATE TABLE IF NOT EXISTS)',
            trim($schemaSql),
            '',
            '-- 2. Table Data (Parent-before-child order)',
        ];

        if ($dialect === 'mysql') {
            $sqlLines[] = 'SET FOREIGN_KEY_CHECKS=0;';
            $sqlLines[] = '';
        }

        $orderedKeys = array_values(array_unique(array_merge($order, array_keys($data))));
        foreach ($orderedKeys as $resource) {
            $rows = $data[$resource] ?? [];
            $tableName = $tableNameResolver((string) $resource);
            $pk = $pkResolver((string) $resource);
            $quotedTable = $this->quoteIdentifier($tableName, $dialect);
            $sqlLines[] = "-- Table: {$tableName} (".(is_array($rows) ? count($rows) : 0).' rows)';

            if (is_array($rows) && ! empty($rows)) {
                if ($dialect === 'sqlsrv' && $pk) {
                    $sqlLines[] = "SET IDENTITY_INSERT {$quotedTable} ON;";
                }
                foreach ($rows as $row) {
                    $arr = (array) $row;
                    if (empty($arr)) {
                        continue;
                    }
                    $cols = implode(', ', array_map(fn ($c) => $this->quoteIdentifier((string) $c, $dialect), array_keys($arr)));
                    $vals = implode(', ', array_map(fn ($v) => $this->quoteSqlValue($v), array_values($arr)));
                    $sqlLines[] = "INSERT INTO {$quotedTable} ({$cols}) VALUES ({$vals});";
                }
                if ($dialect === 'sqlsrv' && $pk) {
                    $sqlLines[] = "SET IDENTITY_INSERT {$quotedTable} OFF;";
                }
                if ($dialect === 'pgsql' && $pk) {
                    $qPk = str_replace("'", "''", $pk);
                    $sqlLines[] = "SELECT setval(pg_get_serial_sequence('\"{$tableName}\"', '{$qPk}'), COALESCE((SELECT MAX({$this->quoteIdentifier($pk, 'pgsql')}) FROM {$quotedTable}), 1), true) WHERE pg_get_serial_sequence('\"{$tableName}\"', '{$qPk}') IS NOT NULL;";
                }
            }
            $sqlLines[] = '';
        }

        if ($dialect === 'mysql') {
            $sqlLines[] = 'SET FOREIGN_KEY_CHECKS=1;';
        }

        file_put_contents($dbDir.DIRECTORY_SEPARATOR.$key.'.sql', implode(PHP_EOL, $sqlLines));
    }

    private function buildPgsqlLocalSchema(?ConnectionInterface $conn): string
    {
        return implode("\n\n", [
            'CREATE TABLE IF NOT EXISTS "Organization" ('."\n"
            .'    "Organization_Id" BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "Organization_Name" VARCHAR(150) NOT NULL,'."\n"
            .'    "Organization_Address" TEXT NOT NULL,'."\n"
            .'    "Organization_ConNum" VARCHAR(30) NOT NULL,'."\n"
            .'    "Organization_Email" VARCHAR(254) NOT NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "Subject" ('."\n"
            .'    "Subject_Id" BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "Subject_Name" VARCHAR(100) NOT NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "Child" ('."\n"
            .'    "Child_Id" BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "Child_Name" VARCHAR(150) NOT NULL,'."\n"
            .'    "Child_Date_Of_Birth" DATE NOT NULL,'."\n"
            .'    "Child_Gender" VARCHAR(20) NOT NULL,'."\n"
            .'    "Orphanage_Id" BIGINT NOT NULL,'."\n"
            .'    "Child_Photo_Path" VARCHAR(255) NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "Medical_Record" ('."\n"
            .'    "Medical_Id" BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "Medical_Diagnosis" TEXT NOT NULL,'."\n"
            .'    "Medical_Treatment" TEXT NULL,'."\n"
            .'    "Medical_Record_Date" DATE NOT NULL,'."\n"
            .'    "Child_Id" BIGINT NOT NULL REFERENCES "Child" ("Child_Id") ON DELETE CASCADE'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "Health_Appointment" ('."\n"
            .'    "Appointment_Id" BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "Appointment_Date" DATE NOT NULL,'."\n"
            .'    "Appointment_Purpose" TEXT NOT NULL,'."\n"
            .'    "Child_Id" BIGINT NOT NULL REFERENCES "Child" ("Child_Id") ON DELETE CASCADE'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "Education_Record" ('."\n"
            .'    "Education_Id" BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "Academic_Year" VARCHAR(9) NOT NULL,'."\n"
            .'    "Child_Attendance" INTEGER NULL,'."\n"
            .'    "Child_Id" BIGINT NOT NULL REFERENCES "Child" ("Child_Id") ON DELETE CASCADE,'."\n"
            .'    "Child_Result" NUMERIC NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "Subject_Result" ('."\n"
            .'    "Education_Id" BIGINT NOT NULL REFERENCES "Education_Record" ("Education_Id") ON DELETE CASCADE,'."\n"
            .'    "Subject_Id" BIGINT NOT NULL REFERENCES "Subject" ("Subject_Id") ON DELETE CASCADE,'."\n"
            .'    "Subject_Score" NUMERIC NULL,'."\n"
            .'    "Subject_Grade" VARCHAR(5) NULL,'."\n"
            .'    PRIMARY KEY ("Education_Id", "Subject_Id")'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "Welfare_FollowUp" ('."\n"
            .'    "Followup_Id" BIGINT GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "Followup_Date" DATE NOT NULL,'."\n"
            .'    "Followup_Remarks" TEXT NULL,'."\n"
            .'    "Child_Id" BIGINT NOT NULL REFERENCES "Child" ("Child_Id") ON DELETE CASCADE'."\n"
            .');',
        ]);
    }

    private function buildPgsqlRemoteSchema(?ConnectionInterface $conn): string
    {
        return implode("\n\n", [
            'CREATE TABLE IF NOT EXISTS "item_category" ('."\n"
            .'    "category_id" INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "category_name" VARCHAR(100) NOT NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "supplier" ('."\n"
            .'    "supplier_id" INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "supplier_name" VARCHAR(100) NOT NULL,'."\n"
            .'    "contact_number" VARCHAR(20) NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "inventory" ('."\n"
            .'    "item_id" INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "name" VARCHAR(100) NOT NULL,'."\n"
            .'    "quantity" INTEGER NOT NULL DEFAULT 0,'."\n"
            .'    "minimum_stock" INTEGER NOT NULL DEFAULT 5,'."\n"
            .'    "orphanage_id" INTEGER NULL,'."\n"
            .'    "category_id" INTEGER NULL REFERENCES "item_category" ("category_id") ON DELETE SET NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "stock_receipt" ('."\n"
            .'    "receipt_id" INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "quantity" INTEGER NOT NULL,'."\n"
            .'    "receipt_date" DATE NOT NULL,'."\n"
            .'    "supplier_id" INTEGER NULL REFERENCES "supplier" ("supplier_id") ON DELETE SET NULL,'."\n"
            .'    "item_id" INTEGER NOT NULL REFERENCES "inventory" ("item_id") ON DELETE CASCADE,'."\n"
            .'    "received_from" VARCHAR(100) NULL'."\n"
            .');',
            'CREATE TABLE IF NOT EXISTS "stock_issue" ('."\n"
            .'    "issue_id" INTEGER GENERATED BY DEFAULT AS IDENTITY PRIMARY KEY,'."\n"
            .'    "quantity" INTEGER NOT NULL,'."\n"
            .'    "issue_date" DATE NOT NULL,'."\n"
            .'    "purpose" VARCHAR(255) NULL,'."\n"
            .'    "item_id" INTEGER NOT NULL REFERENCES "inventory" ("item_id") ON DELETE CASCADE,'."\n"
            .'    "request_item_id" INTEGER NULL'."\n"
            .');',
        ]);
    }

    private function buildSqlsrvSchema(): string
    {
        return implode("\n\n", [
            "IF OBJECT_ID('dbo.[User]', 'U') IS NULL\nCREATE TABLE dbo.[User] (\n"
            ."    User_Id INT IDENTITY(1,1) PRIMARY KEY,\n"
            ."    Username NVARCHAR(100) NOT NULL,\n"
            ."    Role NVARCHAR(50) NOT NULL,\n"
            ."    Email NVARCHAR(254) NULL,\n"
            ."    Password NVARCHAR(255) NULL,\n"
            ."    Remember_Token NVARCHAR(100) NULL,\n"
            ."    Phone NVARCHAR(40) NULL\n"
            .");",
            "IF OBJECT_ID('dbo.Orphanage', 'U') IS NULL\nCREATE TABLE dbo.Orphanage (\n"
            ."    Orphanage_Id INT IDENTITY(1,1) PRIMARY KEY,\n"
            ."    Name NVARCHAR(150) NOT NULL,\n"
            ."    Address NVARCHAR(255) NOT NULL\n"
            .");",
            "IF OBJECT_ID('dbo.Welfare_Request', 'U') IS NULL\nCREATE TABLE dbo.Welfare_Request (\n"
            ."    Request_Id INT IDENTITY(1,1) PRIMARY KEY,\n"
            ."    Request_Date NVARCHAR(40) NULL,\n"
            ."    Status NVARCHAR(30) NOT NULL,\n"
            ."    Orphanage_Id INT NOT NULL,\n"
            ."    User_Id INT NOT NULL REFERENCES dbo.[User](User_Id)\n"
            .");",
            "IF OBJECT_ID('dbo.Request_Item', 'U') IS NULL\nCREATE TABLE dbo.Request_Item (\n"
            ."    Request_Item_Id INT IDENTITY(1,1) PRIMARY KEY,\n"
            ."    Request_Id INT NOT NULL REFERENCES dbo.Welfare_Request(Request_Id),\n"
            ."    Item_Id INT NOT NULL,\n"
            ."    Quantity_Requested INT NOT NULL,\n"
            ."    Quantity_Approved INT NULL,\n"
            ."    Quantity_Fulfilled INT NULL\n"
            .");",
            "IF OBJECT_ID('dbo.Approval_History', 'U') IS NULL\nCREATE TABLE dbo.Approval_History (\n"
            ."    Approval_Id INT IDENTITY(1,1) PRIMARY KEY,\n"
            ."    Decision NVARCHAR(50) NOT NULL,\n"
            ."    Decision_Date NVARCHAR(40) NULL,\n"
            ."    User_Id INT NOT NULL REFERENCES dbo.[User](User_Id),\n"
            ."    Request_Id INT NOT NULL REFERENCES dbo.Welfare_Request(Request_Id)\n"
            .");",
            "IF OBJECT_ID('dbo.Notification', 'U') IS NULL\nCREATE TABLE dbo.Notification (\n"
            ."    Notification_Id INT IDENTITY(1,1) PRIMARY KEY,\n"
            ."    Message NVARCHAR(500) NOT NULL,\n"
            ."    Status NVARCHAR(30) NOT NULL,\n"
            ."    User_Id INT NOT NULL REFERENCES dbo.[User](User_Id)\n"
            .");",
        ]);
    }

    private function buildMysqlShowCreateSchema(ConnectionInterface $conn, array $order, array $tableMeta, string $type): string
    {
        $ddls = [];
        foreach ($order as $resource) {
            $table = $tableMeta[$resource][0] ?? $resource;
            try {
                $row = $conn->selectOne("SHOW CREATE TABLE `{$table}`");
                $arr = $row ? (array) $row : [];
                $sql = $arr['Create Table'] ?? null;
                if (is_string($sql) && $sql !== '') {
                    $sql = preg_replace('/^CREATE TABLE\s+/i', 'CREATE TABLE IF NOT EXISTS ', $sql, 1);
                    $ddls[] = rtrim($sql, ';').';';
                }
            } catch (\Throwable) {
            }
        }

        if (count($ddls) === count($order)) {
            return implode("\n\n", $ddls);
        }

        return $type === 'mariadb' ? $this->buildMariadbFallbackSchema() : $this->buildMysqlFallbackSchema();
    }

    private function buildMysqlFallbackSchema(): string
    {
        return implode("\n\n", [
            "CREATE TABLE IF NOT EXISTS `staff` (\n  `Staff_Id` int NOT NULL AUTO_INCREMENT,\n  `Name` varchar(100) NOT NULL,\n  `Position` varchar(50) DEFAULT NULL,\n  `Contact_Number` varchar(20) DEFAULT NULL,\n  `Orphanage_Id` int DEFAULT NULL,\n  `User_Id` int DEFAULT NULL,\n  PRIMARY KEY (`Staff_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `volunteer` (\n  `Volunteer_Id` int NOT NULL AUTO_INCREMENT,\n  `Name` varchar(100) NOT NULL,\n  `Contact_Number` varchar(20) DEFAULT NULL,\n  `Email` varchar(100) DEFAULT NULL,\n  PRIMARY KEY (`Volunteer_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `duty` (\n  `Duty_Id` int NOT NULL AUTO_INCREMENT,\n  `Duty_name` varchar(100) NOT NULL,\n  PRIMARY KEY (`Duty_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `duty_assignment` (\n  `Staff_Id` int NOT NULL,\n  `Duty_Id` int NOT NULL,\n  `Assignment_date` date DEFAULT NULL,\n  PRIMARY KEY (`Staff_Id`,`Duty_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `qualification` (\n  `Qualification_id` int NOT NULL AUTO_INCREMENT,\n  `Qualification_name` varchar(100) NOT NULL,\n  `Resume_Path` varchar(255) DEFAULT NULL,\n  `Resume_Name` varchar(180) DEFAULT NULL,\n  `Resume_Uploaded_At` datetime DEFAULT NULL,\n  PRIMARY KEY (`Qualification_id`)\n);",
            "CREATE TABLE IF NOT EXISTS `staff_qualification` (\n  `Staff_Qualification_Id` int NOT NULL AUTO_INCREMENT,\n  `Year_Obtained` year DEFAULT NULL,\n  `Qualification_Id` int DEFAULT NULL,\n  `Staff_Id` int DEFAULT NULL,\n  PRIMARY KEY (`Staff_Qualification_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `training` (\n  `Training_Id` int NOT NULL AUTO_INCREMENT,\n  `Training_Name` varchar(120) NOT NULL,\n  `Training_Date` date DEFAULT NULL,\n  `Trainer_Name` varchar(100) DEFAULT NULL,\n  PRIMARY KEY (`Training_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `training_record` (\n  `Training_Record_Id` int NOT NULL AUTO_INCREMENT,\n  `Training_Id` int DEFAULT NULL,\n  `Staff_Id` int DEFAULT NULL,\n  `Volunteer_Id` int DEFAULT NULL,\n  `Completion_Date` date DEFAULT NULL,\n  `Status` varchar(30) DEFAULT NULL,\n  PRIMARY KEY (`Training_Record_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `event` (\n  `Event_ID` int NOT NULL AUTO_INCREMENT,\n  `Title` varchar(120) NOT NULL,\n  `Description` text,\n  `Event_Type` varchar(50) DEFAULT NULL,\n  `Location` varchar(150) DEFAULT NULL,\n  `Start_At` datetime DEFAULT NULL,\n  `End_At` datetime DEFAULT NULL,\n  `Capacity` int DEFAULT NULL,\n  `Status` varchar(30) DEFAULT NULL,\n  `User_Id` int DEFAULT NULL,\n  `Orphanage_ID` int DEFAULT NULL,\n  PRIMARY KEY (`Event_ID`)\n);",
            "CREATE TABLE IF NOT EXISTS `event_registration` (\n  `Event_Id` int NOT NULL,\n  `Volunteer_Id` int NOT NULL,\n  `Registered_At` datetime DEFAULT NULL,\n  `Status` varchar(30) DEFAULT NULL,\n  PRIMARY KEY (`Event_Id`,`Volunteer_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `volunteer_attendance` (\n  `Attendance_Id` int NOT NULL AUTO_INCREMENT,\n  `Activity` varchar(120) NOT NULL,\n  `Attendance_Date` date DEFAULT NULL,\n  `Event_Id` int DEFAULT NULL,\n  `Volunteer_Id` int DEFAULT NULL,\n  PRIMARY KEY (`Attendance_Id`)\n);",
        ]);
    }

    private function buildMariadbFallbackSchema(): string
    {
        return implode("\n\n", [
            "CREATE TABLE IF NOT EXISTS `donor` (\n  `Donor_Id` int NOT NULL AUTO_INCREMENT,\n  `Donor_name` varchar(120) NOT NULL,\n  `Contact_number` varchar(30) DEFAULT NULL,\n  `Email` varchar(120) DEFAULT NULL,\n  PRIMARY KEY (`Donor_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `donation` (\n  `Donation_Id` int NOT NULL AUTO_INCREMENT,\n  `Donation_Date` date NOT NULL,\n  `Donation_Type` varchar(50) NOT NULL,\n  `Amount` decimal(12,2) NOT NULL,\n  `Donor_Id` int NOT NULL,\n  PRIMARY KEY (`Donation_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `donation_item` (\n  `Donation_Item_Id` int NOT NULL AUTO_INCREMENT,\n  `Item_name` varchar(150) NOT NULL,\n  `Quantity` int NOT NULL,\n  `Donation_id` int NOT NULL,\n  PRIMARY KEY (`Donation_Item_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `donation_allocation` (\n  `Allocation_Id` int NOT NULL AUTO_INCREMENT,\n  `Donation_Item_Id` int NOT NULL,\n  `Orphanage_Id` int NOT NULL,\n  `Allocation_date` date NOT NULL,\n  `Quantity_Allocated` int NOT NULL,\n  PRIMARY KEY (`Allocation_Id`)\n);",
            "CREATE TABLE IF NOT EXISTS `donation_receipt` (\n  `Receipt_id` int NOT NULL AUTO_INCREMENT,\n  `Receipt_date` date NOT NULL,\n  `Receipt_reference` varchar(100) NOT NULL,\n  `Donation_Id` int NOT NULL,\n  PRIMARY KEY (`Receipt_id`)\n);",
        ]);
    }

    private function quoteIdentifier(string $name, string $dialect): string
    {
        $parts = explode('.', $name);
        $quoted = array_map(function ($part) use ($dialect) {
            $clean = trim($part, '[]"` ');

            return match ($dialect) {
                'mysql' => "`{$clean}`",
                'sqlsrv' => "[{$clean}]",
                default => "\"{$clean}\"",
            };
        }, $parts);

        return implode('.', $quoted);
    }

    private function quoteSqlValue(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (is_array($value) || is_object($value)) {
            $value = json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return "'".str_replace("'", "''", (string) $value)."'";
    }

    private function backupMetaFiles(string $stagingDir): array
    {
        $metaDir = $stagingDir.DIRECTORY_SEPARATOR.'meta';
        if (! is_dir($metaDir)) {
            @mkdir($metaDir, 0775, true);
        }

        $copied = [];
        foreach (['user_profiles.json', 'staff_resumes.json'] as $file) {
            $src = storage_path('app'.DIRECTORY_SEPARATOR.$file);
            if (is_file($src)) {
                @copy($src, $metaDir.DIRECTORY_SEPARATOR.$file);
                $copied[] = $file;
            }
        }

        return $copied;
    }

    private function backupUploadedFiles(string $stagingDir): int
    {
        $count = 0;
        foreach (['child-photos', 'staff-resumes'] as $folder) {
            $srcDir = storage_path('app'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.$folder);
            if (! is_dir($srcDir)) {
                continue;
            }
            $destDir = $stagingDir.DIRECTORY_SEPARATOR.'files'.DIRECTORY_SEPARATOR.$folder;
            if (! is_dir($destDir)) {
                @mkdir($destDir, 0775, true);
            }
            $items = scandir($srcDir) ?: [];
            foreach ($items as $item) {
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

    private function compressDirectory(string $sourceDir, string $zipPath): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }

        $rootLen = strlen(rtrim($sourceDir, DIRECTORY_SEPARATOR)) + 1;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($sourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $fullPath = $file->getRealPath();
            $relativePath = str_replace('\\', '/', substr($fullPath, $rootLen));
            $zip->addFile($fullPath, $relativePath);
        }

        return $zip->close();
    }

    private function pruneOldBackups(string $hourlyRoot, int $keepCount): int
    {
        $entries = [];
        foreach (scandir($hourlyRoot) ?: [] as $name) {
            if ($name === '.' || $name === '..' || ! str_starts_with($name, 'backup_')) {
                continue;
            }
            $full = $hourlyRoot.DIRECTORY_SEPARATOR.$name;
            $entries[] = [
                'path' => $full,
                'mtime' => (int) @filemtime($full),
                'name' => $name,
            ];
        }

        usort($entries, fn ($a, $b) => [$b['mtime'], $b['name']] <=> [$a['mtime'], $a['name']]);

        $pruned = 0;
        foreach (array_slice($entries, $keepCount) as $old) {
            if (is_dir($old['path'])) {
                $this->deleteDirectory($old['path']);
            } elseif (is_file($old['path'])) {
                @unlink($old['path']);
            }
            $pruned++;
        }

        return $pruned;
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

    private function directorySize(string $dir): int
    {
        if (! is_dir($dir)) {
            return 0;
        }
        $total = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $total += (int) $file->getSize();
            }
        }

        return $total;
    }

    private function appendLog(string $archivePath, array $databases, int $filesCount, int $durationMs, int $prunedCount): void
    {
        $summary = implode(', ', array_map(
            fn ($d) => "{$d['key']}:{$d['status']}({$d['rows']}r)",
            $databases
        ));
        $line = sprintf(
            "[%s] Backup saved -> %s | %s | files=%d | %dms | pruned=%d\n",
            now()->toDateTimeString(),
            basename($archivePath),
            $summary,
            $filesCount,
            $durationMs,
            $prunedCount
        );
        @file_put_contents(storage_path('logs'.DIRECTORY_SEPARATOR.'database-backups.log'), $line, FILE_APPEND);
    }

    /**
     * Copy the compressed backup ZIP into configured cloud sync folders (e.g. OneDrive / Google Drive).
     *
     * @return array<int, array{dir: string, path: ?string, status: string, pruned: int, error: ?string}>
     */
    private function syncToCloudDirs(string $archivePath, int $keepCount): array
    {
        $raw = (string) env('BACKUP_SYNC_DIR', '');
        if (trim($raw) === '') {
            return [];
        }

        $dirs = array_values(array_filter(array_map(
            fn ($p) => trim(trim($p), " \t\n\r\0\x0B\"'"),
            preg_split('/[;,]/', $raw) ?: []
        )));

        $results = [];
        foreach ($dirs as $dir) {
            try {
                if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                    throw new \RuntimeException("Unable to create sync directory: {$dir}");
                }

                $destPath = rtrim($dir, '\\/').DIRECTORY_SEPARATOR.basename($archivePath);
                if (! @copy($archivePath, $destPath)) {
                    throw new \RuntimeException("Failed to copy archive to {$destPath}");
                }

                $pruned = $this->pruneOldBackups($dir, $keepCount);
                $results[] = [
                    'dir' => $dir,
                    'path' => $destPath,
                    'status' => 'synced',
                    'pruned' => $pruned,
                    'error' => null,
                ];
            } catch (Throwable $e) {
                $results[] = [
                    'dir' => $dir,
                    'path' => null,
                    'status' => 'failed',
                    'pruned' => 0,
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }
}
