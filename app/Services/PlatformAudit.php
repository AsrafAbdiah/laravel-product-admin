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
     * the session is logged in as someone else ("log in as"). When the entry
     * is about a $member, $description has :member where they are named.
     */
    public function log(Team $team, string $event, string $description, ?User $causer = null, ?User $member = null): void
    {
        activity('platform')
            ->event($event)
            ->performedOn($team)
            ->causedBy($causer ?? auth()->user())
            // Set explicitly: admin requests have no current team.
            ->tap(function (Activity $activity) use ($team, $description, $member) {
                $activity->team_id = $team->id;

                if ($member) {
                    $activity->nameMember($description, $member);
                }
            })
            ->log($description);
    }
}
