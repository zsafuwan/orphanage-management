<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Throwable;

class LoginAccounts
{
    public function ready(): bool
    {
        try {
            if (Cache::get('sqlsrv_login_accounts_ready') === true) {
                return true;
            }

            $isReady = app(WelfareRequestRecords::class)->hasAuthColumns();
            if ($isReady) {
                Cache::put('sqlsrv_login_accounts_ready', true, 60);
            }

            return $isReady;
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
