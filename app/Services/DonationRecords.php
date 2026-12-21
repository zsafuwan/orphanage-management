<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DonationRecords
{
    public const CONNECTION = 'mariadb';
    public const SNAPSHOT_CACHE_KEY = 'snapshot_cache:donation_v1';

    public static function forgetSnapshotCache(): void
    {
        Cache::forget(self::SNAPSHOT_CACHE_KEY);
    }

    public const TABLES = [
        'donor' => [
            'donor',
            'Donor_Id',
            [
                'Donor_name' => 'required|string|max:100',
                'Contact_number' => 'nullable|string|max:20',
                'Email' => 'nullable|email|max:100',
            ],
        ],
        'donation' => [
            'donation',
            'Donation_Id',
            [
                'Donation_Date' => 'required|date_format:Y-m-d',
                'Donation_Type' => 'required|string|max:50',
                'Amount' => 'nullable|numeric|min:0',
                'Donor_Id' => 'required|integer',
            ],
        ],
        'donation-item' => [
            'donation_item',
            'Donation_Item_Id',
            [
                'Item_name' => 'required|string|max:100',
                'Quantity' => 'required|integer|min:1',
                'Donation_id' => 'required|integer',
            ],
        ],
        'donation-allocation' => [
            'donation_allocation',
            'Allocation_Id',
            [
                'Donation_Item_Id' => 'required|integer',
                'Orphanage_Id' => 'required|integer|min:1',
                'Allocation_date' => 'required|date_format:Y-m-d',
                'Quantity_Allocated' => 'required|integer|min:1',
            ],
        ],
        'donation-receipt' => [
            'donation_receipt',
            'Receipt_id',
            [
                'Receipt_date' => 'required|date_format:Y-m-d',
                'Receipt_reference' => 'required|string|max:50',
                'Donation_Id' => 'required|integer',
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
            $port = (int) config('database.connections.'.self::CONNECTION.'.port', 3306);
            LocalBackupStore::assertTcpReachable(self::CONNECTION, $host, $port, 1.5);

            $conn = DB::connection(self::CONNECTION);
            $conn->getPdo();
            $this->resolvedConnection = self::CONNECTION;

            return $conn;
        } catch (\Throwable $e) {
            $host = config('database.connections.'.self::CONNECTION.'.host');
            $port = (int) config('database.connections.'.self::CONNECTION.'.port', 3306);
            if ($host && $host !== '127.0.0.1' && $host !== 'localhost') {
                LocalBackupStore::assertTcpReachable('mariadb_local_fallback', '127.0.0.1', $port, 0.4);
                config(['database.connections.mariadb_local_fallback' => array_merge(
                    config('database.connections.'.self::CONNECTION, []),
                    ['host' => '127.0.0.1']
                )]);
                $localConn = DB::connection('mariadb_local_fallback');
                $localConn->getPdo();
                $this->resolvedConnection = 'mariadb_local_fallback';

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

    public const BACKUP_KEY = 'mariadb_iowrms_db';

    public static function defaultSnapshot(): array
    {
        return [
            'donor' => [
                ['Donor_Id' => 1, 'Donor_name' => 'Tan Sri Dr. Jeffrey Cheah', 'Contact_number' => '+60 3-5639 8888', 'Email' => 'foundation@sunway.com.my'],
                ['Donor_Id' => 2, 'Donor_name' => 'Yayasan Hasanah Grants', 'Contact_number' => '+60 3-2272 6288', 'Email' => 'grants@hasanah.org.my'],
                ['Donor_Id' => 3, 'Donor_name' => 'Hajah Faridah Binti Mansor', 'Contact_number' => '+60 12-881 9200', 'Email' => 'faridah.mansor@gmail.com'],
            ],
            'donation' => [
                ['Donation_Id' => 1, 'Donation_Date' => '2026-10-19', 'Donation_Type' => 'Monetary', 'Amount' => 10000.00, 'Donor_Id' => 1],
                ['Donation_Id' => 2, 'Donation_Date' => '2026-10-15', 'Donation_Type' => 'Education Grant', 'Amount' => 8000.00, 'Donor_Id' => 2],
            ],
            'donation-item' => [
                ['Donation_Item_Id' => 1, 'Item_name' => 'Emergency Pediatric Medical Care Fund', 'Quantity' => 1, 'Donation_id' => 1],
                ['Donation_Item_Id' => 2, 'Item_name' => 'Secondary & SPM Exam Grants', 'Quantity' => 1, 'Donation_id' => 2],
            ],
            'donation-allocation' => [
                ['Allocation_Id' => 1, 'Donation_Item_Id' => 1, 'Orphanage_Id' => 1, 'Allocation_date' => '2026-10-19', 'Quantity_Allocated' => 1],
            ],
            'donation-receipt' => [
                ['Receipt_id' => 1, 'Receipt_date' => '2026-10-19', 'Receipt_reference' => 'RCP-2026-0881', 'Donation_Id' => 1],
                ['Receipt_id' => 2, 'Receipt_date' => '2026-10-15', 'Receipt_reference' => 'RCP-2026-0882', 'Donation_Id' => 2],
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
            $conn = $this->db();
            $result = [];

            foreach (self::TABLES as $resource => [$table, $key]) {
                $result[$resource] = $conn->table($table)
                    ->orderBy($key, 'desc')
                    ->get()
                    ->map(fn ($r) => (array) $r)
                    ->values()
                    ->all();
            }

            LocalBackupStore::write(self::BACKUP_KEY, $result);
            Cache::put(self::SNAPSHOT_CACHE_KEY, $result, 30);

            return $result;
        } catch (\Throwable $e) {
            return LocalBackupStore::read(self::BACKUP_KEY, self::defaultSnapshot());
        }
    }

    public function findOrCreateDonor(string $name, ?string $contact = null, ?string $email = null): int
    {
        $conn = $this->db();
        $name = mb_substr(trim($name), 0, 100);
        $rawContact = $contact ? trim($contact) : '';
        $parsedEmail = $email ? trim($email) : null;
        $parsedPhone = null;

        if ($rawContact !== '') {
            if (filter_var($rawContact, FILTER_VALIDATE_EMAIL)) {
                $parsedEmail = $parsedEmail ?: $rawContact;
            } else {
                $parsedPhone = mb_substr($rawContact, 0, 20);
            }
        }
        if ($parsedEmail) {
            $parsedEmail = mb_substr(strtolower($parsedEmail), 0, 100);
        }

        $existing = null;
        if ($parsedEmail) {
            $existing = $conn->table('donor')->where('Email', $parsedEmail)->first();
        }
        if (! $existing) {
            $existing = $conn->table('donor')->where('Donor_name', $name)->first();
        }

        if ($existing) {
            $updates = ['Donor_name' => $name];
            if ($parsedPhone) {
                $updates['Contact_number'] = $parsedPhone;
            }
            if ($parsedEmail) {
                $updates['Email'] = $parsedEmail;
            }
            $conn->table('donor')->where('Donor_Id', $existing->Donor_Id)->update($updates);

            return (int) $existing->Donor_Id;
        }

        return (int) $conn->table('donor')->insertGetId([
            'Donor_name' => $name,
            'Contact_number' => $parsedPhone,
            'Email' => $parsedEmail,
        ], 'Donor_Id');
    }

    public function nextReceiptReference(?string $preferred = null): string
    {
        $conn = $this->db();
        if ($preferred) {
            $clean = mb_substr(trim($preferred), 0, 50);
            if (! $conn->table('donation_receipt')->where('Receipt_reference', $clean)->exists()) {
                return $clean;
            }
        }

        $year = now()->format('Y');
        $prefix = "RCP-{$year}-";
        $rows = $conn->table('donation_receipt')
            ->where('Receipt_reference', 'like', $prefix.'%')
            ->pluck('Receipt_reference');

        $maxSeq = 880;
        foreach ($rows as $ref) {
            $suffix = substr((string) $ref, strlen($prefix));
            if (is_numeric($suffix)) {
                $maxSeq = max($maxSeq, (int) $suffix);
            }
        }

        do {
            $maxSeq++;
            $candidate = $prefix.str_pad((string) $maxSeq, 4, '0', STR_PAD_LEFT);
        } while ($conn->table('donation_receipt')->where('Receipt_reference', $candidate)->exists());

        return $candidate;
    }
}
