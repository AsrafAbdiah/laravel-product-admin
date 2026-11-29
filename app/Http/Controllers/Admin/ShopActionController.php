<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Services\PlatformAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What platform admins can change about a shop. Every change is written to
 * the shop's audit log (PlatformAudit), so its owner can see it too.
 */
class ShopActionController extends Controller
{
    public function __construct(private PlatformAudit $audit) {}

    public function updatePlan(Request $request, Team $team): RedirectResponse
    {
        $plans = config('bandaros.plans');
        $plan = $request->validate(['plan' => ['required', Rule::in(array_keys($plans))]])['plan'];

        if ($plan === $team->plan) {
            return back()->with('success', "{$team->name} is already on {$plans[$plan]['name']}.");
        }

        $from = $plans[$team->plan]['name'] ?? $team->plan;

        // saveQuietly: skip the shop's own "updated the shop settings" entry;
        // the platform entry below says who did it and why it changed.
        $team->forceFill(['plan' => $plan])->saveQuietly();
        $this->audit->log($team, 'plan_changed', "changed the plan from {$from} to {$plans[$plan]['name']}");

        return back()->with('success', "{$team->name} is now on {$plans[$plan]['name']}.");
    }

    public function suspend(Request $request, Team $team): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        $team->forceFill(['suspended_at' => now(), 'suspended_reason' => $reason])->saveQuietly();
        $this->audit->log($team, 'suspended', "suspended the shop: {$reason}");

        return back()->with('success', "{$team->name} is suspended. Its members can't use it until you lift it.");
    }

    public function unsuspend(Team $team): RedirectResponse
    {
        $team->forceFill(['suspended_at' => null, 'suspended_reason' => null])->saveQuietly();
        $this->audit->log($team, 'unsuspended', 'lifted the suspension');

        return back()->with('success', "{$team->name} is active again.");
    }
}
