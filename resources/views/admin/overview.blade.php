<x-admin-layout title="Overview">
    <x-ui.page-header title="Platform overview" description="Every shop on BandarOS, at a glance." />

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-ui.stat label="Shops" :value="number_format($totals['shops'])" :href="route('admin.shops.index')"
                   :hint="$totals['suspended'] ? number_format($totals['suspended']).' suspended' : 'None suspended'" />
        <x-ui.stat label="Active this week" :value="number_format($totals['active_shops'])"
                   hint="Shops with any change in the last 7 days" />
        <x-ui.stat label="Users" :value="number_format($totals['users'])" hint="Across all shops" />
        <x-ui.stat label="Products" :value="number_format($totals['products'])" hint="Across all shops" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        {{-- New shops per week, as simple bars scaled to the busiest week --}}
        <x-ui.card title="New shops per week" class="lg:col-span-2">
            <div class="flex h-44 items-end gap-2" role="img"
                 aria-label="New shops per week for the last {{ $weeks->count() }} weeks: {{ $weeks->pluck('count')->implode(', ') }}">
                @foreach ($weeks as $week)
                    <div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5">
                        <span class="font-mono text-xs text-ink-muted tabular-nums">{{ $week['count'] }}</span>
                        <div @class(['w-full rounded-t-md', 'bg-accent' => $loop->last, 'bg-sage' => ! $loop->last])
                             style="height: {{ max(2, round($week['count'] / $maxWeek * 100)) }}%"></div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-2 border-t border-line pt-2" aria-hidden="true">
                @foreach ($weeks as $week)
                    <span class="flex-1 text-center font-mono text-[10px] text-ink-subtle uppercase">{{ $week['week']->format('j M') }}</span>
                @endforeach
            </div>
        </x-ui.card>

        {{-- Plans --}}
        <x-ui.card title="Plans">
            @php $planTotal = max(1, array_sum($totals['plans'])); @endphp
            <ul class="space-y-4">
                @foreach (config('bandaros.plans') as $key => $plan)
                    <li>
                        <div class="mb-1.5 flex justify-between text-sm">
                            <span class="font-medium">{{ $plan['name'] }}</span>
                            <span class="tabular-nums">{{ $totals['plans'][$key] }}</span>
                        </div>
                        <div class="h-2 rounded-full bg-surface-muted" aria-hidden="true">
                            <div @class(['h-2 rounded-full', 'bg-accent' => $key === 'pro', 'bg-sage' => $key !== 'pro'])
                                 style="width: {{ round($totals['plans'][$key] / $planTotal * 100) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="mt-6 border-t border-line pt-4">
                <p class="font-mono text-[11px] tracking-wide text-ink-subtle uppercase">Monthly revenue if billing were live</p>
                <p class="font-display-tight mt-1 text-4xl">RM {{ number_format($totals['mrr']) }}</p>
                <p class="mt-1 text-xs text-ink-subtle">Payments aren't connected yet, so this is an estimate.</p>
            </div>
        </x-ui.card>
    </div>

    {{-- What platform admins did recently --}}
    <x-ui.card title="Recent admin actions" class="mt-6" :padding="false">
        @if ($actions->isEmpty())
            <x-ui.empty-state icon="shield" title="No admin actions yet." description="Plan changes, suspensions and 'log in as' sessions will appear here." />
        @else
            <ol class="divide-y divide-line">
                @foreach ($actions as $action)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm">
                        <span>
                            <span class="font-medium">{{ $action->causer?->name ?? 'System' }}</span>
                            {{ $action->description }}
                            @if ($action->subject)
                                · <a href="{{ route('admin.shops.show', $action->subject) }}" class="font-medium text-brand-ink hover:underline">{{ $action->subject->name }}</a>
                            @endif
                        </span>
                        <time datetime="{{ $action->created_at->toIso8601String() }}" class="text-xs text-ink-subtle">{{ $action->created_at->diffForHumans() }}</time>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-ui.card>
</x-admin-layout>
