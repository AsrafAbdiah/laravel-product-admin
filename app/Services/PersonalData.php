<?php

namespace App\Services;

use App\Exports\PersonalData\PersonalDataExport;
use App\Exports\PersonalData\PersonalDataSheet;
use App\Models\Activity;
use App\Models\StockMovement;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\ShopMembership;
use DateTimeInterface;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Collects the personal data BandarOS holds about someone, for "Download my
 * data" (the PDPA's right of access).
 *
 * Three rules: no secrets (password and token hashes, two-factor secrets);
 * nobody else's details; and records of work done in a shop only for shops
 * they are still in, so a former member can't take its data with them.
 */
class PersonalData
{
    public function __construct(private TeamService $teams) {}

    public function export(User $user): PersonalDataExport
    {
        $shops = $this->teams->shopsOf($user);
        $names = $shops->mapWithKeys(fn (ShopMembership $shop) => [$shop->team->id => $shop->team->name]);

        return new PersonalDataExport([
            new PersonalDataSheet('Profile', ['Field', 'Value'], $this->profile($user)),
            new PersonalDataSheet('Shops', ['Shop', 'Your role'], $shops->map(fn (ShopMembership $shop) => [$shop->team->name, $shop->role])),
            new PersonalDataSheet('Sessions', ['Last active', 'IP address', 'Browser'], $this->sessions($user)),
            new PersonalDataSheet('API tokens', ['Name', 'Access', 'Created', 'Last used', 'Expires'], $this->tokens($user)),
            new PersonalDataSheet('Notifications', ['Date', 'Title', 'Message', 'Read'], $this->notifications($user)),
            new PersonalDataSheet('Invitations', ['Date', 'Shop', 'Role', 'Direction', 'Expires'], $this->invitations($user, $names)),
            new PersonalDataSheet('My stock changes', ['Date', 'Shop', 'Product', 'From', 'To', 'Reason', 'Note'], $this->stockChanges($user, $names)),
            new PersonalDataSheet('My activity', ['Date', 'Shop', 'What you did'], $this->activity($user, $names)),
        ]);
    }

    /**
     * @return iterable<int, array<int, mixed>>
     */
    private function profile(User $user): iterable
    {
        return [
            ['Name', $user->name],
            ['Email', $user->email],
            ['Email verified', $this->date($user->email_verified_at)],
            ['Two-factor login', $user->hasEnabledTwoFactorAuthentication() ? 'On' : 'Off'],
            ['Account created', $this->date($user->created_at)],
            ['Last changed', $this->date($user->updated_at)],
            ['This file was made', $this->date(now())],
            ['Time zone of the dates', (string) config('bandaros.timezone')],
        ];
    }

    /**
     * @return iterable<int, array<int, mixed>>
     */
    private function sessions(User $user): iterable
    {
        return DB::table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)->orderByDesc('last_activity')->get()
            ->map(fn (object $session) => [$this->date(Carbon::createFromTimestamp($session->last_activity)), $session->ip_address, $session->user_agent]);
    }

    /**
     * @return iterable<int, array<int, mixed>>
     */
    private function tokens(User $user): iterable
    {
        return $user->tokens()->latest()->get()->toBase()->map(fn (PersonalAccessToken $token) => [
            $token->name,
            $token->can('write') ? 'Read and write' : 'Read only',
            $this->date($token->created_at),
            $this->date($token->last_used_at),
            $this->date($token->expires_at),
        ]);
    }

    /**
     * @return iterable<int, array<int, mixed>>
     */
    private function notifications(User $user): iterable
    {
        return $user->notifications()->get()->toBase()->map(fn (DatabaseNotification $notification) => [
            $this->date($notification->created_at),
            $notification->data['title'] ?? null,
            $notification->data['body'] ?? null,
            $this->date($notification->read_at),
        ]);
    }

    /**
     * Waiting for this person, or sent by them. Who they invited is someone
     * else's email address, so that isn't included.
     *
     * @param  Collection<int, string>  $shops
     * @return iterable<int, array<int, mixed>>
     */
    private function invitations(User $user, Collection $shops): iterable
    {
        return TeamInvitation::query()->with('team:id,name')
            ->where('email', mb_strtolower($user->email))
            ->orWhere(fn ($query) => $query->where('invited_by', $user->id)->whereIn('team_id', $shops->keys()))
            ->latest()->get()->toBase()
            ->map(fn (TeamInvitation $invitation) => [
                $this->date($invitation->created_at),
                $invitation->team?->name,
                $invitation->role,
                $invitation->email === mb_strtolower($user->email) ? 'Sent to you' : 'Sent by you',
                $this->date($invitation->expires_at),
            ]);
    }

    /**
     * @param  Collection<int, string>  $shops
     * @return iterable<int, array<int, mixed>>
     */
    private function stockChanges(User $user, Collection $shops): iterable
    {
        // Across all of their shops, not just the current one.
        return StockMovement::withoutGlobalScope('team')
            ->whereIn('team_id', $shops->keys())
            ->where('user_id', $user->id)
            ->with(['product' => fn ($query) => $query->withoutGlobalScope('team')->withTrashed()->select('id', 'name')])
            ->lazyByIdDesc()
            ->map(fn (StockMovement $movement) => [
                $this->date($movement->created_at),
                $shops->get($movement->team_id),
                $movement->product?->name,
                $movement->old_stock,
                $movement->new_stock,
                $movement->reasonLabel(),
                $movement->note,
            ]);
    }

    /**
     * @param  Collection<int, string>  $shops
     * @return iterable<int, array<int, mixed>>
     */
    private function activity(User $user, Collection $shops): iterable
    {
        return Activity::withoutGlobalScope('team')
            ->whereIn('team_id', $shops->keys())
            ->where('causer_type', $user->getMorphClass())
            ->where('causer_id', $user->id)
            ->lazyByIdDesc()
            ->map(fn (Activity $activity) => [
                $this->date($activity->created_at),
                $shops->get((int) $activity->team_id),
                $activity->descriptionWithoutPeople(),
            ]);
    }

    private function date(?DateTimeInterface $date): ?string
    {
        return $date ? LocalTime::of($date)->format('Y-m-d H:i') : null;
    }
}
