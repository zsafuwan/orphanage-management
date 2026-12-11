<?php

namespace App\Console\Commands;

use App\Services\DatabaseRecoveryService;
use Illuminate\Console\Command;

class RecoverDatabaseCommand extends Command
{
    protected $signature = 'db:recover
                            {backup? : Path to backup ZIP or folder (defaults to latest hourly backup)}
                            {--db=all : Target database (all, pgsql_local, pgsql_remote, sqlsrv, mysql, mariadb)}
                            {--recreate-db : Ensure/recreate dropped database before restoring tables}
                            {--no-files : Skip restoring uploaded files and metadata}
                            {--force : Skip interactive confirmation}';

    protected $description = 'Recover dropped databases, dropped tables, row data, and uploaded files from a backup archive';

    public function handle(DatabaseRecoveryService $recovery): int
    {
        $backup = $this->argument('backup') ?: $recovery->findLatestBackupPath();
        if (! $backup) {
            $this->error('No backup archive found in database/backups/hourly/. Run `php artisan db:backup-all` first.');

            return self::FAILURE;
        }

        $targetDb = (string) $this->option('db');
        if (! $this->option('force')) {
            if (! $this->confirm("Restore database target [{$targetDb}] from {$backup}? Existing table rows will be replaced.", false)) {
                $this->warn('Recovery cancelled.');

                return self::SUCCESS;
            }
        }

        $this->info("Recovering [{$targetDb}] from: {$backup}");
        $result = $recovery->recover(
            backupPath: $backup,
            targetDb: $targetDb,
            recreateDb: (bool) $this->option('recreate-db'),
            restoreFiles: ! (bool) $this->option('no-files'),
        );

        $rows = array_map(fn (array $db) => [
            $db['label'],
            strtoupper((string) $db['status']),
            $db['db_recreated'] ? 'YES' : 'NO',
            $db['tables_restored'],
            $db['rows_restored'],
            $db['error'] ? mb_substr((string) $db['error'], 0, 60) : '—',
        ], $result['databases']);

        $this->table(['Database', 'Status', 'DB Recreated', 'Tables', 'Rows', 'Note'], $rows);
        $this->info("Files/meta restored: {$result['files_restored']} | Duration: {$result['duration_ms']} ms");

        $anyFailed = collect($result['databases'])->contains(fn ($d) => $d['status'] === 'failed');

        return $anyFailed ? self::FAILURE : self::SUCCESS;
    }
}
