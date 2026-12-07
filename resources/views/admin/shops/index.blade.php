@use('App\Support\LocalTime')

<x-admin-layout title="Shops">
    <x-ui.page-header title="Shops" :description="number_format($shops->total()).' '.\Illuminate\Support\Str::plural('shop', $shops->total()).' found'" />

    <form method="GET" action="{{ route('admin.shops.index') }}" class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-line bg-surface p-4">
        <div class="min-w-56 flex-1">
            <label for="search" class="sr-only">Search shops</label>
            <x-ui.input name="search" id="search" :value="$filters['search'] ?? ''" placeholder="Shop name or owner email…" />
        </div>
        <div>
            <label for="plan" class="sr-only">Plan</label>
            <x-ui.select name="plan" id="plan">
                <option value="">All plans</option>
                @foreach ($plans as $key => $plan)
                    <option value="{{ $key }}" @selected(($filters['plan'] ?? '') === $key)>{{ $plan['name'] }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <div>
            <label for="status" class="sr-only">Status</label>
            <x-ui.select name="status" id="status">
                <option value="">Any status</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="suspended" @selected(($filters['status'] ?? '') === 'suspended')>Suspended</option>
            </x-ui.select>
        </div>
        <x-ui.button type="submit" variant="secondary">Filter</x-ui.button>
        @if (array_filter($filters))
            <a href="{{ route('admin.shops.index') }}" class="py-2 text-sm text-ink-muted hover:text-ink">Reset</a>
        @endif
    </form>

    <x-ui.card :padding="false">
        @if ($shops->isEmpty())
            <x-ui.empty-state icon="store" title="No shops match." description="Try another search or filter." />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b border-line bg-surface-muted text-left font-mono text-[11px] tracking-wide text-ink-subtle uppercase">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-medium">Shop</th>
                            <th scope="col" class="px-5 py-3 font-medium">Owner</th>
                            <th scope="col" class="px-5 py-3 font-medium">Plan</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Members</th>
                            <th scope="col" class="px-5 py-3 text-right font-medium">Products</th>
                            <th scope="col" class="px-5 py-3 font-medium">Created</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($shops as $shop)
                            @php $owner = $owners[$shop->id] ?? null; @endphp
                            <tr class="hover:bg-surface-muted/60">
                                <td class="px-5 py-3">
                                    <a href="{{ route('admin.shops.show', $shop) }}" class="font-medium hover:text-brand-ink hover:underline">{{ $shop->name }}</a>
                                    @if ($shop->isSuspended())
                                        <x-ui.badge tone="danger" class="ml-2">Suspended</x-ui.badge>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-ink-muted">
                                    @if ($owner)
                                        <span class="block text-ink">{{ $owner->name }}</span>
                                        <span class="block text-xs">{{ $owner->email }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <x-ui.badge :tone="$shop->plan === 'pro' ? 'brand' : 'neutral'">{{ $plans[$shop->plan]['name'] ?? $shop->plan }}</x-ui.badge>
                                </td>
                                <td class="px-5 py-3 text-right tabular-nums">{{ $shop->users_count }}</td>
                                <td class="px-5 py-3 text-right tabular-nums">{{ number_format($shop->products_count) }}</td>
                                <td class="px-5 py-3 whitespace-nowrap text-ink-muted">{{ LocalTime::of($shop->created_at)->format('j M Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>

    <div class="mt-4">{{ $shops->links() }}</div>
</x-admin-layout>
