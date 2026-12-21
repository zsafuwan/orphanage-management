<?php

namespace App\Http\Middleware;

use App\Services\CareRecords;
use App\Services\DonationRecords;
use App\Services\InventoryRecords;
use App\Services\OrphanageDirectory;
use App\Services\StaffVolunteerRecords;
use App\Services\WelfareRequestRecords;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InvalidateSnapshotCacheOnWrite
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || $response->getStatusCode() >= 400) {
            return $response;
        }

        $path = ltrim($request->path(), '/');

        if (str_contains($path, 'inventory')) {
            InventoryRecords::forgetSnapshotCache();
            WelfareRequestRecords::forgetSnapshotCache();
        } elseif (str_contains($path, 'donation') || str_contains($path, 'donate') || str_contains($path, 'billplz')) {
            DonationRecords::forgetSnapshotCache();
        } elseif (str_contains($path, 'welfare')) {
            WelfareRequestRecords::forgetSnapshotCache();
            InventoryRecords::forgetSnapshotCache();
            OrphanageDirectory::forgetCache();
        } elseif (str_contains($path, 'staff') || str_contains($path, 'volunteer')) {
            StaffVolunteerRecords::forgetSnapshotCache();
            WelfareRequestRecords::forgetSnapshotCache();
        } elseif (str_contains($path, 'care')) {
            CareRecords::forgetSnapshotCache();
            OrphanageDirectory::forgetCache();
        } elseif (str_contains($path, 'register')) {
            WelfareRequestRecords::forgetSnapshotCache();
        }

        return $response;
    }
}
