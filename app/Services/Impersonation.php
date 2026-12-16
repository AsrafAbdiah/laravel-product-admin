<?php

namespace App\Services;

use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * "Log in as": a platform admin temporarily uses BandarOS as one of a shop's
 * members, to see exactly what they see.
 *
 * Safeguards: the admin re-enters their password first (password.confirm);
 * start and stop are written to the shop's audit log; the session ends by
 * itself after config('bandaros.impersonation_minutes'); and account
 * security actions are blocked meanwhile (see ImpersonationGuard).
 */
class Impersonation
{
    private const ADMIN = 'impersonation.admin_id';

    private const TEAM = 'impersonation.team_id';

    private const STARTED = 'impersonation.started_at';

    public function __construct(private PlatformAudit $audit) {}

    public function start(Request $request, User $admin, User $target, Team $team): void
    {
        $this->audit->log($team, 'impersonation_started', 'started viewing the shop as :member', $admin, $target);

        // The shop being viewed is kept in this session only (see teamId()),
        // so the user's own "current shop" isn't changed behind their back.
        Auth::guard('web')->login($target);

        // A fresh session id, and the admin's recent password check doesn't
        // carry over to the user being viewed.
        $request->session()->regenerate();
        $request->session()->forget('auth.password_confirmed_at');
        $request->session()->put([
            self::ADMIN => $admin->id,
            self::TEAM => $team->id,
            self::STARTED => now()->getTimestamp(),
        ]);
    }

    /**
     * Return to the admin's own account. Returns the shop that was being
     * viewed (to go back to its admin page), or null when the admin can no
     * longer be restored and the session was simply logged out.
     */
    public function stop(Request $request, bool $expired = false): ?Team
    {
        $admin = User::find($request->session()->get(self::ADMIN));
        $team = Team::find($request->session()->get(self::TEAM));
        $target = $request->user();

        $request->session()->forget([self::ADMIN, self::TEAM, self::STARTED]);

        // The admin was deleted or demoted meanwhile: just log out.
        if (! $admin?->isPlatformAdmin()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return null;
        }

        if ($team) {
            $how = $expired ? 'automatically stopped viewing (time limit)' : 'stopped viewing';
            $this->audit->log($team, 'impersonation_stopped', "{$how} the shop as :member", $admin, $target);
        }

        Auth::guard('web')->login($admin);
        $request->session()->regenerate();

        return $team;
    }

    public function active(Request $request): bool
    {
        return $request->hasSession() && $request->session()->has(self::ADMIN);
    }

    /**
     * The shop being viewed in this "log in as" session, or null when none.
     * SetCurrentTeam uses it instead of the user's saved current shop.
     */
    public function teamId(Request $request): ?int
    {
        return $this->active($request) ? (int) $request->session()->get(self::TEAM) : null;
    }

    public function expired(Request $request): bool
    {
        $started = (int) $request->session()->get(self::STARTED);

        return now()->getTimestamp() - $started > config('bandaros.impersonation_minutes') * 60;
    }

    /**
     * For the banner: the shop being viewed and when the session ends.
     *
     * @return array{team: ?Team, ends_at: Carbon}|null
     */
    public function details(Request $request): ?array
    {
        if (! $this->active($request)) {
            return null;
        }

        return [
            'team' => Team::find($request->session()->get(self::TEAM)),
            'ends_at' => now()->setTimestamp((int) $request->session()->get(self::STARTED))
                ->addMinutes(config('bandaros.impersonation_minutes')),
        ];
    }
}
