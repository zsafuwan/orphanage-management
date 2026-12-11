<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StaffResumes
{
    public const RULES = ['file', 'max:10240', 'mimes:pdf,doc,docx'];

    private const PATH_PATTERN = '~^staff-resumes/[a-zA-Z0-9]+\.(pdf|doc|docx)$~';

    private const META_STORE = 'app/staff_resumes.json';

    private const ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx'];

    public function ensureColumns(ConnectionInterface $conn): bool
    {
        try {
            $cols = $conn->select("SHOW COLUMNS FROM `qualification` LIKE 'Resume_Path'");
            if (! empty($cols)) {
                return true;
            }

            $conn->statement(
                'ALTER TABLE `qualification` '
                .'ADD COLUMN `Resume_Path` VARCHAR(255) NULL, '
                .'ADD COLUMN `Resume_Name` VARCHAR(180) NULL, '
                .'ADD COLUMN `Resume_Uploaded_At` DATETIME NULL'
            );

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function store(UploadedFile $file): array
    {
        $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'pdf');
        if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            $clientExt = strtolower($file->getClientOriginalExtension() ?: '');
            $ext = in_array($clientExt, self::ALLOWED_EXTENSIONS, true) ? $clientExt : 'pdf';
        }

        $filename = Str::random(40).'.'.$ext;
        $path = Storage::disk('local')->putFileAs('staff-resumes', $file, $filename);
        $origName = trim((string) $file->getClientOriginalName());
        if ($origName === '') {
            $origName = 'resume.'.$ext;
        }

        return [
            'path' => $path,
            'name' => mb_substr($origName, 0, 180),
            'uploaded_at' => now()->toDateTimeString(),
        ];
    }

    public function discard(?string $path): void
    {
        if (! $path || ! preg_match(self::PATH_PATTERN, $path)) {
            return;
        }

        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    public function saveRecord(int $staffId, ?int $userId, array $stored, ?ConnectionInterface $conn = null): ?string
    {
        $previousPath = null;
        $all = $this->readMeta();
        if (isset($all[(string) $staffId]['path'])) {
            $previousPath = (string) $all[(string) $staffId]['path'];
        }

        if ($conn !== null && $this->ensureColumns($conn)) {
            try {
                $existing = $conn->table('staff_qualification as sq')
                    ->join('qualification as q', 'q.Qualification_id', '=', 'sq.Qualification_Id')
                    ->where('sq.Staff_Id', $staffId)
                    ->whereNotNull('q.Resume_Path')
                    ->orderByDesc('sq.Staff_Qualification_Id')
                    ->select([
                        'sq.Staff_Qualification_Id',
                        'q.Qualification_id',
                        'q.Resume_Path',
                    ])
                    ->first();

                $qualLabel = mb_substr((string) $stored['name'], 0, 100);

                if ($existing) {
                    if (! empty($existing->Resume_Path)) {
                        $previousPath = (string) $existing->Resume_Path;
                    }
                    $conn->table('qualification')
                        ->where('Qualification_id', $existing->Qualification_id)
                        ->update([
                            'Qualification_name' => $qualLabel,
                            'Resume_Path' => $stored['path'],
                            'Resume_Name' => $stored['name'],
                            'Resume_Uploaded_At' => $stored['uploaded_at'],
                        ]);
                    $conn->table('staff_qualification')
                        ->where('Staff_Qualification_Id', $existing->Staff_Qualification_Id)
                        ->update([
                            'Year_Obtained' => (int) date('Y'),
                        ]);
                } else {
                    $qualId = (int) $conn->table('qualification')->insertGetId([
                        'Qualification_name' => $qualLabel,
                        'Resume_Path' => $stored['path'],
                        'Resume_Name' => $stored['name'],
                        'Resume_Uploaded_At' => $stored['uploaded_at'],
                    ], 'Qualification_id');

                    $conn->table('staff_qualification')->insert([
                        'Staff_Id' => $staffId,
                        'Qualification_Id' => $qualId,
                        'Year_Obtained' => (int) date('Y'),
                    ]);
                }
            } catch (\Throwable) {
            }
        }

        $all[(string) $staffId] = [
            'staff_id' => $staffId,
            'user_id' => $userId,
            'path' => $stored['path'],
            'name' => $stored['name'],
            'uploaded_at' => $stored['uploaded_at'],
        ];
        $this->writeMeta($all);

        return $previousPath;
    }

    public function clearRecord(int $staffId, ?ConnectionInterface $conn = null): void
    {
        $paths = [];
        $all = $this->readMeta();
        if (isset($all[(string) $staffId]['path'])) {
            $paths[] = (string) $all[(string) $staffId]['path'];
            unset($all[(string) $staffId]);
            $this->writeMeta($all);
        }

        if ($conn !== null && $this->hasResumeColumns($conn)) {
            try {
                $rows = $conn->table('staff_qualification as sq')
                    ->join('qualification as q', 'q.Qualification_id', '=', 'sq.Qualification_Id')
                    ->where('sq.Staff_Id', $staffId)
                    ->whereNotNull('q.Resume_Path')
                    ->select([
                        'sq.Staff_Qualification_Id',
                        'q.Qualification_id',
                        'q.Resume_Path',
                    ])
                    ->get();

                $sqIds = [];
                $qualIds = [];
                foreach ($rows as $row) {
                    if (! empty($row->Resume_Path)) {
                        $paths[] = (string) $row->Resume_Path;
                    }
                    $sqIds[] = (int) $row->Staff_Qualification_Id;
                    $qualIds[] = (int) $row->Qualification_id;
                }

                if (! empty($sqIds)) {
                    $conn->table('staff_qualification')->whereIn('Staff_Qualification_Id', $sqIds)->delete();
                }
                if (! empty($qualIds)) {
                    $conn->table('qualification')->whereIn('Qualification_id', $qualIds)->delete();
                }
            } catch (\Throwable) {
            }
        }

        foreach (array_unique(array_filter($paths)) as $p) {
            $this->discard($p);
        }
    }

    public function findForStaff(int $staffId, ?ConnectionInterface $conn = null): ?array
    {
        if ($staffId <= 0) {
            return null;
        }

        $raw = null;
        if ($conn !== null && $this->hasResumeColumns($conn)) {
            try {
                $row = $conn->table('staff_qualification as sq')
                    ->join('qualification as q', 'q.Qualification_id', '=', 'sq.Qualification_Id')
                    ->where('sq.Staff_Id', $staffId)
                    ->whereNotNull('q.Resume_Path')
                    ->orderByDesc('sq.Staff_Qualification_Id')
                    ->select([
                        'q.Resume_Path',
                        'q.Resume_Name',
                        'q.Resume_Uploaded_At',
                    ])
                    ->first();

                if ($row && ! empty($row->Resume_Path)) {
                    $raw = [
                        'staff_id' => $staffId,
                        'path' => (string) $row->Resume_Path,
                        'name' => (string) ($row->Resume_Name ?: basename((string) $row->Resume_Path)),
                        'uploaded_at' => $row->Resume_Uploaded_At ? (string) $row->Resume_Uploaded_At : null,
                    ];
                }
            } catch (\Throwable) {
            }
        }

        if ($raw === null) {
            $all = $this->readMeta();
            if (isset($all[(string) $staffId]) && ! empty($all[(string) $staffId]['path'])) {
                $entry = $all[(string) $staffId];
                $raw = [
                    'staff_id' => $staffId,
                    'path' => (string) $entry['path'],
                    'name' => (string) ($entry['name'] ?? basename((string) $entry['path'])),
                    'uploaded_at' => $entry['uploaded_at'] ?? null,
                ];
            }
        }

        if ($raw === null || ! preg_match(self::PATH_PATTERN, $raw['path']) || ! Storage::disk('local')->exists($raw['path'])) {
            return null;
        }

        return $this->formatRecord($staffId, $raw['path'], $raw['name'], $raw['uploaded_at']);
    }

    public function allMap(?ConnectionInterface $conn = null): array
    {
        $merged = [];

        foreach ($this->readMeta() as $key => $entry) {
            $sid = (int) ($entry['staff_id'] ?? $key);
            if ($sid > 0 && ! empty($entry['path'])) {
                $merged[$sid] = [
                    'staff_id' => $sid,
                    'path' => (string) $entry['path'],
                    'name' => (string) ($entry['name'] ?? basename((string) $entry['path'])),
                    'uploaded_at' => $entry['uploaded_at'] ?? null,
                ];
            }
        }

        if ($conn !== null && $this->hasResumeColumns($conn)) {
            try {
                $rows = $conn->table('staff_qualification as sq')
                    ->join('qualification as q', 'q.Qualification_id', '=', 'sq.Qualification_Id')
                    ->whereNotNull('q.Resume_Path')
                    ->orderBy('sq.Staff_Qualification_Id', 'asc')
                    ->select([
                        'sq.Staff_Id',
                        'q.Resume_Path',
                        'q.Resume_Name',
                        'q.Resume_Uploaded_At',
                    ])
                    ->get();

                foreach ($rows as $row) {
                    $sid = (int) $row->Staff_Id;
                    if ($sid > 0 && ! empty($row->Resume_Path)) {
                        $merged[$sid] = [
                            'staff_id' => $sid,
                            'path' => (string) $row->Resume_Path,
                            'name' => (string) ($row->Resume_Name ?: basename((string) $row->Resume_Path)),
                            'uploaded_at' => $row->Resume_Uploaded_At ? (string) $row->Resume_Uploaded_At : null,
                        ];
                    }
                }
            } catch (\Throwable) {
            }
        }

        $result = [];
        foreach ($merged as $sid => $item) {
            if (! preg_match(self::PATH_PATTERN, $item['path']) || ! Storage::disk('local')->exists($item['path'])) {
                continue;
            }
            $result[$sid] = $this->formatRecord($sid, $item['path'], $item['name'], $item['uploaded_at']);
        }

        return $result;
    }

    public function streamResponse(array $record, bool $download = false)
    {
        $path = (string) ($record['path'] ?? '');
        abort_unless(preg_match(self::PATH_PATTERN, $path), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        $name = (string) ($record['name'] ?? basename($path));
        $headers = [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $isPdf = str_ends_with(strtolower($path), '.pdf');
        if (! $download && $isPdf) {
            return Storage::disk('local')->response($path, $name, $headers);
        }

        return Storage::disk('local')->download($path, $name, $headers);
    }

    private function formatRecord(int $staffId, string $path, string $name, ?string $uploadedAt): array
    {
        return [
            'staff_id' => $staffId,
            'path' => $path,
            'name' => $name,
            'uploaded_at' => $uploadedAt,
            'view_url' => route('staff.resume.show', ['staff' => $staffId]),
            'download_url' => route('staff.resume.show', ['staff' => $staffId, 'download' => 1]),
        ];
    }

    private function hasResumeColumns(ConnectionInterface $conn): bool
    {
        try {
            $cols = $conn->select("SHOW COLUMNS FROM `qualification` LIKE 'Resume_Path'");

            return ! empty($cols);
        } catch (\Throwable) {
            return false;
        }
    }

    private function readMeta(): array
    {
        $path = storage_path(self::META_STORE);
        if (! file_exists($path)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    private function writeMeta(array $data): void
    {
        $path = storage_path(self::META_STORE);
        $dir = dirname($path);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
