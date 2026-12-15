<?php

namespace App\Console\Commands;

use App\Services\OfflineSyncService;
use Illuminate\Console\Command;

class SyncOfflineQueueCommand extends Command
{
    protected $signature = 'db:sync-offline {--db=all : Target database key (all, pgsql_remote, sqlsrv, mysql, mariadb)}';

    protected $description = 'Replay queued offline database writes to online remote databases';

    public function handle(OfflineSyncService $sync): int
    {
        $target = (string) $this->option('db');
        $result = $sync->syncAll($target);

        if ($result['pending_before'] === 0) {
            $this->info('No pending offline writes in queue.');

            return self::SUCCESS;
        }

        $rows = array_map(fn (array $r) => [
            $r['label'],
            strtoupper((string) $r['status']),
            $r['synced'],
            $r['failed'],
            $r['remaining'],
            $r['error'] ? mb_substr((string) $r['error'], 0, 60) : '—',
        ], $result['results']);

        if (! empty($rows)) {
            $this->table(['Database', 'Status', 'Synced', 'Failed', 'Remaining', 'Note'], $rows);
        }

        $this->info("Pending before: {$result['pending_before']} | Synced: {$result['total_synced']} | Remaining: {$result['remaining']}");

        return self::SUCCESS;
    }
}
