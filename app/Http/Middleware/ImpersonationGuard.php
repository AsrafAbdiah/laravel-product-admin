<?php

namespace App\Http\Middleware;

use App\Services\Impersonation;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs on every web request while a platform admin is logged in as someone
 * ("log in as"): ends the session after the time limit, turns "log out"
 * into "stop viewing", and blocks account-security actions that only the
 * real account owner should take.
 */
class ImpersonationGuard
{
    /**
     * Route names that change someone's login or security, or reach the admin area.
     */
    private const BLOCKED = [
        'user-password.update',
        'user-profile-information.update',
        'two-factor.*',
        'password.confirm.store',
        'settings.tokens.store',
        'settings.tokens.destroy',
        'settings.sessions.destroy',
        'invitations.accept',
        // Closing accounts and shops, or taking someone's data, is never staff's to do.
        'privacy.*',
        'shops.*',
        // The audit log records one shop; don't wander into the user's other shops.
        'teams.switch',
        'admin.*',
    ];

    public function __construct(private Impersonation $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->impersonation->active($request) || $request->routeIs('impersonation.stop')) {
            return $next($request);
        }

        if ($this->impersonation->expired($request) || $request->routeIs('logout')) {
            $expired = ! $request->routeIs('logout');
            $team = $this->impersonation->stop($request, expired: $expired);

            return $team
                ? redirect()->route('admin.shops.show', $team)->with('success', $expired
                    ? 'Your "log in as" session ended after '.config('bandaros.impersonation_minutes').' minutes.'
                    : 'You\'re back in your own account.')
                : redirect()->route('login');
        }

        if ($request->routeIs(...self::BLOCKED)) {
            $message = 'Not available while viewing as someone else. Stop viewing first.';

            abort_if($request->expectsJson(), Response::HTTP_FORBIDDEN, $message);

            return back(fallback: route('dashboard'))->with('error', $message);
        }

        return $next($request);
    }
}
