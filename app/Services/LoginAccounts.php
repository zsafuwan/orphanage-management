<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

class LoginAccounts
{
    public function ready(): bool
    {
        try {
            return (bool) Cache::remember(
                'sqlsrv_login_accounts_ready',
                60,
                fn () => app(WelfareRequestRecords::class)->hasAuthColumns()
            );
        } catch (Throwable) {
            return false;
        }
    }

    public function destination(?string $role): ?string
    {
        return match (strtolower(trim($role ?? ''))) {
            'admin', 'administrator' => '/dashboard',
            'director' => '/director',
            'staff', 'staff caregiver', 'caregiver' => '/dashboard/staff',
            'volunteer' => '/volunteer',
            default => null,
        };
    }
}
