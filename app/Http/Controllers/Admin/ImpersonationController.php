<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use App\Services\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ImpersonationController extends Controller
{
    public function __construct(private Impersonation $impersonation) {}

    /**
     * A confirmation page. It's a GET so that Fortify's password check
     * (password.confirm) can send the admin back to it afterwards.
     */
    public function create(Team $team, User $user): View
    {
        $this->ensureAllowed($team, $user);

        return view('admin.impersonate', [
            'team' => $team,
            'user' => $user,
            'minutes' => config('bandaros.impersonation_minutes'),
        ]);
    }

    public function store(Request $request, Team $team, User $user): RedirectResponse
    {
        $this->ensureAllowed($team, $user);

        if ($team->isSuspended()) {
            return redirect()->route('admin.shops.show', $team)
                ->with('error', 'This shop is suspended. Lift the suspension to log in as one of its members.');
        }

        $this->impersonation->start($request, $request->user(), $user, $team);

        return redirect()->route('dashboard')->with('success', "You're now viewing {$team->name} as {$user->name}.");
    }

    /**
     * Back to the admin's own account. Open to the impersonated session
     * (which isn't an admin), so it only needs to be logged in.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if (! $this->impersonation->active($request)) {
            return redirect()->route('dashboard');
        }

        $team = $this->impersonation->stop($request);

        return $team
            ? redirect()->route('admin.shops.show', $team)->with('success', 'You\'re back in your own account.')
            : redirect()->route('login');
    }

    /**
     * Only members of this shop, and never another platform admin.
     */
    private function ensureAllowed(Team $team, User $user): void
    {
        abort_unless($user->belongsToTeam($team), 404);
        abort_if($user->isPlatformAdmin(), 403, 'Platform admins cannot be impersonated.');
    }
}
