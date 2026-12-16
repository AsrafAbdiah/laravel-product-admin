{{-- Tabs shared by the account settings pages. --}}
<nav class="mb-6 flex gap-1 overflow-x-auto border-b border-line" aria-label="Settings sections">
    @foreach (['settings.profile' => 'Profile & security', 'settings.sessions' => 'Sessions', 'settings.tokens' => 'API tokens', 'settings.privacy' => 'Privacy & shops'] as $routeName => $label)
        <a href="{{ route($routeName) }}" @if (request()->routeIs($routeName)) aria-current="page" @endif
           @class([
               'border-b-2 px-3 py-2 text-sm font-medium whitespace-nowrap',
               'border-brand text-brand' => request()->routeIs($routeName),
               'border-transparent text-ink-muted hover:text-ink' => ! request()->routeIs($routeName),
           ])>{{ $label }}</a>
    @endforeach
</nav>
