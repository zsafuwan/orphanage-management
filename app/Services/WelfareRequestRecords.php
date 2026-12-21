<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PDO;
use RuntimeException;

class WelfareRequestRecords
{
    public const TABLES = [
        'approval-history' => [
            'dbo.Approval_History',
            'Approval_Id',
            [
                'Decision' => 'required|string|max:50',
                'Decision_Date' => 'nullable|string',
                'User_Id' => 'required|integer|min:1',
                'Request_Id' => 'required|integer|min:1',
            ],
        ],
        'notification' => [
            'dbo.Notification',
            'Notification_Id',
            [
                'Message' => 'required|string|max:500',
                'Status' => 'required|string|max:30',
                'User_Id' => 'required|integer|min:1',
            ],
        ],
        'orphanage' => [
            'dbo.Orphanage',
            'Orphanage_Id',
            [
                'Name' => 'required|string|max:150',
                'Address' => 'required|string|max:255',
            ],
        ],
        'request-item' => [
            'dbo.Request_Item',
            'Request_Item_Id',
            [
                'Request_Id' => 'required|integer|min:1',
                'Item_Id' => 'required|integer|min:1',
                'Quantity_Requested' => 'required|integer|min:1',
                'Quantity_Approved' => 'nullable|integer|min:0',
                'Quantity_Fulfilled' => 'nullable|integer|min:0',
            ],
        ],
        'user' => [
            'dbo.[User]',
            'User_Id',
            [
                'Username' => 'required|string|max:100',
                'Role' => 'required|string|max:50',
            ],
        ],
        'welfare-request' => [
            'dbo.Welfare_Request',
            'Request_Id',
            [
                'Request_Date' => 'nullable|string',
                'Status' => 'required|string|max:30',
                'Orphanage_Id' => 'required|integer|min:1',
                'User_Id' => 'required|integer|min:1',
            ],
        ],
    ];

    public function connectionString(): string
    {
        $host = config('database.connections.sqlsrv.host', env('SQLSRV_HOST', '10.213.198.248'));
        $port = config('database.connections.sqlsrv.port', env('SQLSRV_PORT', '1433'));
        $database = config('database.connections.sqlsrv.database', env('SQLSRV_DATABASE', 'QUERY_DB'));
        $username = config('database.connections.sqlsrv.username', env('SQLSRV_USERNAME', 'QueryGroup_User'));
        $password = config('database.connections.sqlsrv.password', env('SQLSRV_PASSWORD', 'QG_StrongPass2026!'));
        $timeout = max(1, (int) config('database.connections.sqlsrv.connect_timeout', env('SQLSRV_TIMEOUT', 4)));

        return "Server={$host},{$port};Database={$database};User Id={$username};Password={$password};TrustServerCertificate=True;Connection Timeout={$timeout};";
    }

    public function definition(string $resource): array
    {
        abort_unless(isset(self::TABLES[$resource]), 404);

        return self::TABLES[$resource];
    }

    public function rules(string $resource): array
    {
        return $this->definition($resource)[2];
    }

    private ?PDO $pdo = null;

    public function getPdoConnection(): ?PDO
    {
        if ($this->pdo) {
            return $this->pdo;
        }

        if (! in_array('sqlsrv', PDO::getAvailableDrivers(), true)) {
            return null;
        }

        $host = config('database.connections.sqlsrv.host', env('SQLSRV_HOST', '10.213.198.248'));
        $port = config('database.connections.sqlsrv.port', env('SQLSRV_PORT', '1433'));
        $database = config('database.connections.sqlsrv.database', env('SQLSRV_DATABASE', 'QUERY_DB'));
        $username = config('database.connections.sqlsrv.username', env('SQLSRV_USERNAME', 'QueryGroup_User'));
        $password = config('database.connections.sqlsrv.password', env('SQLSRV_PASSWORD', 'QG_StrongPass2026!'));
        $timeout = max(1, (int) config('database.connections.sqlsrv.connect_timeout', env('SQLSRV_TIMEOUT', 4)));

        foreach (array_unique([$host, '127.0.0.1', 'localhost', 'host.docker.internal']) as $candidateHost) {
            try {
                $loginTimeout = $candidateHost === $host ? $timeout : 2;
                $dsn = "sqlsrv:Server={$candidateHost},{$port};Database={$database};TrustServerCertificate=1;LoginTimeout={$loginTimeout}";
                $pdo = new PDO($dsn, $username, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
                $this->pdo = $pdo;

                return $this->pdo;
            } catch (\Throwable $e) {
                continue;
            }
        }

        return null;
    }

    private function executeViaPdo(PDO $pdo, string $sql, array $params = [], string $mode = 'query'): mixed
    {
        $pdoSql = $sql;
        $bindings = [];
        foreach ($params as $key => $val) {
            $cleanKey = ltrim((string) $key, '@');
            $pdoSql = preg_replace('/@'.preg_quote($cleanKey, '/').'\b/', ':'.$cleanKey, $pdoSql);
            $bindings[':'.$cleanKey] = $val;
        }

        $stmt = $pdo->prepare($pdoSql);
        $stmt->execute($bindings);

        if ($mode === 'nonquery') {
            return $stmt->rowCount();
        }
        if ($mode === 'scalar') {
            return $stmt->fetchColumn();
        }

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function resolvePowerShellBinary(): ?string
    {
        $candidates = [
            'powershell.exe',
            '/mnt/c/Windows/System32/WindowsPowerShell/v1.0/powershell.exe',
            'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
            'pwsh',
            'powershell',
        ];

        foreach ($candidates as $bin) {
            if (str_contains($bin, '/') || str_contains($bin, '\\')) {
                if (is_file($bin)) {
                    return $bin;
                }
                continue;
            }

            $checkCmd = DIRECTORY_SEPARATOR === '\\'
                ? "where {$bin} 2>NUL"
                : "command -v {$bin} 2>/dev/null";
            $found = trim((string) @shell_exec($checkCmd));
            if ($found !== '') {
                return strtok($found, "\r\n");
            }
        }

        return null;
    }

    private function toWindowsPathIfWsl(string $path, string $psBinary): string
    {
        if (DIRECTORY_SEPARATOR === '/' && str_ends_with(strtolower($psBinary), '.exe') && str_starts_with($path, '/mnt/')) {
            if (preg_match('#^/mnt/([a-zA-Z])/(.*)$#', $path, $m)) {
                return strtoupper($m[1]).':\\'.str_replace('/', '\\', $m[2]);
            }
        }

        return $path;
    }

    public function executePayload(array $payload): array
    {
        $host = (string) config('database.connections.sqlsrv.host', env('SQLSRV_HOST', '10.213.198.248'));
        $port = (int) config('database.connections.sqlsrv.port', env('SQLSRV_PORT', 1433));

        if (Cache::has('sqlsrv_unreachable_circuit')) {
            throw new RuntimeException("SQL Server temporarily unreachable at {$host}:{$port} (cached circuit).");
        }

        $probeHosts = in_array($host, ['127.0.0.1', 'localhost'], true)
            ? [$host, 'host.docker.internal']
            : [$host];

        $reachable = false;
        $lastErr = '';
        foreach ($probeHosts as $probeHost) {
            $fp = @fsockopen($probeHost, $port, $errno, $errstr, 1.5);
            if (is_resource($fp)) {
                @fclose($fp);
                $reachable = true;
                break;
            }
            $lastErr = (string) $errstr;
        }

        if (! $reachable) {
            Cache::put('sqlsrv_unreachable_circuit', true, 30);
            throw new RuntimeException("SQL Server unreachable at {$host}:{$port} ({$lastErr}).");
        }

        // 1. Use native PHP pdo_sqlsrv whenever available (Linux/macOS/WSL/Windows with sqlsrv driver)
        $pdo = $this->getPdoConnection();
        if ($pdo) {
            if (! empty($payload['batch'])) {
                $results = [];
                foreach ($payload['batch'] as $q) {
                    $qParams = isset($q['params']) ? (array) $q['params'] : [];
                    $results[$q['key']] = $this->executeViaPdo($pdo, $q['sql'], $qParams, $q['mode'] ?? 'query');
                }

                return ['ok' => true, 'results' => $results];
            }

            $params = isset($payload['params']) ? (array) $payload['params'] : [];
            $res = $this->executeViaPdo($pdo, $payload['sql'], $params, $payload['mode'] ?? 'query');

            return ['ok' => true, 'result' => $res];
        }

        // 2. Fallback to PowerShell .NET SqlClient runner (Windows / WSL without pdo_sqlsrv)
        $psBinary = $this->resolvePowerShellBinary();
        if (! $psBinary) {
            throw new RuntimeException('SQL Server driver (pdo_sqlsrv) or PowerShell runner is not available in this environment.');
        }

        $payload['connStr'] = $this->connectionString();
        $runnerPath = app_path('Services/sqlsrv_runner.ps1');
        $tempDir = storage_path('app');
        if (! is_dir($tempDir)) {
            @mkdir($tempDir, 0775, true);
        }
        $cutoff = time() - 300;
        foreach (glob($tempDir.DIRECTORY_SEPARATOR.'sqlsrv_payload_*.json') ?: [] as $staleFile) {
            if (@filemtime($staleFile) !== false && @filemtime($staleFile) < $cutoff) {
                @unlink($staleFile);
            }
        }
        $tempFile = $tempDir.DIRECTORY_SEPARATOR.'sqlsrv_payload_'.uniqid('', true).'.json';

        file_put_contents($tempFile, json_encode($payload, JSON_UNESCAPED_UNICODE));

        try {
            $argRunner = $this->toWindowsPathIfWsl($runnerPath, $psBinary);
            $argPayload = $this->toWindowsPathIfWsl($tempFile, $psBinary);
            $cmd = sprintf(
                '%s -NoProfile -ExecutionPolicy Bypass -File %s -PayloadFile %s 2>&1',
                escapeshellarg($psBinary),
                escapeshellarg($argRunner),
                escapeshellarg($argPayload)
            );
            $output = shell_exec($cmd);
        } finally {
            @unlink($tempFile);
        }

        if (! $output) {
            throw new RuntimeException('No response from SQL Server runner.');
        }

        $jsonStart = strpos($output, '{');
        if ($jsonStart !== false) {
            $output = substr($output, $jsonStart);
        }

        $decoded = json_decode(trim($output), true);
        if (! is_array($decoded) || empty($decoded['ok'])) {
            $msg = is_array($decoded) && isset($decoded['error']) ? $decoded['error'] : trim($output);
            throw new RuntimeException('SQL Server query error: '.$msg);
        }

        return $decoded;
    }

    public function query(string $sql, array $params = []): array
    {
        $res = $this->executePayload([
            'sql' => $sql,
            'params' => (object) $params,
            'mode' => 'query',
        ]);

        $rows = $res['result'] ?? [];
        if (isset($rows['Approval_Id']) || isset($rows['Item_Id']) || isset($rows['Notification_Id']) || isset($rows['Orphanage_Id']) || isset($rows['Request_Item_Id']) || isset($rows['User_Id']) || isset($rows['Request_Id'])) {
            return [$rows];
        }

        return is_array($rows) ? array_values($rows) : [];
    }

    public function scalar(string $sql, array $params = []): mixed
    {
        $res = $this->executePayload([
            'sql' => $sql,
            'params' => (object) $params,
            'mode' => 'scalar',
        ]);

        return $res['result'] ?? null;
    }

    public function statement(string $sql, array $params = []): int
    {
        $res = $this->executePayload([
            'sql' => $sql,
            'params' => (object) $params,
            'mode' => 'nonquery',
        ]);

        return (int) ($res['result'] ?? 0);
    }

    public const BACKUP_KEY = 'sqlsrv_query_db';
    public const SNAPSHOT_CACHE_KEY = 'snapshot_cache:welfare_v1';

    public static function forgetSnapshotCache(): void
    {
        Cache::forget(self::SNAPSHOT_CACHE_KEY);
    }

    public static function defaultSnapshot(): array
    {
        return [
            'approval-history' => [
                ['Approval_Id' => 1, 'Decision' => 'Director Approved', 'Decision_Date' => '2026-11-20 09:30:00', 'User_Id' => 3, 'Request_Id' => 2],
                ['Approval_Id' => 2, 'Decision' => 'Admin Approved', 'Decision_Date' => '2026-11-20 10:30:00', 'User_Id' => 1, 'Request_Id' => 2],
                ['Approval_Id' => 3, 'Decision' => 'Director Approved', 'Decision_Date' => '2026-11-20 11:00:00', 'User_Id' => 3, 'Request_Id' => 3],
            ],
            'inventory' => [
                ['Item_Id' => 1, 'Name' => 'Beras 10KG', 'Quantity' => 50, 'Minimum_Stock' => 10, 'Orphanage_Id' => 1, 'Category_Id' => null],
                ['Item_Id' => 2, 'Name' => 'Minyak Masak 5KG', 'Quantity' => 30, 'Minimum_Stock' => 5, 'Orphanage_Id' => 1, 'Category_Id' => null],
                ['Item_Id' => 3, 'Name' => 'Susu Tepung', 'Quantity' => 20, 'Minimum_Stock' => 5, 'Orphanage_Id' => 2, 'Category_Id' => null],
                ['Item_Id' => 4, 'Name' => 'Baju Sekolah', 'Quantity' => 40, 'Minimum_Stock' => 10, 'Orphanage_Id' => 2, 'Category_Id' => null],
            ],
            'notification' => [
                ['Notification_Id' => 1, 'Message' => 'Your welfare request is pending.', 'Status' => 'Unread', 'User_Id' => 2],
                ['Notification_Id' => 2, 'Message' => 'Your welfare request has been approved.', 'Status' => 'Read', 'User_Id' => 3],
                ['Notification_Id' => 3, 'Message' => 'New welfare request submitted.', 'Status' => 'Unread', 'User_Id' => 4],
            ],
            'orphanage' => [
                ['Orphanage_Id' => 1, 'Name' => 'Rumah Anak Yatim Kasih', 'Address' => 'Melaka'],
                ['Orphanage_Id' => 2, 'Name' => 'Rumah Kebajikan Harapan', 'Address' => 'Kuala Lumpur'],
            ],
            'request-item' => [
                ['Request_Item_Id' => 1, 'Request_Id' => 1, 'Item_Id' => 1, 'Quantity_Requested' => 10, 'Quantity_Approved' => 0, 'Quantity_Fulfilled' => 0],
                ['Request_Item_Id' => 2, 'Request_Id' => 2, 'Item_Id' => 2, 'Quantity_Requested' => 5, 'Quantity_Approved' => 5, 'Quantity_Fulfilled' => 5],
                ['Request_Item_Id' => 3, 'Request_Id' => 3, 'Item_Id' => 3, 'Quantity_Requested' => 8, 'Quantity_Approved' => 0, 'Quantity_Fulfilled' => 0],
                ['Request_Item_Id' => 4, 'Request_Id' => 4, 'Item_Id' => 4, 'Quantity_Requested' => 12, 'Quantity_Approved' => 10, 'Quantity_Fulfilled' => 5],
            ],
            'user' => [
                ['User_Id' => 1, 'Username' => 'admin01', 'Role' => 'Admin'],
                ['User_Id' => 2, 'Username' => 'staff01', 'Role' => 'Staff'],
                ['User_Id' => 3, 'Username' => 'manager01', 'Role' => 'Manager'],
                ['User_Id' => 4, 'Username' => 'staff02', 'Role' => 'Staff'],
            ],
            'welfare-request' => [
                ['Request_Id' => 1, 'Request_Date' => '2026-11-19 09:30:00', 'Status' => 'Pending Director', 'Orphanage_Id' => 1, 'User_Id' => 2],
                ['Request_Id' => 2, 'Request_Date' => '2026-11-19 09:30:00', 'Status' => 'Approved', 'Orphanage_Id' => 2, 'User_Id' => 3],
                ['Request_Id' => 3, 'Request_Date' => '2026-11-19 09:30:00', 'Status' => 'Pending Admin', 'Orphanage_Id' => 1, 'User_Id' => 4],
                ['Request_Id' => 4, 'Request_Date' => '2026-11-19 09:35:00', 'Status' => 'Pending Director', 'Orphanage_Id' => 1, 'User_Id' => 2],
            ],
        ];
    }

    public function snapshot(bool $fresh = false): array
    {
        if (! $fresh) {
            $cached = Cache::get(self::SNAPSHOT_CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
        }

        try {
            $batch = [];
            foreach (self::TABLES as $resource => [$table, $key]) {
                $batch[] = [
                    'key' => $resource,
                    'sql' => "SELECT * FROM {$table} ORDER BY {$key} DESC",
                    'params' => (object) [],
                    'mode' => 'query',
                ];
            }

            $res = $this->executePayload(['batch' => $batch]);
            $results = $res['results'] ?? [];

            foreach (self::TABLES as $resource => [$table, $key]) {
                $val = $results[$resource] ?? [];
                if (is_array($val) && isset($val[$key])) {
                    $results[$resource] = [$val];
                } elseif (! is_array($val)) {
                    $results[$resource] = [];
                } else {
                    $results[$resource] = array_values($val);
                }
            }

            if (isset($results['user']) && is_array($results['user'])) {
                $results['user'] = $this->enrichUsersWithOrphanageMeta(
                    $results['user'],
                    $results['orphanage'] ?? [],
                    $results['notification'] ?? []
                );
            }

            $results['inventory'] = $this->loadRemoteInventoryForWelfare();

            LocalBackupStore::write(self::BACKUP_KEY, $results);
            Cache::put(self::SNAPSHOT_CACHE_KEY, $results, 30);

            return $results;
        } catch (\Throwable $e) {
            $fallback = LocalBackupStore::read(self::BACKUP_KEY, self::defaultSnapshot());
            if (isset($fallback['user']) && is_array($fallback['user'])) {
                $fallback['user'] = $this->enrichUsersWithOrphanageMeta(
                    $fallback['user'],
                    $fallback['orphanage'] ?? [],
                    $fallback['notification'] ?? []
                );
            }
            if (empty($fallback['inventory'])) {
                $fallback['inventory'] = $this->loadRemoteInventoryForWelfare();
            }

            return $fallback;
        }
    }

    private function enrichUsersWithOrphanageMeta(array $users, array $orphanages, array $notifications): array
    {
        $priorBackup = LocalBackupStore::read(self::BACKUP_KEY, self::defaultSnapshot());
        $priorByUserId = [];
        foreach ($priorBackup['user'] ?? [] as $pu) {
            $pid = (int) ($pu['User_Id'] ?? 0);
            if ($pid > 0) {
                $priorByUserId[$pid] = $pu;
            }
        }

        $homeById = [];
        $homeByLowerName = [];
        foreach ($orphanages as $h) {
            $hid = (int) ($h['Orphanage_Id'] ?? 0);
            $hname = trim((string) ($h['Name'] ?? $h['Orphanage_Name'] ?? ''));
            if ($hid > 0) {
                $homeById[$hid] = $hname;
            }
            if ($hname !== '') {
                $homeByLowerName[strtolower($hname)] = ['id' => $hid, 'name' => $hname];
            }
        }

        $notifOrphByUserId = [];
        foreach ($notifications as $n) {
            $nuid = (int) ($n['User_Id'] ?? 0);
            $msg = (string) ($n['Message'] ?? '');
            if ($nuid > 0 && ! isset($notifOrphByUserId[$nuid]) && preg_match('/Orphanage:\s*(.+)$/i', $msg, $m)) {
                $candidate = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', trim($m[1])));
                if ($candidate !== '') {
                    $notifOrphByUserId[$nuid] = $candidate;
                }
            }
        }

        $profileMeta = [];
        $profilePath = storage_path('app/user_profiles.json');
        if (file_exists($profilePath)) {
            $decoded = json_decode((string) file_get_contents($profilePath), true);
            if (is_array($decoded)) {
                $profileMeta = $decoded;
            }
        }

        return array_map(function ($row) use ($priorByUserId, $homeById, $homeByLowerName, $notifOrphByUserId, $profileMeta) {
            if (! is_array($row)) {
                return $row;
            }
            unset($row['Password'], $row['Remember_Token']);

            $uid = (int) ($row['User_Id'] ?? 0);
            $prior = $priorByUserId[$uid] ?? [];
            $orphId = isset($row['Orphanage_Id']) && (int) $row['Orphanage_Id'] > 0
                ? (int) $row['Orphanage_Id']
                : (isset($prior['Orphanage_Id']) && (int) $prior['Orphanage_Id'] > 0 ? (int) $prior['Orphanage_Id'] : null);
            $orphName = ! empty($row['Orphanage_Name'])
                ? trim((string) $row['Orphanage_Name'])
                : (! empty($prior['Orphanage_Name']) ? trim((string) $prior['Orphanage_Name']) : null);

            if ($orphName === null && isset($notifOrphByUserId[$uid])) {
                $orphName = $notifOrphByUserId[$uid];
            }
            if ($orphName === null && strcasecmp((string) ($row['Role'] ?? ''), 'Director') === 0) {
                $aff = trim((string) ($profileMeta[(string) $uid]['affiliation'] ?? ''));
                if ($aff !== '' && ! in_array($aff, ['HopeHaven Orphanage', 'Unassigned Orphanage'], true)) {
                    $orphName = $aff;
                }
            }

            if ($orphId !== null && isset($homeById[$orphId]) && $homeById[$orphId] !== '') {
                $orphName = $homeById[$orphId];
            } elseif ($orphId === null && $orphName !== null && isset($homeByLowerName[strtolower($orphName)])) {
                $matched = $homeByLowerName[strtolower($orphName)];
                $orphId = $matched['id'];
                $orphName = $matched['name'];
            }

            if ($orphId !== null && $orphId > 0) {
                $row['Orphanage_Id'] = $orphId;
            }
            if ($orphName !== null && $orphName !== '') {
                $row['Orphanage_Name'] = $orphName;
            }

            return $row;
        }, $users);
    }

    private function loadRemoteInventoryForWelfare(): array
    {
        try {
            $snap = LocalBackupStore::read(InventoryRecords::BACKUP_KEY, InventoryRecords::defaultSnapshot());
            $rows = $snap['inventory'] ?? [];

            return array_values(array_map(function ($row) {
                $r = (array) $row;

                return [
                    'Item_Id' => (int) ($r['item_id'] ?? $r['Item_Id'] ?? 0),
                    'Name' => (string) ($r['name'] ?? $r['Name'] ?? ''),
                    'Quantity' => (int) ($r['quantity'] ?? $r['Quantity'] ?? 0),
                    'Minimum_Stock' => (int) ($r['minimum_stock'] ?? $r['Minimum_Stock'] ?? 0),
                    'Orphanage_Id' => isset($r['orphanage_id']) ? (int) $r['orphanage_id'] : (isset($r['Orphanage_Id']) ? (int) $r['Orphanage_Id'] : null),
                    'Category_Id' => isset($r['category_id']) ? (int) $r['category_id'] : (isset($r['Category_Id']) ? (int) $r['Category_Id'] : null),
                ];
            }, $rows));
        } catch (\Throwable) {
            return [];
        }
    }

    public function findOrCreateUser(string $username, string $role = 'Staff'): array
    {
        if (auth()->check() && (int) auth()->id() > 0) {
            $authUser = $this->findUserById((int) auth()->id());
            if ($authUser) {
                return $authUser;
            }
        }

        $username = mb_substr(trim($username), 0, 100);
        $role = mb_substr(trim($role), 0, 50);
        $baseName = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $username));

        $rows = $this->query(
            'SELECT TOP 1 * FROM dbo.[User] WHERE LOWER(Username) = LOWER(@Username) OR LOWER(Username) = LOWER(@BaseName) OR LOWER(Username) LIKE LOWER(@BaseLike)',
            [
                'Username' => $username,
                'BaseName' => $baseName !== '' ? $baseName : $username,
                'BaseLike' => ($baseName !== '' ? $baseName : $username).' (%',
            ]
        );

        if (! empty($rows)) {
            return $rows[0];
        }

        // Fall back to an existing registered account with the same role instead of creating a duplicate ghost user
        $byRole = $this->query(
            'SELECT TOP 1 * FROM dbo.[User] WHERE LOWER(Role) = LOWER(@Role) ORDER BY User_Id ASC',
            ['Role' => $role]
        );
        if (! empty($byRole)) {
            return $byRole[0];
        }

        $rows = $this->query(
            'INSERT INTO dbo.[User] (Username, Role) OUTPUT INSERTED.* VALUES (@Username, @Role)',
            ['Username' => $username, 'Role' => $role]
        );

        return $rows[0];
    }

    public function ensureAuthColumns(): bool
    {
        if ($this->hasAuthColumns()) {
            return true;
        }

        $sql = <<<'SQL'
IF COL_LENGTH('dbo.[User]', 'Email') IS NULL
    ALTER TABLE dbo.[User] ADD Email NVARCHAR(254) NULL;
IF COL_LENGTH('dbo.[User]', 'Password') IS NULL
    ALTER TABLE dbo.[User] ADD Password NVARCHAR(255) NULL;
IF COL_LENGTH('dbo.[User]', 'Remember_Token') IS NULL
    ALTER TABLE dbo.[User] ADD Remember_Token NVARCHAR(100) NULL;
SQL;
        $this->statement($sql);
        Cache::forget('sqlsrv_login_accounts_ready');

        return true;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function backupUsers(): array
    {
        $snapshot = LocalBackupStore::read(self::BACKUP_KEY, self::defaultSnapshot());
        $users = $snapshot['user'] ?? [];

        return is_array($users) ? array_values(array_filter($users, 'is_array')) : [];
    }

    public function hasAuthColumns(): bool
    {
        try {
            $rows = $this->query(
                "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = 'dbo' AND TABLE_NAME = 'User'"
            );
            $cols = array_map(fn (array $r) => strtolower((string) ($r['COLUMN_NAME'] ?? '')), $rows);

            foreach (['user_id', 'username', 'role', 'email', 'password'] as $required) {
                if (! in_array($required, $cols, true)) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable) {
            foreach ($this->backupUsers() as $u) {
                if (! empty($u['Email']) && ! empty($u['Password'])) {
                    return true;
                }
            }

            return false;
        }
    }

    public function findUserById(int $userId): ?array
    {
        try {
            $rows = $this->query(
                'SELECT TOP 1 * FROM dbo.[User] WHERE User_Id = @User_Id',
                ['User_Id' => $userId]
            );

            return $rows[0] ?? null;
        } catch (\Throwable) {
            foreach ($this->backupUsers() as $u) {
                if ((int) ($u['User_Id'] ?? 0) === $userId) {
                    return $u;
                }
            }

            return null;
        }
    }

    public function findUserByEmail(string $email): ?array
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return null;
        }

        try {
            $rows = $this->query(
                'SELECT TOP 1 * FROM dbo.[User] WHERE LOWER(LTRIM(RTRIM(Email))) = LOWER(@Email)',
                ['Email' => $normalized]
            );

            return $rows[0] ?? null;
        } catch (\Throwable) {
            foreach ($this->backupUsers() as $u) {
                $candidate = strtolower(trim((string) ($u['Email'] ?? '')));
                if ($candidate !== '' && $candidate === $normalized) {
                    return $u;
                }
            }

            return null;
        }
    }

    public function findUserByToken(int $userId, string $token): ?array
    {
        if ($token === '') {
            return null;
        }

        try {
            $rows = $this->query(
                'SELECT TOP 1 * FROM dbo.[User] WHERE User_Id = @User_Id AND Remember_Token = @Remember_Token',
                ['User_Id' => $userId, 'Remember_Token' => $token]
            );

            return $rows[0] ?? null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function updateRememberToken(int $userId, ?string $token): void
    {
        try {
            $this->statement(
                'UPDATE dbo.[User] SET Remember_Token = @Remember_Token WHERE User_Id = @User_Id',
                ['User_Id' => $userId, 'Remember_Token' => $token]
            );
        } catch (\Throwable) {
        }
        Cache::forget("sqlsrv_auth_user:{$userId}");
    }

    public function updateUserPassword(int $userId, string $hashedPassword): void
    {
        $this->statement(
            'UPDATE dbo.[User] SET Password = @Password WHERE User_Id = @User_Id',
            ['User_Id' => $userId, 'Password' => $hashedPassword]
        );
        Cache::forget("sqlsrv_auth_user:{$userId}");
    }

    public function ensureProfileColumns(): void
    {
        $sql = <<<'SQL'
IF COL_LENGTH('dbo.[User]', 'Phone') IS NULL
    ALTER TABLE dbo.[User] ADD Phone NVARCHAR(40) NULL;
SQL;
        $this->statement($sql);
    }

    public function updateUserProfile(int $userId, string $username, ?string $email, ?string $phone = null): array
    {
        $this->ensureProfileColumns();

        $username = mb_substr(trim($username), 0, 100);
        $normalizedEmail = $email !== null ? strtolower(trim($email)) : null;
        if ($normalizedEmail === '') {
            $normalizedEmail = null;
        } elseif ($normalizedEmail !== null) {
            $normalizedEmail = mb_substr($normalizedEmail, 0, 254);
        }

        $normalizedPhone = $phone !== null ? trim($phone) : null;
        if ($normalizedPhone === '') {
            $normalizedPhone = null;
        } elseif ($normalizedPhone !== null) {
            $normalizedPhone = mb_substr($normalizedPhone, 0, 40);
        }

        if ($normalizedEmail !== null) {
            $conflicts = $this->query(
                'SELECT TOP 1 User_Id FROM dbo.[User] WHERE LOWER(LTRIM(RTRIM(Email))) = LOWER(@Email) AND User_Id <> @User_Id',
                ['Email' => $normalizedEmail, 'User_Id' => $userId]
            );
            if (! empty($conflicts)) {
                throw new \InvalidArgumentException('That email address is already used by another account.');
            }
        }

        $this->statement(
            'UPDATE dbo.[User] SET Username = @Username, Email = @Email, Phone = @Phone WHERE User_Id = @User_Id',
            [
                'User_Id' => $userId,
                'Username' => $username,
                'Email' => $normalizedEmail,
                'Phone' => $normalizedPhone,
            ]
        );
        Cache::forget("sqlsrv_auth_user:{$userId}");

        return $this->findUserById($userId) ?? [
            'User_Id' => $userId,
            'Username' => $username,
            'Email' => $normalizedEmail,
            'Phone' => $normalizedPhone,
        ];
    }

    public function recentNotificationsForUser(int $userId, int $limit = 5): array
    {
        $safeLimit = max(1, min(20, $limit));

        return $this->query(
            "SELECT TOP {$safeLimit} Notification_Id, Message, Status, User_Id FROM dbo.Notification WHERE User_Id = @User_Id ORDER BY Notification_Id DESC",
            ['User_Id' => $userId]
        );
    }

    public function upsertAuthUser(string $username, string $role = 'Staff', ?string $email = null, ?string $plainPassword = null): array
    {
        $username = mb_substr(trim($username), 0, 100);
        $role = mb_substr(trim($role), 0, 50);
        $normalizedEmail = $email !== null ? strtolower(trim($email)) : null;
        if ($normalizedEmail === '') {
            $normalizedEmail = null;
        } elseif ($normalizedEmail !== null) {
            $normalizedEmail = mb_substr($normalizedEmail, 0, 254);
        }

        $hashedPassword = ($plainPassword !== null && $plainPassword !== '')
            ? Hash::make($plainPassword)
            : null;

        try {
            $this->ensureAuthColumns();

            $existing = $normalizedEmail !== null ? $this->findUserByEmail($normalizedEmail) : null;
            if (! $existing) {
                $byName = $this->query(
                    'SELECT TOP 1 * FROM dbo.[User] WHERE LOWER(Username) = LOWER(@Username)',
                    ['Username' => $username]
                );
                $existing = $byName[0] ?? null;
            }

            if ($existing) {
                $userId = (int) $existing['User_Id'];
                $finalEmail = $normalizedEmail ?? ($existing['Email'] ?? null);
                if ($hashedPassword !== null) {
                    $this->statement(
                        'UPDATE dbo.[User] SET Username = @Username, Role = @Role, Email = @Email, Password = @Password WHERE User_Id = @User_Id',
                        [
                            'User_Id' => $userId,
                            'Username' => $username,
                            'Role' => $role,
                            'Email' => $finalEmail,
                            'Password' => $hashedPassword,
                        ]
                    );
                } else {
                    $this->statement(
                        'UPDATE dbo.[User] SET Username = @Username, Role = @Role, Email = @Email WHERE User_Id = @User_Id',
                        [
                            'User_Id' => $userId,
                            'Username' => $username,
                            'Role' => $role,
                            'Email' => $finalEmail,
                        ]
                    );
                }
                Cache::forget("sqlsrv_auth_user:{$userId}");

                return $this->findUserById($userId) ?? $existing;
            }

            $rows = $this->query(
                'INSERT INTO dbo.[User] (Username, Role, Email, Password) OUTPUT INSERTED.* VALUES (@Username, @Role, @Email, @Password)',
                [
                    'Username' => $username,
                    'Role' => $role,
                    'Email' => $normalizedEmail,
                    'Password' => $hashedPassword,
                ]
            );

            return $rows[0];
        } catch (\Throwable) {
            $existing = $normalizedEmail !== null ? $this->findUserByEmail($normalizedEmail) : null;
            $payload = [
                'Username' => $username,
                'Role' => $role,
                'Email' => $normalizedEmail ?? ($existing['Email'] ?? null),
            ];
            if ($hashedPassword !== null) {
                $payload['Password'] = $hashedPassword;
            }

            return LocalBackupStore::upsert(
                self::BACKUP_KEY,
                'user',
                'User_Id',
                $payload,
                $existing ? (int) ($existing['User_Id'] ?? 0) : null,
                self::defaultSnapshot()
            );
        }
    }

    public function findOrCreateOrphanage(string $name, string $address = 'HopeHaven Campus'): array
    {
        $name = mb_substr(trim($name), 0, 150);
        $address = mb_substr(trim($address), 0, 255);

        $rows = $this->query(
            'SELECT TOP 1 * FROM dbo.Orphanage WHERE LOWER(Name) = LOWER(@Name)',
            ['Name' => $name]
        );

        if (! empty($rows)) {
            return $rows[0];
        }

        $rows = $this->query(
            'INSERT INTO dbo.Orphanage (Name, Address) OUTPUT INSERTED.* VALUES (@Name, @Address)',
            ['Name' => $name, 'Address' => $address]
        );

        return $rows[0];
    }

    public function findOrCreateInventoryItem(string $name, int $orphanageId, int $initialQty = 20, int $minStock = 5): array
    {
        $name = mb_substr(trim($name), 0, 100);
        $db = app(InventoryRecords::class)->db();

        $existing = $db->table('inventory')
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->first();

        if ($existing) {
            return [
                'Item_Id' => (int) $existing->item_id,
                'Name' => (string) $existing->name,
                'Quantity' => (int) ($existing->quantity ?? 0),
                'Minimum_Stock' => (int) ($existing->minimum_stock ?? 0),
                'Orphanage_Id' => isset($existing->orphanage_id) ? (int) $existing->orphanage_id : null,
                'Category_Id' => isset($existing->category_id) ? (int) $existing->category_id : null,
            ];
        }

        $itemId = (int) $db->table('inventory')->insertGetId([
            'name' => $name,
            'quantity' => max(0, $initialQty),
            'minimum_stock' => max(0, $minStock),
            'orphanage_id' => $orphanageId,
            'category_id' => null,
        ], 'item_id');

        $row = $db->table('inventory')->where('item_id', $itemId)->first();

        return [
            'Item_Id' => $itemId,
            'Name' => (string) ($row->name ?? $name),
            'Quantity' => (int) ($row->quantity ?? max(0, $initialQty)),
            'Minimum_Stock' => (int) ($row->minimum_stock ?? max(0, $minStock)),
            'Orphanage_Id' => isset($row->orphanage_id) ? (int) $row->orphanage_id : $orphanageId,
            'Category_Id' => isset($row->category_id) ? (int) $row->category_id : null,
        ];
    }

    public function createNotification(string $message, int $userId, string $status = 'Unread'): array
    {
        $rows = $this->query(
            'INSERT INTO dbo.Notification (Message, Status, User_Id) OUTPUT INSERTED.* VALUES (@Message, @Status, @User_Id)',
            [
                'Message' => mb_substr(trim($message), 0, 500),
                'Status' => mb_substr(trim($status), 0, 30),
                'User_Id' => $userId,
            ]
        );

        return $rows[0] ?? [];
    }
}
