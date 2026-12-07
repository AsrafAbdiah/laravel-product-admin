@props(['title' => null])

@php
    // label => [route, icon, is this the current section?]
    $navigation = [
        'Overview' => [route('admin.overview'), 'home', request()->routeIs('admin.overview')],
        'Shops' => [route('admin.shops.index'), 'store', request()->routeIs('admin.shops.*')],
        'Account security' => [route('admin.account'), 'shield', request()->routeIs('admin.account')],
    ];
@endphp

{{-- Layout for the platform admin area (/admin), for BandarOS staff. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head', ['title' => $title ? $title.' · Admin' : 'Admin', 'fonts' => ['plus-jakarta-sans', 'instrument-serif', 'jetbrains-mono']])
</head>
<body class="h-full bg-canvas font-sans text-ink antialiased" x-data="{ sidebarOpen: false }" @keydown.escape.window="sidebarOpen = false">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-3 focus:py-2">Skip to content</a>

    <div x-show="sidebarOpen" x-cloak x-transition.opacity class="fixed inset-0 z-30 bg-black/40 lg:hidden" @click="sidebarOpen = false"></div>

    <aside class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col border-r border-line bg-surface transition-transform lg:translate-x-0"
           :class="sidebarOpen && 'translate-x-0'" aria-label="Admin navigation">
        <div class="flex h-16 shrink-0 items-center justify-between px-5">
            <a href="{{ route('admin.overview') }}" class="flex items-center gap-2">
                <x-logo class="h-8" />
            </a>
            <button type="button" class="rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted lg:hidden" @click="sidebarOpen = false" aria-label="Close menu">
                <x-ui.icon name="x" />
            </button>
        </div>

        {{-- Makes it obvious this is the staff area, not a shop --}}
        <div class="mx-3 mb-3 flex items-center gap-2.5 rounded-lg border border-accent/30 bg-brand-soft px-3 py-2.5">
            <x-ui.icon name="shield" class="h-4 w-4 shrink-0 text-brand-ink" />
            <span class="min-w-0">
                <span class="block font-mono text-[11px] tracking-wide text-brand-ink uppercase">Platform admin</span>
                <span class="block truncate text-sm font-medium">All shops</span>
            </span>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3">
            @foreach ($navigation as $label => [$url, $icon, $active])
                <a href="{{ $url }}" @if ($active) aria-current="page" @endif
                   @class([
                       'group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition-colors',
                       'bg-brand-soft text-brand-ink' => $active,
                       'text-ink-muted hover:bg-surface-muted hover:text-ink' => ! $active,
                   ])>
                    <x-ui.icon :name="$icon" :class="'h-5 w-5 '.($active ? 'text-brand' : 'text-ink-subtle group-hover:text-ink-muted')" />
                    {{ $label }}
                </a>
            @endforeach

            <div class="my-3 border-t border-line"></div>

            <a href="{{ route('home') }}" class="group flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-ink-muted hover:bg-surface-muted hover:text-ink">
                <x-ui.icon name="arrow-right" class="h-5 w-5 rotate-180 text-ink-subtle group-hover:text-ink-muted" />
                Back to the website
            </a>
        </nav>

        <div class="space-y-1 border-t border-line p-3">
            <div x-data="themeToggle">
                <button type="button" @click="toggle()"
                        class="flex w-full items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium text-ink-muted hover:bg-surface-muted hover:text-ink">
                    <span x-show="!dark"><x-ui.icon name="moon" class="h-5 w-5" /></span>
                    <span x-show="dark" x-cloak><x-ui.icon name="sun" class="h-5 w-5" /></span>
                    <span x-text="dark ? 'Light mode' : 'Dark mode'">Dark mode</span>
                </button>
            </div>

            <div class="flex items-center gap-1">
                <div class="flex min-w-0 flex-1 items-center gap-3 px-3 py-2">
                    <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-soft text-sm font-semibold text-brand-ink">
                        {{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">{{ auth()->user()->name }}</span>
                        <span class="block truncate text-xs text-ink-subtle">{{ auth()->user()->email }}</span>
                    </span>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg p-1.5 text-ink-subtle hover:bg-surface-muted hover:text-danger" title="Log out" aria-label="Log out">
                        <x-ui.icon name="logout" />
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div class="flex min-h-full flex-col lg:pl-64">
        <header class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-line bg-surface/90 px-4 backdrop-blur lg:hidden">
            <button type="button" class="-ml-1 rounded-lg p-1.5 text-ink-muted hover:bg-surface-muted" @click="sidebarOpen = true" aria-label="Open menu">
                <x-ui.icon name="menu" />
            </button>
            <x-logo class="h-6" />
            <span class="ml-auto font-mono text-[11px] tracking-wide text-brand-ink uppercase">Admin</span>
        </header>

        <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            {{ $slot }}
        </main>
    </div>

    @include('partials.overlays')
</body>
</html>
