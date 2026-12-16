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

        {{-- Personal data --}}
        <x-ui.card title="Download my data" id="download" class="scroll-mt-20">
            <p class="text-sm text-ink-muted">
                An Excel file with what BandarOS holds about you: your profile, shops, sessions, API tokens, notifications,
                and the changes you made in the shops you belong to.
                @if ($shops->isNotEmpty()) It doesn't include a shop's products; export those from the Products page. @endif
            </p>
            <form method="POST" action="{{ route('privacy.download') }}" class="mt-4 flex flex-wrap items-start gap-3">
                @csrf
                <x-ui.field label="Your password" for="download-password" class="w-full sm:w-auto sm:flex-1">
                    <x-ui.input name="password" id="download-password" type="password" required autocomplete="current-password" :invalid="$errors->downloadData->has('password')" />
                    <x-ui.bag-error :bag="$errors->downloadData" name="password" />
                </x-ui.field>
                <x-ui.button type="submit" variant="secondary" icon="download" class="sm:mt-[26px]">Download</x-ui.button>
            </form>
        </x-ui.card>

        {{-- Delete account --}}
        @php
            $unsettled = $shops->filter(fn ($shop) => $shop->keepsOwnerHere());
            $goingToo = $shops->filter(fn ($shop) => $shop->goesWithOwner());
        @endphp
        <x-ui.card title="Delete my account" id="delete-account" class="scroll-mt-20">
            @if ($user->isPlatformAdmin())
                <p class="text-sm text-ink-muted">BandarOS staff accounts can't be deleted here. Have your admin access removed first.</p>
            @elseif ($unsettled->isNotEmpty())
                <p class="text-sm text-ink-muted">
                    Other people work in <strong class="text-ink">{{ $unsettled->map(fn ($shop) => $shop->team->name)->join(', ', ' and ') }}</strong>,
                    which you own. Hand over or delete {{ $unsettled->count() === 1 ? 'that shop' : 'those shops' }} above first, then you can delete your account.
                </p>
            @else
                <p class="text-sm text-ink-muted">
                    This deletes your profile, sessions, API tokens and notifications straight away, and can't be undone.
                    Download your data first if you want a copy.
                </p>
                <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-ink-muted">
                    @if ($goingToo->isNotEmpty())
                        <li><strong class="text-danger">{{ $goingToo->map(fn ($shop) => $shop->team->name)->join(', ', ' and ') }}</strong> will be deleted too, with all products and records, because you are the only member.</li>
                    @endif
                    @if ($shops->count() > $goingToo->count())
                        <li>Shops you share keep their stock history and activity log, without your name.</li>
                    @endif
                </ul>
                <form method="POST" action="{{ route('privacy.account.destroy') }}" class="mt-4 flex flex-wrap items-start gap-3"
                      data-confirm="Delete your account for good?{{ $goingToo->isNotEmpty() ? ' This also deletes '.$goingToo->map(fn ($shop) => $shop->team->name)->join(', ', ' and ').'.' : '' }}"
                      data-confirm-title="Delete account" data-confirm-label="Delete for good">
                    @csrf
                    @method('DELETE')
                    <x-ui.field label="Your password" for="delete-account-password" class="w-full sm:w-auto sm:flex-1">
                        <x-ui.input name="password" id="delete-account-password" type="password" required autocomplete="current-password" :invalid="$errors->deleteAccount->has('password')" />
                        <x-ui.bag-error :bag="$errors->deleteAccount" name="password" />
                    </x-ui.field>
                    <x-ui.button type="submit" variant="danger" class="sm:mt-[26px]">Delete my account</x-ui.button>
                </form>
            @endif
            <x-ui.bag-error :bag="$errors->deleteAccount" name="account" />
        </x-ui.card>

        @unless ($insideApp)
            <form method="POST" action="{{ route('logout') }}" class="text-center">
                @csrf
                <x-ui.button type="submit" variant="ghost">Log out</x-ui.button>
            </form>
        @endunless
    </div>
</x-dynamic-component>
