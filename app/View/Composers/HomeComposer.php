<?php

namespace App\View\Composers;

use App\Services\LoginAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class HomeComposer
{
    public function compose(View $view): void
    {
        $view->with('portalDestination', app(LoginAccounts::class)->destination(auth()->user()?->role) ?? route('dashboard'));

        $stats = [
            'children_count' => 0,
            'orphanages_count' => 0,
            'pass_rate' => '0%',
            'health_records_count' => 0,
        ];

        try {
            $pgsql = DB::connection('pgsql');
            $stats['children_count'] = $pgsql->table('Child')->count();
            $stats['orphanages_count'] = app(\App\Services\OrphanageDirectory::class)->count();

            $eduTotal = $pgsql->table('Education_Record')->whereNotNull('Child_Result')->count();
            if ($eduTotal > 0) {
                $eduPass = $pgsql->table('Education_Record')->where('Child_Result', '>=', 50)->count();
                $stats['pass_rate'] = round(($eduPass / $eduTotal) * 100, 1).'%';
            }

            $stats['health_records_count'] = $pgsql->table('Medical_Record')->count()
                + $pgsql->table('Health_Appointment')->count();
        } catch (\Throwable) {
        }

        $view->with('homeStats', $stats);
    }
}
