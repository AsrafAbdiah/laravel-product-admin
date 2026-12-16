<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\OwnershipReceivedNotification;
use App\Notifications\ShopDeletedNotification;
use App\Notifications\TeamInvitationNotification;
use App\Support\Roles;
use App\Support\ShopMembership;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Team membership: invitations, roles and removing members.
 */
class TeamService
{
    /**
     * Every member's role in the team, keyed by user id, in ONE query
     * (instead of asking each member for their role, which would be N+1).
     *
     * @return Collection<int, string>
     */
    public function memberRoles(Team $team): Collection
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.team_id', $team->id)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->pluck('roles.name', 'model_has_roles.model_id');
    }

    /**
     * Every shop $user belongs to, with their role and the number of members.
     *
     * @return Collection<int, ShopMembership>
     */
    public function shopsOf(User $user): Collection
    {
        $roles = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.model_id', $user->id)
            ->pluck('roles.name', 'model_has_roles.team_id');

        return $user->teams()->withCount('users')->orderBy('name')->get()
            ->toBase()
            ->map(fn (Team $team) => new ShopMembership($team, $roles->get($team->id), (int) $team->users_count));
    }

    /**
     * Open a new shop with $owner as its first member, and switch to it. One
     * transaction, so there is never a shop without an owner.
     */
    public function create(User $owner, string $name): Team
    {
        return DB::transaction(function () use ($owner, $name) {
            $team = Team::create(['name' => $name]);
            $owner->teams()->attach($team);
            $owner->switchTeam($team);
            $owner->setTeamRole($team, Roles::OWNER);

            return $team;
        });
    }

    /**
     * Invite someone by email. The token is random; only its hash is
     * stored, and the plain token goes out in the email link.
     */
    public function invite(Team $team, User $inviter, string $email, string $role): TeamInvitation
    {
        $token = Str::random(48);

        $invitation = $team->invitations()->create([
            'email' => mb_strtolower($email),
            'role' => $role,
            'token_hash' => TeamInvitation::hashToken($token),
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays(TeamInvitation::VALID_FOR_DAYS),
        ]);

        Notification::route('mail', $invitation->email)
            ->notify(new TeamInvitationNotification($invitation, $token));

        $this->log($team, 'member_invited', "invited :email as {$role}", email: $invitation->email);

        return $invitation;
    }

    /**
     * Join the team with the invited role and switch to it.
     */
    public function accept(TeamInvitation $invitation, User $user): Team
    {
        return DB::transaction(function () use ($invitation, $user) {
            // Locked: nobody joins a shop while it is being deleted.
            $team = $this->lock($invitation->team);

            $user->teams()->syncWithoutDetaching([$team->id]);
            $user->setTeamRole($team, $invitation->role);
            $user->switchTeam($team);
            $invitation->delete();

            // The "invited ali@..." entries are about this person from now on.
            $this->linkInvitedEntries($user, $invitation->email);

            $this->log($team, 'member_joined', "joined the shop as {$invitation->role}", $user);

            return $team;
        });
    }

    public function changeRole(Team $team, User $member, string $role): void
    {
        DB::transaction(function () use ($team, $member, $role) {
            $this->lock($team);
            $oldRole = $member->teamRole($team);
            $this->refuseOwner($oldRole);
            $member->setTeamRole($team, $role);

            $this->log($team, 'role_changed', "changed :member's role from {$oldRole} to {$role}", member: $member);
        });
    }

    /**
     * Take the member out of the team: their role there and the membership.
     * If it was their current team, the middleware moves them to another
     * team on their next request.
     */
    public function removeMember(Team $team, User $member): void
    {
        DB::transaction(function () use ($team, $member) {
            $this->lock($team);
            $this->refuseOwner($member->teamRole($team));
            $this->detach($team, $member);

            $this->log($team, 'member_removed', 'removed :member (:email) from the shop', member: $member);
        });
    }

    /**
     * Leave of your own accord. The owner can't: they hand the shop over first.
     */
    public function leave(Team $team, User $member): void
    {
        DB::transaction(function () use ($team, $member) {
            $this->lock($team);
            $this->refuseOwner($member->teamRole($team));
            $this->detach($team, $member);

            $this->log($team, 'member_left', 'left the shop', $member);
        });
    }

    /**
     * Make $newOwner the owner, and the old owner an admin. The team row is
     * locked, so two handovers at once can't leave two owners, or none.
     *
     * @throws ValidationException when $newOwner can't take over
     */
    public function transfer(Team $team, User $owner, User $newOwner): void
    {
        DB::transaction(function () use ($team, $owner, $newOwner) {
            $this->lock($team);

            $allowed = $owner->teamRole($team) === Roles::OWNER
                && $newOwner->isNot($owner)
                && $newOwner->belongsToTeam($team)
                && $newOwner->hasVerifiedEmail();

            if (! $allowed) {
                throw ValidationException::withMessages(['new_owner' => 'Choose a member of this shop with a verified email address.']);
            }

            $newOwner->setTeamRole($team, Roles::OWNER);
            $owner->setTeamRole($team, Roles::ADMIN);

            $this->log($team, 'ownership_transferred', 'handed the shop over to :member', $owner, $newOwner);

            DB::afterCommit(fn () => $newOwner->notify(new OwnershipReceivedNotification($team, $owner->name)));
        });
    }

    /**
     * Delete a shop and everything in it, for good. Other members are told by email.
     */
    public function delete(Team $team, User $owner): void
    {
        DB::transaction(function () use ($team, $owner) {
            $this->lock($team);
            $others = $team->users()->whereKeyNot($owner->id)->get();

            // Products before categories: a category with products can't be
            // deleted. Straight to the tables, because this includes the trash
            // and needs no audit entries: the shop's log is deleted too.
            $photos = DB::table('products')->where('team_id', $team->id)->get(['image_path', 'thumbnail_path'])
                ->flatMap(fn (object $product) => [$product->image_path, $product->thumbnail_path])
                ->filter()->values()->all();
            DB::table('products')->where('team_id', $team->id)->delete();
            DB::table('categories')->where('team_id', $team->id)->delete();

            // These have no foreign key to the team, so nothing cascades.
            DB::table('model_has_roles')->where('team_id', $team->id)->delete();
            DB::table('model_has_permissions')->where('team_id', $team->id)->delete();
            DB::table('notifications')->where('data->team_id', $team->id)->delete();

            // Memberships, invitations, stock history and the audit log cascade.
            $team->delete();

            // Files can't be rolled back, so they go only once the rows are gone.
            DB::afterCommit(function () use ($team, $photos, $others) {
                Storage::disk('public')->delete($photos);
                Storage::disk('local')->deleteDirectory("exports/{$team->id}");
                Notification::send($others, new ShopDeletedNotification($team->name));
            });
        });
    }

    /**
     * Part of deleting an account: the shop's log says why this member is gone.
     */
    public function recordAccountDeleted(Team $team, User $member): void
    {
        $this->log($team, 'member_left', 'deleted their account and left the shop', $member);
    }

    /**
     * Hold several teams' rows at once, always in the same order so two
     * requests can't wait for each other.
     *
     * @param  array<int, int>  $teamIds
     */
    public function lockAll(array $teamIds): void
    {
        Team::query()->whereKey($teamIds)->orderBy('id')->lockForUpdate()->get(['id']);
    }

    /**
     * Wait for, then hold, the team's row, so membership changes, handovers
     * and deletion happen one at a time. Use inside a transaction.
     */
    private function lock(Team $team): Team
    {
        return Team::query()->lockForUpdate()->findOrFail($team->id);
    }

    /**
     * The policy already refuses this; checked again under the lock in case
     * the person became the owner a moment ago.
     */
    private function refuseOwner(?string $role): void
    {
        abort_if($role === Roles::OWNER, 403, 'The owner must hand the shop over first.');
    }

    private function detach(Team $team, User $member): void
    {
        $member->setTeamRole($team, null);
        $member->teams()->detach($team);

        if ($member->current_team_id === $team->id) {
            $member->forceFill(['current_team_id' => null])->save();
        }
    }

    /**
     * Remember that the "invited ali@..." entries are about this person, so
     * they can still be found if the address changes. Only call it for an
     * address the person has proved is theirs.
     */
    public function linkInvitedEntries(User $user, string $email): void
    {
        $this->invitedEntries($email)->each(function (Activity $entry) use ($user) {
            $entry->properties = collect($entry->properties)->merge(['member_id' => $user->id]);
            $entry->save();
        });
    }

    /**
     * The "invited ..." audit entries for an email address, in any shop.
     *
     * @return Collection<int, Activity>
     */
    public function invitedEntries(string $email): Collection
    {
        return Activity::withoutGlobalScope('team')
            ->where('event', 'member_invited')
            ->whereIn('description', array_map(
                fn (string $role) => Activity::withNames("invited :email as {$role}", '', mb_strtolower($email)),
                Roles::assignable(),
            ))
            ->get()->toBase();
    }

    /**
     * Write a team event to the audit log. The team is set explicitly: the
     * person acting may currently be working in a different team.
     *
     * When it's about someone else, $description has :member or :email where
     * they are named (see Activity::nameMember).
     */
    private function log(Team $team, string $event, string $description, ?User $causer = null, ?User $member = null, ?string $email = null): void
    {
        activity('team')
            ->event($event)
            ->performedOn($team)
            ->causedBy($causer ?? auth()->user())
            ->tap(function (Activity $activity) use ($team, $description, $member, $email) {
                $activity->team_id = $team->id;

                if ($member || $email) {
                    $activity->nameMember($description, $member, $email);
                }
            })
            ->log($description);
    }
}
