<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Team;
use App\Models\User;

/**
 * Records what platform admins do to a shop: plan changes, suspensions and
 * "log in as" sessions. Entries go to the "platform" log of THAT shop, so
 * they show up in the admin area and on the shop's own Activity page:
 * shop owners can always see what BandarOS staff did.
 */
class PlatformAudit
{
    /**
     * $causer defaults to the logged-in user; pass the admin explicitly when
     * the session is logged in as someone else ("log in as").
     */
    public function log(Team $team, string $event, string $description, ?User $causer = null): void
    {
        activity('platform')
            ->event($event)
            ->performedOn($team)
            ->causedBy($causer ?? auth()->user())
            // Set explicitly: admin requests have no current team.
            ->tap(fn (Activity $activity) => $activity->team_id = $team->id)
            ->log($description);
    }
}
