<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the /admin area (BandarOS staff only).
 *
 * Anyone else gets a 404, so the area's existence isn't revealed. When
 * config('bandaros.admin_requires_2fa') is on, an admin without two-factor
 * login is sent to set it up first; pass "setup" as a parameter on the one
 * route that page lives on (middleware 'platform.admin:setup').
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();

        abort_unless($user?->isPlatformAdmin(), Response::HTTP_NOT_FOUND);

        if ($mode !== 'setup' && config('bandaros.admin_requires_2fa') && ! $user->hasEnabledTwoFactorAuthentication()) {
            return redirect()->route('admin.account')
                ->with('error', 'Turn on two-factor login before using the admin area.');
        }

        return $next($request);
    }
}
