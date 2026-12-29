<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class EnableChildPhotos extends Command
{
    protected $signature = 'care:enable-child-photos';

    protected $description = 'Add an optional private photo path to the existing Child table';

    public function handle(): int
    {
        if (! Schema::hasTable('Child')) {
            $this->error('The existing Child table was not found. No table was created.');

            return self::FAILURE;
        }
        $migration = require database_path('migrations/care/2026_12_25_000001_add_child_photo_path.php');
        $migration->up();
        $this->info('Child_Photo_Path is available on the existing Child table.');

        return self::SUCCESS;
    }
}
