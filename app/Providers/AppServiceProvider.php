<?php

namespace App\Providers;

use App\Services\PortalProfileService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        View::composer('layouts.portal', function ($view): void {
            $request = request();
            $isDirector = $request->routeIs('director.*') || $request->is('director*') || $request->query('view') === 'director' || $request->query('role') === 'director';
            $isStaff = ! $isDirector && ($request->routeIs('dashboard.staff') || $request->routeIs('staff.*') || $request->routeIs('*.staff') || $request->query('view') === 'staff' || $request->query('role') === 'staff');
            $portalView = $isDirector ? 'director' : ($isStaff ? 'staff' : 'admin');

            $view->with('portalAccount', app(PortalProfileService::class)->buildBasic(Auth::user(), $portalView));
        });

        View::composer('home', function ($view): void {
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
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(function (): Password {
            $rule = Password::min(8)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols();

            return app()->isProduction() ? $rule->uncompromised() : $rule;
        });
    }
}
