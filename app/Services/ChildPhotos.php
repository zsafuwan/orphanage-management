<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ChildPhotos
{
    public const RULES = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000'];

    private static bool $tableEnsured = false;

    public function store(UploadedFile $photo): string
    {
        $path = $photo->store('child-photos', 'local');
        if (! $path) {
            throw new RuntimeException('The child photo could not be saved.');
        }

        return $path;
    }

    public function discard(?string $path): void
    {
        if ($path && preg_match('~^child-photos/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$~', $path)) {
            Storage::disk('local')->delete($path);
        }
    }

    public function ensureTable(): void
    {
        if (self::$tableEnsured) {
            return;
        }

        DB::connection('pgsql')->statement('
            CREATE TABLE IF NOT EXISTS "Child_Photo" (
                "Child_Id" BIGINT PRIMARY KEY,
                "Photo_Path" TEXT NOT NULL,
                "Mime_Type" VARCHAR(60) NOT NULL,
                "Photo_Base64" TEXT NOT NULL,
                "Updated_At" TIMESTAMPTZ NOT NULL DEFAULT NOW()
            )
        ');

        self::$tableEnsured = true;
    }

    public function syncToDatabase(int $childId, ?string $path): void
    {
        if ($childId <= 0 || ! $path || ! Storage::disk('local')->exists($path)) {
            return;
        }

        try {
            $bytes = Storage::disk('local')->get($path);
            if ($bytes === null || $bytes === '') {
                return;
            }

            $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'jpg', 'jpeg' => 'image/jpeg',
                'webp' => 'image/webp',
                default => 'image/png',
            };

            $this->ensureTable();

            DB::connection('pgsql')->statement(
                'INSERT INTO "Child_Photo" ("Child_Id", "Photo_Path", "Mime_Type", "Photo_Base64", "Updated_At")
                 VALUES (?, ?, ?, ?, NOW())
                 ON CONFLICT ("Child_Id") DO UPDATE SET
                    "Photo_Path" = EXCLUDED."Photo_Path",
                    "Mime_Type" = EXCLUDED."Mime_Type",
                    "Photo_Base64" = EXCLUDED."Photo_Base64",
                    "Updated_At" = NOW()',
                [$childId, $path, $mime, base64_encode($bytes)]
            );
        } catch (Throwable $e) {
            Log::warning('ChildPhotos PostgreSQL sync skipped: '.$e->getMessage());
        }
    }

    /**
     * Retrieve a child's photo from PostgreSQL when not present on local disk
     * (e.g. when viewed from another teammate's laptop), caching it locally.
     *
     * @return array{bytes: string, mime: string}|null
     */
    public function fetchFromDatabase(int $childId, ?string $expectedPath = null): ?array
    {
        if ($childId <= 0) {
            return null;
        }

        try {
            $this->ensureTable();
            $row = DB::connection('pgsql')->selectOne(
                'SELECT "Photo_Path", "Mime_Type", "Photo_Base64" FROM "Child_Photo" WHERE "Child_Id" = ?',
                [$childId]
            );

            if (! $row || empty($row->Photo_Base64)) {
                return null;
            }

            $bytes = base64_decode((string) $row->Photo_Base64, true);
            if ($bytes === false || $bytes === '') {
                return null;
            }

            $targetPath = $expectedPath ?: (string) ($row->Photo_Path ?? '');
            if ($targetPath !== '' && preg_match('~^child-photos/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$~', $targetPath)) {
                try {
                    Storage::disk('local')->put($targetPath, $bytes);
                } catch (Throwable) {
                    // Serving directly from memory still succeeds even if local disk is read-only
                }
            }

            return [
                'bytes' => $bytes,
                'mime' => (string) ($row->Mime_Type ?: 'image/png'),
            ];
        } catch (Throwable $e) {
            Log::warning('ChildPhotos PostgreSQL fetch failed: '.$e->getMessage());

            return null;
        }
    }

    public function deleteFromDatabase(int $childId): void
    {
        if ($childId <= 0) {
            return;
        }

        try {
            $this->ensureTable();
            DB::connection('pgsql')->statement('DELETE FROM "Child_Photo" WHERE "Child_Id" = ?', [$childId]);
        } catch (Throwable) {
        }
    }
}
