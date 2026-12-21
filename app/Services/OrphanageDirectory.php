<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class OrphanageDirectory
{
    public const CACHE_KEY = 'orphanage_directory_all_v1';

    public static function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
    public function normalizeRow(object|array $row): array
    {
        $r = (array) $row;
        $id = (int) ($r['Orphanage_Id'] ?? $r['orphanage_id'] ?? 0);
        $name = (string) ($r['Name'] ?? $r['Orphanage_Name'] ?? $r['name'] ?? '');
        $address = (string) ($r['Address'] ?? $r['Orphanage_Address'] ?? $r['address'] ?? '');
        $orgId = isset($r['Organization_Id']) ? (int) $r['Organization_Id'] : (isset($r['organization_id']) ? (int) $r['organization_id'] : 1);

        return [
            'Orphanage_Id' => $id,
            'Orphanage_Name' => $name,
            'Orphanage_Address' => $address,
            'Organization_Id' => $orgId,
            'Name' => $name,
            'Address' => $address,
            'orphanage_id' => $id,
            'name' => $name,
            'address' => $address,
            'organization_id' => $orgId,
        ];
    }

    public function all(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached) && ! empty($cached)) {
            return $cached;
        }

        try {
            $rows = app(WelfareRequestRecords::class)->query(
                'SELECT Orphanage_Id, Name, Address FROM dbo.Orphanage ORDER BY Orphanage_Id ASC'
            );

            $normalized = array_values(array_map(fn ($r) => $this->normalizeRow($r), $rows));
            if (! empty($normalized)) {
                Cache::put(self::CACHE_KEY, $normalized, 120);
            }

            return $normalized;
        } catch (\Throwable) {
            $backup = LocalBackupStore::read(
                WelfareRequestRecords::BACKUP_KEY,
                WelfareRequestRecords::defaultSnapshot()
            );

            return array_values(array_map(
                fn ($r) => $this->normalizeRow($r),
                $backup['orphanage'] ?? []
            ));
        }
    }

    public function allForCare(): array
    {
        return array_map(fn (array $h) => [
            'Orphanage_Id' => $h['Orphanage_Id'],
            'Orphanage_Name' => $h['Name'],
            'Orphanage_Address' => $h['Address'],
            'Organization_Id' => $h['Organization_Id'],
        ], $this->all());
    }

    public function allForSqlsrv(): array
    {
        return array_map(fn (array $h) => [
            'Orphanage_Id' => $h['Orphanage_Id'],
            'Name' => $h['Name'],
            'Address' => $h['Address'],
        ], $this->all());
    }

    public function allForInventory(): array
    {
        return array_map(fn (array $h) => [
            'orphanage_id' => $h['Orphanage_Id'],
            'organization_id' => $h['Organization_Id'],
            'name' => $h['Name'],
            'address' => $h['Address'],
        ], $this->all());
    }

    public function count(): int
    {
        return count($this->all());
    }

    public function findById(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        foreach ($this->all() as $h) {
            if ((int) ($h['Orphanage_Id'] ?? 0) === $id) {
                return $h;
            }
        }

        return null;
    }

    public function findOrCreate(string $name, ?string $address = null): array
    {
        $trimmed = mb_substr(trim($name), 0, 150);
        if ($trimmed === '') {
            $trimmed = 'HopeHaven Orphanage';
        }

        $baseName = trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $trimmed));
        $cleanAddr = $address !== null ? mb_substr(trim($address), 0, 255) : '';

        try {
            $records = app(WelfareRequestRecords::class);
            $rows = $records->query(
                'SELECT TOP 1 Orphanage_Id, Name, Address FROM dbo.Orphanage WHERE LOWER(Name) = LOWER(@Name)',
                ['Name' => $trimmed]
            );

            if (empty($rows) && $baseName !== '' && strcasecmp($baseName, $trimmed) !== 0) {
                $rows = $records->query(
                    'SELECT TOP 1 Orphanage_Id, Name, Address FROM dbo.Orphanage WHERE LOWER(Name) = LOWER(@Name)',
                    ['Name' => $baseName]
                );
            }

            if (! empty($rows)) {
                $existing = $rows[0];
                $curAddr = trim((string) ($existing['Address'] ?? ''));
                if ($cleanAddr !== '' && ($curAddr === '' || strcasecmp($curAddr, 'HopeHaven Campus') === 0 || strcasecmp($curAddr, 'HopeHaven Orphanage Campus') === 0)) {
                    $records->statement(
                        'UPDATE dbo.Orphanage SET Address = @Address WHERE Orphanage_Id = @Orphanage_Id',
                        ['Address' => $cleanAddr, 'Orphanage_Id' => (int) $existing['Orphanage_Id']]
                    );
                    $existing['Address'] = $cleanAddr;
                    self::forgetCache();
                }

                return $this->normalizeRow($existing);
            }

            $inserted = $records->query(
                'INSERT INTO dbo.Orphanage (Name, Address) OUTPUT INSERTED.* VALUES (@Name, @Address)',
                [
                    'Name' => $trimmed,
                    'Address' => $cleanAddr !== '' ? $cleanAddr : 'HopeHaven Campus',
                ]
            );

            self::forgetCache();

            return $this->normalizeRow($inserted[0]);
        } catch (\Throwable) {
            $row = LocalBackupStore::findOrCreateBy(
                WelfareRequestRecords::BACKUP_KEY,
                'orphanage',
                'Orphanage_Id',
                'Name',
                $trimmed,
                [
                    'Name' => $trimmed,
                    'Address' => $cleanAddr !== '' ? $cleanAddr : 'HopeHaven Campus',
                ],
                WelfareRequestRecords::defaultSnapshot()
            );

            return $this->normalizeRow($row);
        }
    }

    public function resolveIdOrName(string|int $raw, ?string $address = null): array
    {
        $rawStr = trim((string) $raw);
        if (ctype_digit($rawStr)) {
            $found = $this->findById((int) $rawStr);
            if ($found) {
                return $found;
            }
        }

        return $this->findOrCreate($rawStr, $address);
    }
}
