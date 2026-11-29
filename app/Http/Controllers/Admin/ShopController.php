<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Team;
use App\Services\PlatformStats;
use App\Services\TeamService;
use App\Support\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Every shop on the platform, for BandarOS staff.
 */
class ShopController extends Controller
{
    public function __construct(private PlatformStats $stats) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'plan' => ['nullable', 'string'],
            'status' => ['nullable', 'in:active,suspended'],
        ]);

        $shops = $this->stats->shops($filters)->paginate(20)->withQueryString();

        return view('admin.shops.index', [
            'shops' => $shops,
            'owners' => $this->stats->owners($shops->pluck('id')->all()),
            'filters' => $filters,
            'plans' => config('bandaros.plans'),
        ]);
    }

    public function show(Team $team, TeamService $teams, PlanLimits $limits): View
    {
        $team->loadCount('invitations');

        return view('admin.shops.show', [
            'team' => $team,
            'members' => $team->users()->orderBy('name')->get(),
            'roles' => $teams->memberRoles($team),
            'usage' => $limits->usage($team),
            'plans' => $limits->plans(),
            'activities' => Activity::withoutGlobalScope('team')
                ->where('team_id', $team->id)
                ->with('causer')
                ->latest()
                ->limit(20)
                ->get(),
        ]);
    }
}
