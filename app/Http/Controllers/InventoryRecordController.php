<?php

namespace App\Http\Controllers;

use App\Services\InventoryRecords;
use App\Services\LocalBackupStore;
use App\Services\OrphanageDirectory;
use Illuminate\Http\Request;

class InventoryRecordController extends Controller
{
    public function snapshot(InventoryRecords $records)
    {
        return response()->json($records->snapshot())->header('Cache-Control', 'no-store');
    }

    public function addItem(Request $request, InventoryRecords $records)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'category' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:100',
            'quantity' => 'required|integer|min:0',
            'minimum_stock' => 'nullable|integer|min:0',
            'supplier_name' => 'nullable|string|max:100',
            'contact_number' => 'nullable|string|max:20',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $conn = $records->db();
                $categoryId = $records->findOrCreateCategory($data['category'] ?? 'Medical');
                $locationName = $data['location'] ?? 'Central Storeroom';
                $orphanageId = $records->findOrCreateOrphanage($locationName);
                $supplierId = $records->findOrCreateSupplier(
                    $data['supplier_name'] ?? 'HopeHaven Central Storeroom',
                    $data['contact_number'] ?? null
                );

                $name = mb_substr(trim($data['name']), 0, 100);
                $qty = (int) $data['quantity'];
                $minStock = isset($data['minimum_stock']) ? (int) $data['minimum_stock'] : 5;

                $existing = $conn->table('inventory')
                    ->whereRaw('LOWER(name) = LOWER(?)', [$name])
                    ->where('orphanage_id', $orphanageId)
                    ->first();

                if ($existing) {
                    $itemId = (int) $existing->item_id;
                    $conn->table('inventory')->where('item_id', $itemId)->update([
                        'quantity' => $qty,
                        'minimum_stock' => $minStock,
                        'category_id' => $categoryId,
                    ]);
                } else {
                    $itemId = (int) $conn->table('inventory')->insertGetId([
                        'name' => $name,
                        'quantity' => $qty,
                        'minimum_stock' => $minStock,
                        'orphanage_id' => $orphanageId,
                        'category_id' => $categoryId,
                    ], 'item_id');
                }

                $receipt = null;
                if ($qty > 0) {
                    $receiptId = (int) $conn->table('stock_receipt')->insertGetId([
                        'quantity' => $qty,
                        'receipt_date' => now()->toDateString(),
                        'supplier_id' => $supplierId,
                        'item_id' => $itemId,
                        'received_from' => mb_substr(trim($data['supplier_name'] ?? 'Initial Stock Entry'), 0, 100),
                    ], 'receipt_id');
                    $receipt = $conn->table('stock_receipt')->where('receipt_id', $receiptId)->first();
                }

                $records->snapshot();

                return response()->json([
                    'saved' => true,
                    'item' => $conn->table('inventory')->where('item_id', $itemId)->first(),
                    'receipt' => $receipt,
                ]);
            });
        } catch (\Throwable $e) {
            $defaults = InventoryRecords::defaultSnapshot();
            $key = InventoryRecords::BACKUP_KEY;
            $cat = LocalBackupStore::findOrCreateBy($key, 'item-category', 'category_id', 'category_name', $data['category'] ?? 'Medical', [
                'category_name' => mb_substr(trim($data['category'] ?? 'Medical'), 0, 100),
            ], $defaults);
            $home = app(OrphanageDirectory::class)->findOrCreate($data['location'] ?? 'Central Storeroom');
            $item = LocalBackupStore::upsert($key, 'inventory', 'item_id', [
                'name' => mb_substr(trim($data['name']), 0, 100),
                'quantity' => (int) $data['quantity'],
                'minimum_stock' => isset($data['minimum_stock']) ? (int) $data['minimum_stock'] : 5,
                'orphanage_id' => (int) ($home['Orphanage_Id'] ?? 1),
                'category_id' => (int) ($cat['category_id'] ?? 1),
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'item' => $item,
                'backup_failover' => true,
            ]);
        }
    }

    public function deleteItem(int $itemId, InventoryRecords $records)
    {
        $key = InventoryRecords::BACKUP_KEY;
        $defaults = InventoryRecords::defaultSnapshot();

        try {
            $db = $records->db();
            $db->table('stock_receipt')->where('item_id', $itemId)->delete();
            $db->table('stock_issue')->where('item_id', $itemId)->delete();
            $db->table('inventory')->where('item_id', $itemId)->delete();

            $snapshot = LocalBackupStore::read($key, $defaults);
            $snapshot['inventory'] = array_values(array_filter(
                $snapshot['inventory'] ?? [],
                fn ($r) => (int) (($r['item_id'] ?? 0)) !== $itemId
            ));
            $snapshot['stock-receipt'] = array_values(array_filter(
                $snapshot['stock-receipt'] ?? [],
                fn ($r) => (int) (($r['item_id'] ?? 0)) !== $itemId
            ));
            $snapshot['stock-issue'] = array_values(array_filter(
                $snapshot['stock-issue'] ?? [],
                fn ($r) => (int) (($r['item_id'] ?? 0)) !== $itemId
            ));
            LocalBackupStore::write($key, $snapshot);

            return response()->json(['deleted' => true, 'item_id' => $itemId, 'source' => 'live']);
        } catch (Throwable) {
            $snapshot = LocalBackupStore::read($key, $defaults);
            $snapshot['inventory'] = array_values(array_filter(
                $snapshot['inventory'] ?? [],
                fn ($r) => (int) (($r['item_id'] ?? 0)) !== $itemId
            ));
            $snapshot['stock-receipt'] = array_values(array_filter(
                $snapshot['stock-receipt'] ?? [],
                fn ($r) => (int) (($r['item_id'] ?? 0)) !== $itemId
            ));
            $snapshot['stock-issue'] = array_values(array_filter(
                $snapshot['stock-issue'] ?? [],
                fn ($r) => (int) (($r['item_id'] ?? 0)) !== $itemId
            ));
            LocalBackupStore::write($key, $snapshot);

            return response()->json(['deleted' => true, 'item_id' => $itemId, 'source' => 'local_backup']);
        }
    }

    public function adjustCount(Request $request, InventoryRecords $records)
    {
        $data = $request->validate([
            'item_id' => 'nullable|integer|min:1',
            'name' => 'nullable|string|max:100',
            'quantity' => 'required|integer|min:0',
            'reason' => 'nullable|string|max:255',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $conn = $records->db();
                $item = null;
                if (! empty($data['item_id'])) {
                    $item = $conn->table('inventory')->where('item_id', (int) $data['item_id'])->first();
                }
                if (! $item && ! empty($data['name'])) {
                    $item = $conn->table('inventory')->whereRaw('LOWER(name) = LOWER(?)', [trim($data['name'])])->first();
                }
                if (! $item) {
                    $item = $records->findOrCreateItem($data['name'] ?? 'Ward Supply Item', 'Medical', 'Ward Alpha Cupboard', (int) $data['quantity'], 5);
                }

                $oldQty = (int) ($item->quantity ?? 0);
                $newQty = (int) $data['quantity'];
                $diff = $newQty - $oldQty;

                $conn->table('inventory')->where('item_id', $item->item_id)->update([
                    'quantity' => $newQty,
                ]);

                if ($diff > 0) {
                    $supplierId = $records->findOrCreateSupplier('HopeHaven Central Storeroom');
                    $conn->table('stock_receipt')->insertGetId([
                        'quantity' => $diff,
                        'receipt_date' => now()->toDateString(),
                        'supplier_id' => $supplierId,
                        'item_id' => $item->item_id,
                        'received_from' => mb_substr(trim($data['reason'] ?? 'Stock Count Adjustment'), 0, 100),
                    ], 'receipt_id');
                } elseif ($diff < 0) {
                    $conn->table('stock_issue')->insertGetId([
                        'quantity' => abs($diff),
                        'issue_date' => now()->toDateString(),
                        'purpose' => mb_substr(trim($data['reason'] ?? 'Stock Count Adjustment'), 0, 255),
                        'item_id' => $item->item_id,
                        'request_item_id' => null,
                    ], 'issue_id');
                }

                return response()->json([
                    'saved' => true,
                    'item' => $conn->table('inventory')->where('item_id', $item->item_id)->first(),
                ]);
            });
        } catch (\Throwable $e) {
            $defaults = InventoryRecords::defaultSnapshot();
            $key = InventoryRecords::BACKUP_KEY;
            $item = $this->findOrCreateBackupItem($key, $data, 'Medical', 'Ward Alpha Cupboard', (int) $data['quantity'], 5, $defaults);
            $oldQty = (int) ($item['quantity'] ?? 0);
            $newQty = (int) $data['quantity'];
            $diff = $newQty - $oldQty;

            $updated = LocalBackupStore::upsert($key, 'inventory', 'item_id', [
                'quantity' => $newQty,
            ], (int) $item['item_id'], $defaults);

            if ($diff > 0) {
                $sup = LocalBackupStore::findOrCreateBy($key, 'supplier', 'supplier_id', 'supplier_name', 'HopeHaven Central Storeroom', [
                    'supplier_name' => 'HopeHaven Central Storeroom',
                    'contact_number' => null,
                ], $defaults);
                LocalBackupStore::upsert($key, 'stock-receipt', 'receipt_id', [
                    'quantity' => $diff,
                    'receipt_date' => now()->toDateString(),
                    'supplier_id' => (int) ($sup['supplier_id'] ?? 1),
                    'item_id' => (int) $updated['item_id'],
                    'received_from' => mb_substr(trim($data['reason'] ?? 'Stock Count Adjustment'), 0, 100),
                ], null, $defaults);
            } elseif ($diff < 0) {
                LocalBackupStore::upsert($key, 'stock-issue', 'issue_id', [
                    'quantity' => abs($diff),
                    'issue_date' => now()->toDateString(),
                    'purpose' => mb_substr(trim($data['reason'] ?? 'Stock Count Adjustment'), 0, 255),
                    'item_id' => (int) $updated['item_id'],
                    'request_item_id' => null,
                ], null, $defaults);
            }

            return response()->json([
                'saved' => true,
                'item' => $updated,
                'backup_failover' => true,
            ]);
        }
    }

    public function receiveStock(Request $request, InventoryRecords $records)
    {
        $data = $request->validate([
            'item_id' => 'nullable|integer|min:1',
            'name' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:100',
            'quantity' => 'required|integer|min:1',
            'supplier_name' => 'nullable|string|max:100',
            'contact_number' => 'nullable|string|max:20',
            'received_from' => 'nullable|string|max:100',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $conn = $records->db();
                $item = null;
                if (! empty($data['item_id'])) {
                    $item = $conn->table('inventory')->where('item_id', (int) $data['item_id'])->first();
                }
                if (! $item && ! empty($data['name'])) {
                    $item = $records->findOrCreateItem(
                        $data['name'],
                        $data['category'] ?? 'Medical',
                        $data['location'] ?? 'Central Storeroom',
                        0,
                        5
                    );
                }
                abort_unless($item, 422, 'Please specify a valid inventory item.');

                $supplierName = $data['supplier_name'] ?? $data['received_from'] ?? 'Verified Merchant';
                $supplierId = $records->findOrCreateSupplier($supplierName, $data['contact_number'] ?? null);

                $qty = (int) $data['quantity'];
                $newTotal = ((int) ($item->quantity ?? 0)) + $qty;
                $conn->table('inventory')->where('item_id', $item->item_id)->update([
                    'quantity' => $newTotal,
                ]);

                $receiptId = (int) $conn->table('stock_receipt')->insertGetId([
                    'quantity' => $qty,
                    'receipt_date' => now()->toDateString(),
                    'supplier_id' => $supplierId,
                    'item_id' => $item->item_id,
                    'received_from' => mb_substr(trim($data['received_from'] ?? $supplierName), 0, 100),
                ], 'receipt_id');

                return response()->json([
                    'saved' => true,
                    'item' => $conn->table('inventory')->where('item_id', $item->item_id)->first(),
                    'receipt' => $conn->table('stock_receipt')->where('receipt_id', $receiptId)->first(),
                ]);
            });
        } catch (\Throwable $e) {
            if (empty($data['item_id']) && empty($data['name'])) {
                abort(422, 'Please specify a valid inventory item.');
            }
            $defaults = InventoryRecords::defaultSnapshot();
            $key = InventoryRecords::BACKUP_KEY;
            $item = $this->findOrCreateBackupItem($key, $data, $data['category'] ?? 'Medical', $data['location'] ?? 'Central Storeroom', 0, 5, $defaults);

            $supplierName = $data['supplier_name'] ?? $data['received_from'] ?? 'Verified Merchant';
            $sup = LocalBackupStore::findOrCreateBy($key, 'supplier', 'supplier_id', 'supplier_name', $supplierName, [
                'supplier_name' => mb_substr(trim($supplierName), 0, 100),
                'contact_number' => ! empty($data['contact_number']) ? mb_substr(trim($data['contact_number']), 0, 20) : null,
            ], $defaults);

            $qty = (int) $data['quantity'];
            $newTotal = ((int) ($item['quantity'] ?? 0)) + $qty;
            $updated = LocalBackupStore::upsert($key, 'inventory', 'item_id', [
                'quantity' => $newTotal,
            ], (int) $item['item_id'], $defaults);

            $receipt = LocalBackupStore::upsert($key, 'stock-receipt', 'receipt_id', [
                'quantity' => $qty,
                'receipt_date' => now()->toDateString(),
                'supplier_id' => (int) ($sup['supplier_id'] ?? 1),
                'item_id' => (int) $updated['item_id'],
                'received_from' => mb_substr(trim($data['received_from'] ?? $supplierName), 0, 100),
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'item' => $updated,
                'receipt' => $receipt,
                'backup_failover' => true,
            ]);
        }
    }

    public function issueStock(Request $request, InventoryRecords $records)
    {
        $data = $request->validate([
            'item_id' => 'nullable|integer|min:1',
            'name' => 'nullable|string|max:100',
            'category' => 'nullable|string|max:100',
            'location' => 'nullable|string|max:100',
            'quantity' => 'required|integer|min:1',
            'purpose' => 'nullable|string|max:255',
            'request_item_id' => 'nullable|integer|min:1',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                $conn = $records->db();
                $item = null;
                if (! empty($data['item_id'])) {
                    $item = $conn->table('inventory')->where('item_id', (int) $data['item_id'])->first();
                }
                if (! $item && ! empty($data['name'])) {
                    $item = $conn->table('inventory')->whereRaw('LOWER(name) = LOWER(?)', [trim($data['name'])])->first();
                }
                if (! $item) {
                    $item = $records->findOrCreateItem(
                        $data['name'] ?? 'Ward Supply Item',
                        $data['category'] ?? 'Medical',
                        $data['location'] ?? 'Ward Alpha Cupboard',
                        (int) $data['quantity'],
                        3
                    );
                }

                $qty = (int) $data['quantity'];
                $newTotal = max(0, ((int) ($item->quantity ?? 0)) - $qty);
                $conn->table('inventory')->where('item_id', $item->item_id)->update([
                    'quantity' => $newTotal,
                ]);

                $issueId = (int) $conn->table('stock_issue')->insertGetId([
                    'quantity' => $qty,
                    'issue_date' => now()->toDateString(),
                    'purpose' => mb_substr(trim($data['purpose'] ?? 'Issued to Residential Ward'), 0, 255),
                    'item_id' => $item->item_id,
                    'request_item_id' => $data['request_item_id'] ?? null,
                ], 'issue_id');

                return response()->json([
                    'saved' => true,
                    'item' => $conn->table('inventory')->where('item_id', $item->item_id)->first(),
                    'issue' => $conn->table('stock_issue')->where('issue_id', $issueId)->first(),
                ]);
            });
        } catch (\Throwable $e) {
            $defaults = InventoryRecords::defaultSnapshot();
            $key = InventoryRecords::BACKUP_KEY;
            $qty = (int) $data['quantity'];
            $item = $this->findOrCreateBackupItem($key, $data, $data['category'] ?? 'Medical', $data['location'] ?? 'Ward Alpha Cupboard', $qty, 3, $defaults);

            $newTotal = max(0, ((int) ($item['quantity'] ?? 0)) - $qty);
            $updated = LocalBackupStore::upsert($key, 'inventory', 'item_id', [
                'quantity' => $newTotal,
            ], (int) $item['item_id'], $defaults);

            $issue = LocalBackupStore::upsert($key, 'stock-issue', 'issue_id', [
                'quantity' => $qty,
                'issue_date' => now()->toDateString(),
                'purpose' => mb_substr(trim($data['purpose'] ?? 'Issued to Residential Ward'), 0, 255),
                'item_id' => (int) $updated['item_id'],
                'request_item_id' => $data['request_item_id'] ?? null,
            ], null, $defaults);

            return response()->json([
                'saved' => true,
                'item' => $updated,
                'issue' => $issue,
                'backup_failover' => true,
            ]);
        }
    }

    public function registerSupplier(Request $request, InventoryRecords $records)
    {
        $data = $request->validate([
            'supplier_name' => 'required|string|max:100',
            'contact_number' => 'nullable|string|max:20',
            'category_name' => 'nullable|string|max:100',
        ]);

        try {
            return $records->db()->transaction(function () use ($records, $data) {
                if (! empty($data['category_name'])) {
                    $records->findOrCreateCategory($data['category_name']);
                }
                $supplierId = $records->findOrCreateSupplier($data['supplier_name'], $data['contact_number'] ?? null);
                $row = $records->db()->table('supplier')->where('supplier_id', $supplierId)->first();

                return response()->json(['record' => $row]);
            });
        } catch (\Throwable $e) {
            $defaults = InventoryRecords::defaultSnapshot();
            $key = InventoryRecords::BACKUP_KEY;
            if (! empty($data['category_name'])) {
                LocalBackupStore::findOrCreateBy($key, 'item-category', 'category_id', 'category_name', $data['category_name'], [
                    'category_name' => mb_substr(trim($data['category_name']), 0, 100),
                ], $defaults);
            }
            $row = LocalBackupStore::findOrCreateBy($key, 'supplier', 'supplier_id', 'supplier_name', $data['supplier_name'], [
                'supplier_name' => mb_substr(trim($data['supplier_name']), 0, 100),
                'contact_number' => ! empty($data['contact_number']) ? mb_substr(trim($data['contact_number']), 0, 20) : null,
            ], $defaults);

            return response()->json(['record' => $row, 'backup_failover' => true]);
        }
    }

    public function save(Request $request, string $resource, InventoryRecords $records)
    {
        if ($resource === 'orphanage') {
            $data = $request->validate([
                'name' => 'required|string|max:150',
                'address' => 'nullable|string|max:255',
            ]);
            $home = app(OrphanageDirectory::class)->findOrCreate($data['name'], $data['address'] ?? null);

            return response()->json(['record' => $home]);
        }

        [$table, $key] = $records->definition($resource);
        $data = $request->validate($records->rules($resource));
        $id = $request->validate(['record_id' => 'nullable|integer|min:1'])['record_id'] ?? null;

        try {
            $row = $records->db()->transaction(function () use ($records, $table, $key, $data, $id) {
                $conn = $records->db();
                if ($key && $id) {
                    abort_unless($conn->table($table)->where($key, $id)->exists(), 404);
                    $conn->table($table)->where($key, $id)->update($data);
                } else {
                    $id = (int) $conn->table($table)->insertGetId($data, $key);
                }

                return $conn->table($table)->where($key, $id)->first();
            });

            return response()->json(['record' => $row]);
        } catch (\Throwable $e) {
            $defaults = InventoryRecords::defaultSnapshot();
            $row = LocalBackupStore::upsert(InventoryRecords::BACKUP_KEY, $resource, $key, $data, $id ? (int) $id : null, $defaults);

            return response()->json(['record' => $row, 'backup_failover' => true]);
        }
    }

    private function findOrCreateBackupItem(string $key, array $data, string $defaultCategory, string $defaultLocation, int $initialQty, int $minStock, array $defaults): array
    {
        $snapshot = LocalBackupStore::read($key, $defaults);
        $rows = array_values(array_map(fn ($r) => (array) $r, $snapshot['inventory'] ?? []));

        if (! empty($data['item_id'])) {
            foreach ($rows as $existing) {
                if ((int) ($existing['item_id'] ?? 0) === (int) $data['item_id']) {
                    return $existing;
                }
            }
        }

        $name = trim((string) ($data['name'] ?? 'Ward Supply Item'));
        foreach ($rows as $existing) {
            if (mb_strtolower(trim((string) ($existing['name'] ?? ''))) === mb_strtolower($name)) {
                return $existing;
            }
        }

        $cat = LocalBackupStore::findOrCreateBy($key, 'item-category', 'category_id', 'category_name', $defaultCategory, [
            'category_name' => mb_substr(trim($defaultCategory), 0, 100),
        ], $defaults);
        $home = app(OrphanageDirectory::class)->findOrCreate($defaultLocation);

        return LocalBackupStore::upsert($key, 'inventory', 'item_id', [
            'name' => mb_substr($name ?: 'Ward Supply Item', 0, 100),
            'quantity' => max(0, $initialQty),
            'minimum_stock' => max(0, $minStock),
            'orphanage_id' => (int) ($home['Orphanage_Id'] ?? 1),
            'category_id' => (int) ($cat['category_id'] ?? 1),
        ], null, $defaults);
    }
}
