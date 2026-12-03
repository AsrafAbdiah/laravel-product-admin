<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The in-app notifications (low stock alerts, finished exports and imports).
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->paginate(20);

        // Members of several shops see which shop each notification is about.
        $teamIds = $notifications->getCollection()->pluck('data.team_id')->filter()->unique()->all();

        return view('notifications.index', [
            'notifications' => $notifications,
            'teamNames' => $request->user()->teams()->count() > 1
                ? Team::whereIn('id', $teamIds)->pluck('name', 'id')
                : collect(),
        ]);
    }

    /**
     * Open a notification: mark it read, switch to the shop it's about, then
     * go to what it's about. Without the switch, a low-stock alert from
     * another shop would open as "not found" in the current one.
     */
    public function show(Request $request, string $id): RedirectResponse
    {
        // Only the user's own notifications can be opened.
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        if ($teamId = $notification->data['team_id'] ?? null) {
            $team = $request->user()->teams()->whereKey($teamId)->first();

            if (! $team) {
                return redirect()->route('notifications.index')->with('error', 'You\'re no longer a member of that shop.');
            }

            if ($team->isSuspended()) {
                return redirect()->route('notifications.index')->with('error', "{$team->name} is suspended.");
            }

            if ($request->user()->current_team_id !== $team->id) {
                $request->user()->switchTeam($team);
            }
        }

        $url = $notification->data['url'] ?? null;

        return $this->isPathOnThisSite($url)
            ? redirect($url)
            : redirect()->route('notifications.index');
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications->markAsRead();

        return back()->with('success', 'All notifications marked as read.');
    }

    /**
     * Stored URLs are paths on this site; never redirect anywhere else.
     * Browsers treat "//evil.test" and "/\evil.test" as other sites, so a
     * leading slash alone isn't enough.
     */
    private function isPathOnThisSite(mixed $url): bool
    {
        if (! is_string($url) || ! str_starts_with($url, '/') || str_starts_with($url, '//') || str_contains($url, '\\')) {
            return false;
        }

        $parts = parse_url($url);

        return $parts !== false && ! isset($parts['scheme']) && ! isset($parts['host']);
    }
}
