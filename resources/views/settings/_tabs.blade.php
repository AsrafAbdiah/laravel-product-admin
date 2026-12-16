{{-- Tabs shared by the account settings pages. Phones show the short label, so all four fit. --}}
<nav class="mb-6 flex sm:gap-1 overflow-x-auto overflow-y-hidden border-b border-line" aria-label="Settings sections">
    @foreach (['settings.profile' => ['Profile', '& security'], 'settings.sessions' => ['Sessions', ''], 'settings.tokens' => ['API tokens', ''], 'settings.privacy' => ['Privacy', '& shops']] as $routeName => [$label, $rest])
        <a href="{{ route($routeName) }}" @if (request()->routeIs($routeName)) aria-current="page" @endif
           @class([
               'border-b-2 px-2.5 py-2 text-sm font-medium whitespace-nowrap sm:px-3',
               'border-brand text-brand' => request()->routeIs($routeName),
               'border-transparent text-ink-muted hover:text-ink' => ! request()->routeIs($routeName),
           ])>{{ $label }}@if ($rest)<span class="max-sm:hidden"> {{ $rest }}</span>@endif</a>
    @endforeach
</nav>
