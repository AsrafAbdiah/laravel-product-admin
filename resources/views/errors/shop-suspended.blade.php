<x-guest-layout title="Shop suspended">
    <x-ui.card>
        <div class="flex items-start gap-3">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-danger-soft text-danger">
                <x-ui.icon name="lock" class="h-5 w-5" />
            </span>
            <div>
                <h1 class="font-semibold">{{ $team->name }} is suspended</h1>
                <p class="mt-1 text-sm text-ink-muted">The BandarOS team has paused this shop, so it can't be used for now. Your data is safe.</p>
            </div>
        </div>

        @if ($team->suspended_reason)
            <p class="mt-4 rounded-lg bg-surface-muted px-3 py-2 text-sm"><span class="font-medium">Reason:</span> {{ $team->suspended_reason }}</p>
        @endif

        <p class="mt-4 text-sm text-ink-muted">If you think this is a mistake, contact BandarOS support.</p>

        <p class="mt-2 text-sm text-ink-muted">You can still <a href="{{ route('settings.privacy') }}" class="font-medium text-brand hover:underline">get your data or close your account</a>.</p>

        <form method="POST" action="{{ route('logout') }}" class="mt-5">
            @csrf
            <x-ui.button type="submit" variant="secondary" class="w-full">Log out</x-ui.button>
        </form>
    </x-ui.card>
</x-guest-layout>
