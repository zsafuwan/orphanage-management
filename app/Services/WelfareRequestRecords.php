<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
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
        'inventory' => [
            'dbo.Inventory',
            'Item_Id',
            [
                'Name' => 'required|string|max:150',
                'Quantity' => 'required|integer|min:0',
                'Minimum_Stock' => 'required|integer|min:0',
                'Orphanage_Id' => 'required|integer|min:1',
                'Category_Id' => 'nullable|integer|min:1',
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

        return "Server={$host},{$port};Database={$database};User Id={$username};Password={$password};TrustServerCertificate=True;";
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

        foreach (array_unique([$host, '127.0.0.1', 'localhost', 'host.docker.internal']) as $candidateHost) {
            try {
                $dsn = "sqlsrv:Server={$candidateHost},{$port};Database={$database};TrustServerCertificate=1;LoginTimeout=2";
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

    public function snapshot(): array
    {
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

            LocalBackupStore::write(self::BACKUP_KEY, $results);

            return $results;
        } catch (\Throwable $e) {
            return LocalBackupStore::read(self::BACKUP_KEY, self::defaultSnapshot());
        }
    }

    public function findOrCreateUser(string $username, string $role = 'Staff'): array
    {
        $username = mb_substr(trim($username), 0, 100);
        $role = mb_substr(trim($role), 0, 50);

        $rows = $this->query(
            'SELECT TOP 1 * FROM dbo.[User] WHERE LOWER(Username) = LOWER(@Username)',
            ['Username' => $username]
        );

        if (! empty($rows)) {
            return $rows[0];
        }

        $rows = $this->query(
            'INSERT INTO dbo.[User] (Username, Role) OUTPUT INSERTED.* VALUES (@Username, @Role)',
            ['Username' => $username, 'Role' => $role]
        );

        return $rows[0];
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
        $name = mb_substr(trim($name), 0, 150);

        $rows = $this->query(
            'SELECT TOP 1 * FROM dbo.Inventory WHERE LOWER(Name) = LOWER(@Name)',
            ['Name' => $name]
        );

        if (! empty($rows)) {
            return $rows[0];
        }

        $rows = $this->query(
            'INSERT INTO dbo.Inventory (Name, Quantity, Minimum_Stock, Orphanage_Id, Category_Id) OUTPUT INSERTED.* VALUES (@Name, @Quantity, @Minimum_Stock, @Orphanage_Id, NULL)',
            [
                'Name' => $name,
                'Quantity' => max(0, $initialQty),
                'Minimum_Stock' => max(0, $minStock),
                'Orphanage_Id' => $orphanageId,
            ]
        );

        return $rows[0];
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
