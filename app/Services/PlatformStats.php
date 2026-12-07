<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Product;
use App\Models\Team;
use App\Models\User;
use App\Support\Like;
use App\Support\LocalTime;
use App\Support\Roles;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers and lists for the platform admin area: across ALL shops.
 *
 * Admin routes don't set a current team, but every query here still drops
 * the "team" global scope explicitly, so the figures stay platform-wide even
 * if that ever changes.
 */
class PlatformStats
{
    /**
     * @return array{shops: int, suspended: int, users: int, products: int, active_shops: int, plans: array<string, int>, mrr: int}
     */
    public function totals(): array
    {
        $plans = Team::query()->selectRaw('plan, count(*) as total')->groupBy('plan')->pluck('total', 'plan')->map(fn ($n) => (int) $n);

        return [
            'shops' => Team::count(),
            'suspended' => Team::whereNotNull('suspended_at')->count(),
            'users' => User::where('is_platform_admin', false)->count(),
            'products' => Product::withoutGlobalScope('team')->count(),
            // Shops where something was logged (a product, stock, team change...) in the last 7 days.
            'active_shops' => Activity::withoutGlobalScope('team')
                ->where('created_at', '>=', now()->subDays(7))
                ->whereNotNull('team_id')
                ->distinct()
                ->count('team_id'),
            'plans' => collect(config('bandaros.plans'))->map(fn ($plan, $key) => $plans[$key] ?? 0)->all(),
            // What Pro would bring in per month if payments were connected.
            'mrr' => collect(config('bandaros.plans'))->sum(fn ($plan, $key) => ($plans[$key] ?? 0) * $plan['monthly_price']),
        ];
    }

    /**
     * New shops per week for the last $weeks weeks, oldest first. Grouped in
     * PHP so it works the same on MySQL and on SQLite (used by the tests).
     *
     * @return Collection<int, array{week: Carbon, count: int}>
     */
    public function newShopsPerWeek(int $weeks = 8): Collection
    {
        // Weeks start on Monday morning local time; the column is in UTC.
        $start = LocalTime::now()->startOfWeek()->subWeeks($weeks - 1);
        $counts = Team::where('created_at', '>=', $start->copy()->utc())
            ->pluck('created_at')
            ->countBy(fn (Carbon $date) => LocalTime::of($date)->startOfWeek()->toDateString());

        return collect(range(0, $weeks - 1))->map(function (int $i) use ($start, $counts) {
            $week = $start->copy()->addWeeks($i);

            return ['week' => $week, 'count' => $counts[$week->toDateString()] ?? 0];
        });
    }

    /**
     * The latest actions taken by platform admins, across all shops.
     *
     * @return EloquentCollection<int, Activity>
     */
    public function recentPlatformActions(int $limit = 8): EloquentCollection
    {
        return Activity::withoutGlobalScope('team')
            ->where('log_name', 'platform')
            ->with(['causer', 'subject'])
            ->latest()
            ->limit($limit)
            ->get();
    }

    /**
     * Shops for the admin list, with member and product counts.
     *
     * @param  array{search?: ?string, plan?: ?string, status?: ?string}  $filters
     * @return Builder<Team>
     */
    public function shops(array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return Team::query()
            ->withCount(['users', 'products' => fn (Builder $query) => $query->withoutGlobalScope('team')])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where(fn (Builder $query) => Like::contains($query, 'teams.name', $search))
                ->orWhereIn('id', Like::contains($this->ownerTeamIds(), 'users.email', $search))))
            ->when(in_array($filters['plan'] ?? null, array_keys(config('bandaros.plans')), true),
                fn (Builder $query) => $query->where('plan', $filters['plan']))
            ->when(($filters['status'] ?? null) === 'suspended', fn (Builder $query) => $query->whereNotNull('suspended_at'))
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $query) => $query->whereNull('suspended_at'))
            ->latest();
    }

    /**
     * The owner of each given shop, keyed by team id, in one query.
     *
     * @param  array<int, int>  $teamIds
     * @return Collection<int, User>
     */
    public function owners(array $teamIds): Collection
    {
        // select() replaces the team-id-only column list; pluck() would keep it.
        $ownerIds = $this->ownerTeamIds()
            ->whereIn('model_has_roles.team_id', $teamIds)
            ->select('users.id as user_id', 'model_has_roles.team_id')
            ->pluck('user_id', 'team_id');

        $users = User::whereIn('id', $ownerIds->values())->get()->keyBy('id');

        return $ownerIds->map(fn (int $userId) => $users[$userId])->filter();
    }

    /**
     * Team ids joined to their owners (role "owner" in that team).
     */
    private function ownerTeamIds(): \Illuminate\Database\Query\Builder
    {
        return DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->join('users', 'users.id', '=', 'model_has_roles.model_id')
            ->where('roles.name', Roles::OWNER)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->select('model_has_roles.team_id');
    }
}
