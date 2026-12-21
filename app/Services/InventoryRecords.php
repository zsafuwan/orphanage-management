<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class InventoryRecords
{
    public const CONNECTION = 'pgsql_remote';
    public const SNAPSHOT_CACHE_KEY = 'snapshot_cache:inventory_v1';

    public static function forgetSnapshotCache(): void
    {
        Cache::forget(self::SNAPSHOT_CACHE_KEY);
    }

    public const TABLES = [
        'inventory' => [
            'inventory',
            'item_id',
            [
                'name' => 'required|string|max:100',
                'quantity' => 'nullable|integer|min:0',
                'minimum_stock' => 'nullable|integer|min:0',
                'orphanage_id' => 'nullable|integer|min:1',
                'category_id' => 'nullable|integer|min:1',
            ],
        ],
        'item-category' => [
            'item_category',
            'category_id',
            [
                'category_name' => 'required|string|max:100',
            ],
        ],
        'orphanage' => [
            'orphanage',
            'orphanage_id',
            [
                'organization_id' => 'nullable|integer|min:1',
                'name' => 'required|string|max:100',
                'address' => 'nullable|string|max:255',
            ],
        ],
        'stock-issue' => [
            'stock_issue',
            'issue_id',
            [
                'quantity' => 'required|integer|min:1',
                'issue_date' => 'required|date_format:Y-m-d',
                'purpose' => 'nullable|string|max:255',
                'item_id' => 'required|integer|min:1',
                'request_item_id' => 'nullable|integer|min:1',
            ],
        ],
        'stock-receipt' => [
            'stock_receipt',
            'receipt_id',
            [
                'quantity' => 'required|integer|min:1',
                'receipt_date' => 'required|date_format:Y-m-d',
                'supplier_id' => 'nullable|integer|min:1',
                'item_id' => 'required|integer|min:1',
                'received_from' => 'nullable|string|max:100',
            ],
        ],
        'supplier' => [
            'supplier',
            'supplier_id',
            [
                'supplier_name' => 'required|string|max:100',
                'contact_number' => 'nullable|string|max:20',
            ],
        ],
    ];

    private ?string $resolvedConnection = null;

    public function db()
    {
        if ($this->resolvedConnection) {
            return DB::connection($this->resolvedConnection);
        }

        try {
            $host = (string) config('database.connections.'.self::CONNECTION.'.host', '127.0.0.1');
            $port = (int) config('database.connections.'.self::CONNECTION.'.port', 5432);
            LocalBackupStore::assertTcpReachable(self::CONNECTION, $host, $port, 1.5);

            $conn = DB::connection(self::CONNECTION);
            $conn->getPdo();
            $this->resolvedConnection = self::CONNECTION;

            return $conn;
        } catch (\Throwable $e) {
            $host = config('database.connections.'.self::CONNECTION.'.host');
            $port = (int) config('database.connections.'.self::CONNECTION.'.port', 5432);
            if ($host && $host !== '127.0.0.1' && $host !== 'localhost') {
                LocalBackupStore::assertTcpReachable('pgsql_remote_local_fallback', '127.0.0.1', $port, 0.4);
                config(['database.connections.pgsql_remote_local_fallback' => array_merge(
                    config('database.connections.'.self::CONNECTION, []),
                    ['host' => '127.0.0.1']
                )]);
                $localConn = DB::connection('pgsql_remote_local_fallback');
                $localConn->getPdo();
                $this->resolvedConnection = 'pgsql_remote_local_fallback';

                return $localConn;
            }

            throw $e;
        }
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

    public function nextId(string $table, string $pkColumn): int
    {
        $max = $this->db()->table($table)->max($pkColumn);

        return ((int) $max) + 1;
    }

    public const BACKUP_KEY = 'pgsql_workshop2_izzah';

    public static function defaultSnapshot(): array
    {
        return [
            'inventory' => [
                ['item_id' => 1, 'name' => 'Pediatric Paracetamol Syrup (120mg/5ml)', 'quantity' => 15, 'minimum_stock' => 5, 'orphanage_id' => 1, 'category_id' => 1],
                ['item_id' => 2, 'name' => 'Single Line Exercise Books (A4 80pg)', 'quantity' => 40, 'minimum_stock' => 15, 'orphanage_id' => 1, 'category_id' => 2],
                ['item_id' => 3, 'name' => 'Enfamil Stage 2 Baby Formula Powder', 'quantity' => 12, 'minimum_stock' => 4, 'orphanage_id' => 2, 'category_id' => 3],
            ],
            'item-category' => [
                ['category_id' => 1, 'category_name' => 'Medical'],
                ['category_id' => 2, 'category_name' => 'Education'],
                ['category_id' => 3, 'category_name' => 'Nutrition'],
            ],
            'orphanage' => [
                ['orphanage_id' => 1, 'organization_id' => 1, 'name' => 'Rumah Anak Yatim Kasih', 'address' => 'Melaka'],
                ['orphanage_id' => 2, 'organization_id' => 1, 'name' => 'Rumah Kebajikan Harapan', 'address' => 'Kuala Lumpur'],
            ],
            'stock-issue' => [
                ['issue_id' => 1, 'quantity' => 2, 'issue_date' => '2026-11-28', 'purpose' => 'Child: Maya Cruz · Study Hall Notes', 'item_id' => 2, 'request_item_id' => null],
            ],
            'stock-receipt' => [
                ['receipt_id' => 1, 'quantity' => 15, 'receipt_date' => '2026-11-25', 'supplier_id' => 1, 'item_id' => 1, 'received_from' => 'Beacon Medical Logistics'],
            ],
            'supplier' => [
                ['supplier_id' => 1, 'supplier_name' => 'Beacon Medical Logistics', 'contact_number' => '+60 3-7781 9000'],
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

        $directory = app(OrphanageDirectory::class);

        try {
            $conn = $this->db();

            // Fetch all 5 remote tables in ONE PostgreSQL round-trip instead of 5 sequential WAN queries
            $row = $conn->selectOne("
                SELECT json_build_object(
                    'inventory', COALESCE((SELECT json_agg(t) FROM (SELECT * FROM inventory ORDER BY item_id DESC) t), '[]'::json),
                    'item-category', COALESCE((SELECT json_agg(t) FROM (SELECT * FROM item_category ORDER BY category_id DESC) t), '[]'::json),
                    'stock-issue', COALESCE((SELECT json_agg(t) FROM (SELECT * FROM stock_issue ORDER BY issue_id DESC) t), '[]'::json),
                    'stock-receipt', COALESCE((SELECT json_agg(t) FROM (SELECT * FROM stock_receipt ORDER BY receipt_id DESC) t), '[]'::json),
                    'supplier', COALESCE((SELECT json_agg(t) FROM (SELECT * FROM supplier ORDER BY supplier_id DESC) t), '[]'::json)
                )::text AS payload
            ");

            $decoded = ($row && isset($row->payload)) ? json_decode((string) $row->payload, true) : null;
            if (! is_array($decoded)) {
                $decoded = [];
                foreach (self::TABLES as $resource => [$table, $key]) {
                    if ($resource === 'orphanage') {
                        continue;
                    }
                    $decoded[$resource] = $conn->table($table)->orderBy($key, 'desc')->get()->map(fn ($r) => (array) $r)->all();
                }
            }

            $decoded['orphanage'] = $directory->allForInventory();
            LocalBackupStore::write(self::BACKUP_KEY, $decoded);
            Cache::put(self::SNAPSHOT_CACHE_KEY, $decoded, 30);

            return $decoded;
        } catch (\Throwable $e) {
            $backup = LocalBackupStore::read(self::BACKUP_KEY, self::defaultSnapshot());
            $backup['orphanage'] = $directory->allForInventory();

            return $backup;
        }
    }

    public function findOrCreateCategory(string $categoryName): int
    {
        $conn = $this->db();
        $categoryName = mb_substr(trim($categoryName), 0, 100);
        $existing = $conn->table('item_category')
            ->whereRaw('LOWER(category_name) = LOWER(?)', [$categoryName])
            ->first();

        if ($existing) {
            return (int) $existing->category_id;
        }

        return (int) $conn->table('item_category')->insertGetId([
            'category_name' => $categoryName,
        ], 'category_id');
    }

    public function findOrCreateOrphanage(string $locationName, ?string $address = null): int
    {
        $home = app(OrphanageDirectory::class)->findOrCreate($locationName, $address);

        return (int) ($home['Orphanage_Id'] ?? 1);
    }

    public function findOrCreateSupplier(string $supplierName, ?string $contactNumber = null): int
    {
        $conn = $this->db();
        $supplierName = mb_substr(trim($supplierName), 0, 100);
        $existing = $conn->table('supplier')
            ->whereRaw('LOWER(supplier_name) = LOWER(?)', [$supplierName])
            ->first();

        if ($existing) {
            if ($contactNumber) {
                $conn->table('supplier')
                    ->where('supplier_id', $existing->supplier_id)
                    ->update(['contact_number' => mb_substr(trim($contactNumber), 0, 20)]);
            }

            return (int) $existing->supplier_id;
        }

        return (int) $conn->table('supplier')->insertGetId([
            'supplier_name' => $supplierName,
            'contact_number' => $contactNumber ? mb_substr(trim($contactNumber), 0, 20) : null,
        ], 'supplier_id');
    }

    public function findOrCreateItem(string $name, ?string $categoryName = 'Medical', ?string $locationName = 'Ward Alpha Cupboard', int $initialQty = 0, int $minStock = 5): object
    {
        $conn = $this->db();
        $name = mb_substr(trim($name), 0, 100);
        $categoryId = $this->findOrCreateCategory($categoryName ?: 'Medical');
        $orphanageId = $this->findOrCreateOrphanage($locationName ?: 'Ward Alpha Cupboard');

        $existing = $conn->table('inventory')
            ->whereRaw('LOWER(name) = LOWER(?)', [$name])
            ->where('orphanage_id', $orphanageId)
            ->first();

        if (! $existing) {
            $existing = $conn->table('inventory')
                ->whereRaw('LOWER(name) = LOWER(?)', [$name])
                ->first();
        }

        if ($existing) {
            return $existing;
        }

        $itemId = (int) $conn->table('inventory')->insertGetId([
            'name' => $name,
            'quantity' => max(0, $initialQty),
            'minimum_stock' => max(0, $minStock),
            'orphanage_id' => $orphanageId,
            'category_id' => $categoryId,
        ], 'item_id');

        return $conn->table('inventory')->where('item_id', $itemId)->first();
    }
}
