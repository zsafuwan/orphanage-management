<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('Child', 'Child_Photo_Path')) {
            Schema::table('Child', function (Blueprint $table) {
                $table->string('Child_Photo_Path', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        // Existing installations may already use this column for private photos.
    }
};
