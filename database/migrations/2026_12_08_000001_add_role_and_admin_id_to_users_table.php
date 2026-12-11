<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role', 32)->default('volunteer')->after('password');
            }
            if (! Schema::hasColumn('users', 'admin_id')) {
                $table->string('admin_id', 64)->nullable()->after('role');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $drop = array_values(array_filter(
                ['role', 'admin_id'],
                fn (string $column) => Schema::hasColumn('users', $column)
            ));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
