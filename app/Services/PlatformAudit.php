<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Team;

/**
 * Records what platform admins do to a shop: plan changes, suspensions and
 * "log in as" sessions. Entries go to the "platform" log of THAT shop, so
 * they show up in the admin area and on the shop's own Activity page:
 * shop owners can always see what BandarOS staff did.
 */
class PlatformAudit
{
    public function log(Team $team, string $event, string $description): void
    {
        activity('platform')
            ->event($event)
            ->performedOn($team)
            ->causedBy(auth()->user())
            // Set explicitly: admin requests have no current team.
            ->tap(fn (Activity $activity) => $activity->team_id = $team->id)
            ->log($description);
    }
}
