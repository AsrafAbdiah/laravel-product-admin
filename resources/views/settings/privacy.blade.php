{{-- Inside the app when there is a shop to show in the menu, otherwise on its own. --}}
<x-dynamic-component :component="$insideApp ? 'layout' : 'guest-layout'" title="Privacy & shops" :wide="$insideApp ? null : true">
    <div class="mx-auto max-w-3xl space-y-6">
        <div>
            <x-ui.page-header title="{{ $insideApp ? 'Account settings' : 'Your account' }}" description="Your shops and your personal data." />
            @if ($insideApp) @include('settings._tabs') @endif
        </div>

        {{-- Shops --}}
        @if ($shops->isEmpty())
            <x-ui.card title="You're not in a shop">
                @if ($user->hasVerifiedEmail())
                    <p class="text-sm text-ink-muted">Start a new one, or ask a shop's owner to invite {{ $user->email }}.</p>
                    <form method="POST" action="{{ route('shops.store') }}" class="mt-4 flex flex-wrap items-end gap-3">
                        @csrf
                        <x-ui.field label="Shop name" for="shop_name" name="shop_name" class="min-w-0 flex-1">
                            <x-ui.input name="shop_name" type="text" :value="old('shop_name')" required maxlength="100" />
                        </x-ui.field>
                        <x-ui.button type="submit">Create shop</x-ui.button>
                    </form>
                @else
                    <p class="text-sm text-ink-muted">Verify your email address first, then you can start a shop or join one.</p>
                @endif
            </x-ui.card>
        @else
            <x-ui.card title="Your shops" :padding="false">
                <ul class="divide-y divide-line">
                    @foreach ($shops as $shop)
                        <li id="shop-{{ $shop->team->id }}" class="scroll-mt-20 px-5 py-4">
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-surface-muted text-ink-muted">
                                    <x-ui.icon name="store" class="h-5 w-5" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium">{{ $shop->team->name }}</p>
                                    <p class="text-xs text-ink-muted">
                                        {{ $shop->members }} {{ Str::plural('member', $shop->members) }}
                                        @if ($shop->team->isSuspended()) · <span class="text-danger">Suspended</span> @endif
                                    </p>
                                </div>
                                <x-ui.badge :tone="$shop->isOwner() ? 'brand' : 'neutral'">{{ $shop->role ? ucfirst($shop->role) : 'No role' }}</x-ui.badge>
                                @if (! $shop->isOwner())
                                    <form method="POST" action="{{ route('shops.leave', $shop->team) }}"
                                          data-confirm="Leave {{ $shop->team->name }}? You lose access straight away. To come back, you need a new invitation."
                                          data-confirm-title="Leave shop" data-confirm-label="Leave">
                                        @csrf
                                        <x-ui.button type="submit" variant="secondary" size="sm" :aria-label="'Leave '.$shop->team->name">Leave</x-ui.button>
                                    </form>
                                @endif
                            </div>

                            @if ($shop->isOwner())
                                @include('settings._shop-owner-actions', ['team' => $shop->team, 'others' => $candidates[$shop->team->id] ?? collect()])
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif

        @unless ($insideApp)
            <form method="POST" action="{{ route('logout') }}" class="text-center">
                @csrf
                <x-ui.button type="submit" variant="ghost">Log out</x-ui.button>
            </form>
        @endunless
    </div>
</x-dynamic-component>
