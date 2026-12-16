<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use App\Support\ShopMembership;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Deletes someone's account and their personal data, for good.
 *
 * Shops only they use are deleted too. Other shops keep their stock history
 * and audit log, which are business records, but without the person's name.
 */
class AccountDeletion
{
    public function __construct(private TeamService $teams) {}

    /**
     * Shops that must be handed over or deleted first: they own them, and
     * other people work in them.
     *
     * @return Collection<int, ShopMembership>
     */
    public function shopsToSettleFirst(User $user): Collection
    {
        return $this->teams->shopsOf($user)->filter(fn (ShopMembership $shop) => $shop->keepsOwnerHere())->values();
    }

    /**
     * @throws ValidationException when the account can't be deleted yet
     */
    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            // A row of its own: the object in the session guard stays untouched.
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->isPlatformAdmin()) {
                throw ValidationException::withMessages(['account' => 'BandarOS staff accounts can\'t be deleted here. Have your admin access removed first.']);
            }

            // Wait for anyone joining or taking over one of these shops, then
            // look again: the page may have been open for a while.
            $this->teams->lockAll($user->teams()->pluck('teams.id')->all());
            $unsettled = $this->shopsToSettleFirst($user);

            if ($unsettled->isNotEmpty()) {
                throw ValidationException::withMessages(['account' => 'Hand over or delete '.$unsettled->map(fn (ShopMembership $shop) => $shop->team->name)->join(', ', ' and ').' first: other people work there.']);
            }

            foreach ($this->teams->shopsOf($user) as $shop) {
                $shop->goesWithOwner()
                    ? $this->teams->delete($shop->team, $user)
                    : $this->teams->recordAccountDeleted($shop->team, $user);
            }

            $this->forgetInAuditLog($user);
            $this->deleteRecordsOf($user);

            $email = $user->email;
            $user->delete();

            DB::afterCommit(fn () => Notification::route('mail', $email)->notify(new AccountDeletedNotification));
        });
    }

    /**
     * Audit entries written by others that name this person, in any shop
     * (including ones they left long ago).
     */
    private function forgetInAuditLog(User $user): void
    {
        Activity::withoutGlobalScope('team')
            ->where('properties->member_id', $user->id)
            ->lazyById()
            ->each(function (Activity $entry) {
                $this->deleteInvitationTo($entry->invitedEmail());
                $entry->forgetMember();
            });

        // Invited to this address, but never joined.
        $this->teams->invitedEntries($user->email)->each(fn (Activity $entry) => $entry->forgetMember());
    }

    /**
     * An invitation still waiting at an address this person used before,
     * unless someone else has that address now.
     */
    private function deleteInvitationTo(?string $email): void
    {
        if ($email !== null && ! User::where('email', $email)->exists()) {
            TeamInvitation::where('email', $email)->delete();
        }
    }

    /**
     * Rows that no foreign key removes along with the user. Memberships go by
     * themselves; stock history keeps its lines, with the person left empty.
     */
    private function deleteRecordsOf(User $user): void
    {
        foreach (['model_has_roles', 'model_has_permissions'] as $table) {
            DB::table($table)->where('model_type', $user->getMorphClass())->where('model_id', $user->id)->delete();
        }

        $user->tokens()->delete();
        $user->notifications()->delete();
        DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        TeamInvitation::where('email', mb_strtolower($user->email))->delete();
    }
}
