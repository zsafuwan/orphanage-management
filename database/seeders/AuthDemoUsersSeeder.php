<?php

namespace Database\Seeders;

use App\Services\WelfareRequestRecords;
use Illuminate\Database\Seeder;

class AuthDemoUsersSeeder extends Seeder
{
    public function run(): void
    {
        $records = app(WelfareRequestRecords::class);
        $records->ensureAuthColumns();

        $accounts = [
            ['email' => 'admin@hopehaven.org', 'name' => 'Sister Grace', 'role' => 'Admin'],
            ['email' => 'director@hopehaven.org', 'name' => 'Sister Sarah', 'role' => 'Director'],
            ['email' => 'staff@hopehaven.org', 'name' => 'Nurse Mary', 'role' => 'Staff'],
            ['email' => 'volunteer@hopehaven.org', 'name' => 'Elena Rostova', 'role' => 'Volunteer'],
        ];

        foreach ($accounts as $account) {
            $records->upsertAuthUser(
                $account['name'],
                $account['role'],
                $account['email'],
                'Password@2026'
            );
        }
    }
}
