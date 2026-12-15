<?php

namespace App\Http\Middleware;

use App\Services\LoginAccounts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePortalRole
{
    public function handle(Request $request, Closure $next, string ...$allowedRoles): Response
    {
        $user = $request->user();
        if (! $user) {
            return redirect()->route('login');
        }

        $rawRole = strtolower(trim((string) ($user->role ?? '')));
        $normalizedRole = match ($rawRole) {
            'admin', 'administrator' => 'admin',
            'director' => 'director',
            'staff', 'staff caregiver', 'caregiver' => 'staff',
            'volunteer' => 'volunteer',
            default => $rawRole,
        };

        $allowed = array_map(fn (string $r) => strtolower(trim($r)), $allowedRoles);
        if (in_array($normalizedRole, $allowed, true)) {
            return $next($request);
        }

        $destination = app(LoginAccounts::class)->destination($rawRole) ?? '/';

        return redirect($destination);
    }
}
