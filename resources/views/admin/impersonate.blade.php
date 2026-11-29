<x-admin-layout :title="'Log in as '.$user->name">
    <x-ui.page-header :title="'Log in as '.$user->name" :back="route('admin.shops.show', $team)" :backLabel="$team->name" />

    <x-ui.card class="max-w-2xl">
        <p class="text-sm">
            You're about to use BandarOS as <span class="font-semibold">{{ $user->name }}</span> ({{ $user->email }})
            in <span class="font-semibold">{{ $team->name }}</span>, to see exactly what they see.
        </p>

        <ul class="mt-4 space-y-2 text-sm text-ink-muted">
            <li class="flex gap-2"><x-ui.icon name="history" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" /> Starting and stopping are recorded in the shop's activity log, which its owner can see.</li>
            <li class="flex gap-2"><x-ui.icon name="lock" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" /> Password, two-factor and API token changes are blocked while you're viewing.</li>
            <li class="flex gap-2"><x-ui.icon name="bell" class="mt-0.5 h-4 w-4 shrink-0 text-ink-subtle" /> The session ends by itself after {{ $minutes }} minutes. Anything else you change is saved as {{ $user->name }}.</li>
        </ul>

        <form method="POST" action="{{ route('admin.shops.impersonate.store', [$team, $user]) }}" class="mt-6 flex gap-3">
            @csrf
            <x-ui.button type="submit">Start viewing as {{ $user->name }}</x-ui.button>
            <x-ui.button :href="route('admin.shops.show', $team)" variant="secondary">Cancel</x-ui.button>
        </form>
    </x-ui.card>
</x-admin-layout>
