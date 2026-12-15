<?php

namespace App\Console\Commands;

use App\Services\FullDatabaseBackupService;
use Illuminate\Console\Command;

class BackupAllDatabasesCommand extends Command
{
    protected $signature = 'db:backup-all
                            {--keep=24 : Number of hourly backup archives to retain}
                            {--online-only : Back up only databases that are currently online}
                            {--no-zip : Keep uncompressed backup folder instead of creating a ZIP archive}';

    protected $description = 'Back up databases (schema DDL + row data), profile metadata, and uploaded files into a timestamped archive';

    public function handle(FullDatabaseBackupService $backup): int
    {
        $keep = max(1, (int) $this->option('keep'));
        $zip = ! (bool) $this->option('no-zip');
        $onlineOnly = (bool) $this->option('online-only');

        $this->info($onlineOnly ? 'Starting online-only multi-database backup...' : 'Starting full multi-database backup...');
        $result = $backup->run($keep, $zip, $onlineOnly);

        $rows = array_map(fn (array $db) => [
            $db['label'],
            match ($db['status']) {
                'online' => 'ONLINE',
                'skipped_offline' => 'SKIPPED (OFFLINE)',
                default => 'CACHED FALLBACK',
            },
            $db['tables'],
            $db['rows'],
            $db['source'],
        ], $result['databases']);

        $this->table(['Database', 'Status', 'Tables', 'Rows', 'Source'], $rows);

        $kb = number_format($result['size_bytes'] / 1024, 1);
        $this->info("Archive: {$result['archive_path']} ({$kb} KB)");
        foreach ($result['sync_targets'] ?? [] as $target) {
            if (($target['status'] ?? '') === 'synced') {
                $this->info("Cloud sync: {$target['path']} (pruned: {$target['pruned']})");
            } else {
                $this->warn("Cloud sync failed ({$target['dir']}): {$target['error']}");
            }
        }
        $this->info("Uploaded files backed up: {$result['uploaded_files_count']} | Duration: {$result['duration_ms']} ms | Old backups pruned: {$result['pruned_count']}");

        return self::SUCCESS;
    }
}
