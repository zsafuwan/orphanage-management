<?php

namespace App\Console\Commands;

use App\Services\DatabaseSecurityService;
use Illuminate\Console\Command;

class ApplyDatabaseSecurityCommand extends Command
{
    protected $signature = 'db:apply-security {--verify : Run live security verification checks after applying}';

    protected $description = 'Apply and optionally verify database-level security controls across PostgreSQL and SQL Server';

    public function handle(DatabaseSecurityService $security): int
    {
        $this->info('Applying database-level security controls...');

        $applied = $security->applyAll();
        $this->table(
            ['Control', 'Status', 'Details'],
            array_map(fn (array $row) => [$row['control'], $row['status'], $row['details']], $applied)
        );

        if (! $this->option('verify')) {
            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('Running live database security verification checks...');

        $checks = $security->verifyAll();
        $this->table(
            ['Control', 'Result', 'Verification Details'],
            array_map(fn (array $c) => [$c['control'], $c['passed'] ? 'PASS' : 'FAIL', $c['details']], $checks)
        );

        $allPassed = collect($checks)->every(fn (array $c) => $c['passed']);

        return $allPassed ? self::SUCCESS : self::FAILURE;
    }
}
