<?php

namespace App\Providers;

use App\Models\Product;
use App\Support\CurrentTeam;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One CurrentTeam per request (or queued job), shared by every class
        // that asks for it. "scoped" rather than "singleton" so it is reset
        // between requests on long-running servers like Octane.
        $this->app->scoped(CurrentTeam::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Pagination links in the BandarOS style (themed, dark-mode aware).
        Paginator::defaultView('pagination.default');

        // API rate limit per team, shared by all its members and tokens.
        // Requests without a team (shouldn't reach here) fall back to the IP.
        RateLimiter::for('api', function (Request $request) {
            $teamId = $request->user()?->current_team_id;

            return Limit::perMinute(config('bandaros.api_rate_limit'))
                ->by($teamId ? "team:{$teamId}" : 'ip:'.$request->ip());
        });

        // Invitation emails go out from our domain: cap them per shop, so
        // nobody can use BandarOS to send bulk mail.
        RateLimiter::for('invitations', function (Request $request) {
            $teamId = $request->user()?->current_team_id;

            return Limit::perHour(20)
                ->by($teamId ? "team:{$teamId}" : 'ip:'.$request->ip())
                ->response(fn () => back()->withInput()->with('error', 'Too many invitations sent in the last hour. Try again later.'));
        });

        // Closing a shop or account and downloading personal data ask for the
        // password. Limit the guesses someone at an unlocked computer gets.
        RateLimiter::for('privacy', fn (Request $request) => Limit::perMinute(6)
            ->by('user:'.$request->user()?->id)
            ->response(fn () => redirect()->route('settings.privacy')->with('error', 'Too many tries. Wait a minute, then try again.')));

        // The nav shows how many products are in the trash. A view composer
        // keeps that query out of the Blade template itself.
        View::composer('components.layout', function ($view) {
            $view->with('trashCount', auth()->user()?->can('viewTrash', Product::class) ? Product::onlyTrashed()->count() : 0);
            $view->with('unreadCount', auth()->check() ? auth()->user()->unreadNotifications()->count() : 0);
        });
    }
}
