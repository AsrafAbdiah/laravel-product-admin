<?php

namespace App\Http\Middleware;

use App\Services\Impersonation;
use App\Support\CurrentTeam;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentTeam
{
    public function __construct(private CurrentTeam $currentTeam, private Impersonation $impersonation) {}

    /**
     * Work out which team this request belongs to. Runs after the auth
     * middleware, so the user is already known.
     *
     * With "team:optional" someone without a usable shop (none at all, or only
     * suspended ones) is let through with NO current team. Team-scoped queries
     * are then unfiltered, so those routes must only read the user's own data.
     */
    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $user = $request->user();
        $optional = $mode === 'optional';

        if ($user) {
            // During "log in as", the shop being viewed comes from the session,
            // not from the user's saved current shop (which stays untouched).
            $viewingTeamId = $this->impersonation->teamId($request);
            $team = $viewingTeamId
                ? $user->teams()->whereKey($viewingTeamId)->first()
                : $user->currentTeam;

            // If the user has no current team, or was removed from it,
            // fall back to the first team they still belong to.
            if (! $team || ! $user->belongsToTeam($team)) {
                $team = $user->teams()->orderBy('teams.id')->first();

                if ($team) {
                    $user->switchTeam($team);
                }
            }

            if ($team === null && $optional) {
                return $next($request);
            }

            // BandarOS staff usually belong to no shop: send them to their own area.
            if ($team === null && $user->isPlatformAdmin() && ! $request->expectsJson()) {
                return redirect()->route('admin.overview');
            }

            // Fail closed: without a team, team-scoped queries would not be
            // filtered, so a user with no team is not let in at all. On the web
            // they go to the page where they can start a shop or close their account.
            if ($team === null) {
                abort_if($request->expectsJson(), Response::HTTP_FORBIDDEN, 'You are not a member of any team.');

                // Keep messages such as "You left the shop" for the page they end up on.
                $request->session()->reflash();

                return redirect()->route('settings.privacy');
            }

            // A suspended shop can't be used: move to another shop the user
            // belongs to, or explain why they can't get in.
            if ($team->isSuspended()) {
                $active = $user->teams()->whereNull('suspended_at')->orderBy('teams.id')->first();

                if (! $active && $optional) {
                    return $next($request);
                }

                if (! $active) {
                    abort_if($request->expectsJson(), Response::HTTP_FORBIDDEN, 'This shop is suspended.');

                    return response()->view('errors.shop-suspended', ['team' => $team], Response::HTTP_FORBIDDEN);
                }

                $user->switchTeam($active);
                $team = $active;
            }

            $this->currentTeam->set($team);

            // Roles and permissions are per team. Drop any that were loaded on
            // this user object for another team (long-running servers can reuse it).
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }

        return $next($request);
    }
}
