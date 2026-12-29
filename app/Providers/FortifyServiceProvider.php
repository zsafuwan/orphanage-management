<?php

namespace App\Providers;

/* @chisel-registration */

use App\Actions\Fortify\CreateNewUser;
/* @end-chisel-registration */
use App\Actions\Fortify\ResetUserPassword;
use App\Auth\SqlsrvUser;
use App\Auth\SqlsrvUserProvider;
use App\Services\DatabaseSecurityService;
use App\Services\LoginAccounts;
use App\Services\WelfareRequestRecords;
use App\Http\Responses\RoleLoginResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LoginResponse;
use Laravel\Fortify\Contracts\RegisterResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponse::class, RoleLoginResponse::class);
        $this->app->singleton(RegisterResponse::class, RoleLoginResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('sqlsrv_users', fn ($app) => new SqlsrvUserProvider($app->make(WelfareRequestRecords::class)));

        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        Fortify::authenticateUsing(function (Request $request) {
            $accounts = app(LoginAccounts::class);
            if (! $accounts->ready()) {
                throw ValidationException::withMessages(['email' => 'Account sign-in is not available yet. Please contact your administrator.']);
            }
            $email = strtolower(trim((string) $request->input('email')));
            $password = (string) $request->input('password');
            $security = app(DatabaseSecurityService::class);

            if ($email !== '' && ($lockedMinutes = $security->isAccountLocked($email)) !== null) {
                throw ValidationException::withMessages([
                    'email' => "Account is temporarily locked due to too many failed login attempts. Try again in {$lockedMinutes} minute(s).",
                ]);
            }

            $row = $email !== '' ? app(WelfareRequestRecords::class)->findUserByEmail($email, forLogin: true) : null;
            if ($row && ! empty($row['Password']) && Hash::check($password, (string) $row['Password']) && $accounts->destination($row['Role'] ?? null)) {
                $security->recordSuccessfulLogin($email, $request->ip());

                return SqlsrvUser::fromRow($row);
            }

            if ($email !== '') {
                $lockResult = $security->recordFailedLogin($email, $request->ip());
                if ($lockResult['locked']) {
                    throw ValidationException::withMessages([
                        'email' => "Account is temporarily locked due to too many failed login attempts. Try again in {$lockResult['remaining_minutes']} minute(s).",
                    ]);
                }
            }

            return null;
        });
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        /* @chisel-registration */
        Fortify::createUsersUsing(CreateNewUser::class);
        /* @end-chisel-registration */
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(function () {
            if (! config('fortify.login_page_enabled')) {
                return redirect('/');
            }

            return view('auth.login', [
                'accountsReady' => app(LoginAccounts::class)->ready(),
            ]);
        });

        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', [
            'email' => $request->email,
            'token' => $request->route('token'),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]));

        /* @chisel-email-verification */
        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));
        /* @end-chisel-email-verification */

        /* @chisel-registration */
        Fortify::registerView(function () {
            if (! config('fortify.login_page_enabled')) {
                return redirect('/');
            }

            return view('auth.register', [
                'accountsReady' => app(LoginAccounts::class)->ready(),
            ]);
        });
        /* @end-chisel-registration */

        /* @chisel-2fa */
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));
        /* @end-chisel-2fa */

        /* @chisel-password-confirmation */
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
        /* @end-chisel-password-confirmation */
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        /* @chisel-2fa */
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });
        /* @end-chisel-2fa */

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        /* @chisel-passkeys */
        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                ($request->input('credential.id') ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });
        /* @end-chisel-passkeys */
    }
}
