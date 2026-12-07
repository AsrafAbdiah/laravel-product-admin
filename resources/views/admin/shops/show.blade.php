@use('App\Support\LocalTime')

<x-admin-layout :title="$team->name">
    <x-ui.page-header :title="$team->name" :back="route('admin.shops.index')" backLabel="Shops"
                      :description="'Created '.LocalTime::of($team->created_at)->format('j M Y').' · '.$members->count().' '.\Illuminate\Support\Str::plural('member', $members->count())" />

    @if ($team->isSuspended())
        <div class="mb-6 flex gap-3 rounded-xl border border-danger/30 bg-danger-soft px-4 py-3 text-sm">
            <x-ui.icon name="alert" class="mt-0.5 h-4 w-4 shrink-0 text-danger" />
            <p>
                <span class="font-semibold text-danger">Suspended {{ $team->suspended_at->diffForHumans() }}.</span>
                Reason: {{ $team->suspended_reason }}
            </p>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Members --}}
            <x-ui.card title="Members" :padding="false">
                <ul class="divide-y divide-line">
                    @foreach ($members as $member)
                        <li class="flex flex-wrap items-center gap-3 px-5 py-3">
                            <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-surface-muted text-xs font-semibold text-ink-muted">
                                {{ mb_strtoupper(mb_substr($member->name, 0, 1)) }}
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm font-medium">{{ $member->name }}</span>
                                <span class="block truncate text-xs text-ink-subtle">{{ $member->email }}</span>
                            </span>
                            @if ($role = $roles[$member->id] ?? null)
                                <x-ui.badge :tone="$role === 'owner' ? 'brand' : 'neutral'">{{ ucfirst($role) }}</x-ui.badge>
                            @endif
                            @unless ($member->isPlatformAdmin() || $team->isSuspended())
                                <x-ui.button :href="route('admin.shops.impersonate', [$team, $member])" variant="secondary" size="sm" icon="eye">Log in as</x-ui.button>
                            @endunless
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            {{-- The shop's own audit log --}}
            <x-ui.card title="Recent activity" :padding="false">
                @if ($activities->isEmpty())
                    <x-ui.empty-state icon="history" title="Nothing logged yet." />
                @else
                    <ol class="divide-y divide-line">
                        @foreach ($activities as $activity)
                            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 py-3 text-sm">
                                <span>
                                    <span class="font-medium">{{ $activity->causer?->name ?? 'System' }}</span>
                                    {{ $activity->description }}
                                    @if ($activity->log_name === 'platform')
                                        <x-ui.badge tone="brand" class="ml-1">Admin</x-ui.badge>
                                    @endif
                                </span>
                                <time datetime="{{ $activity->created_at->toIso8601String() }}" class="text-xs text-ink-subtle">{{ $activity->created_at->diffForHumans() }}</time>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-ui.card>
        </div>

        <div class="space-y-6">
            {{-- Plan and usage --}}
            <x-ui.card title="Plan">
                <x-slot:actions>
                    <x-ui.badge :tone="$team->plan === 'pro' ? 'brand' : 'neutral'">{{ $plans[$team->plan]['name'] ?? $team->plan }}</x-ui.badge>
                </x-slot:actions>

                <dl class="space-y-3 text-sm">
                    @foreach (['products' => 'Products', 'members' => 'Members & invitations'] as $key => $label)
                        <div class="flex justify-between gap-3">
                            <dt class="text-ink-muted">{{ $label }}</dt>
                            <dd class="font-medium tabular-nums">{{ number_format($usage[$key]['used']) }} / {{ $usage[$key]['max'] === null ? 'Unlimited' : number_format($usage[$key]['max']) }}</dd>
                        </div>
                    @endforeach
                    <div class="flex justify-between gap-3">
                        <dt class="text-ink-muted">Pending invitations</dt>
                        <dd class="font-medium tabular-nums">{{ $team->invitations_count }}</dd>
                    </div>
                </dl>

                {{-- Change the plan (logged to the shop's audit log) --}}
                <form method="POST" action="{{ route('admin.shops.plan', $team) }}" class="mt-5 flex gap-2 border-t border-line pt-4">
                    @csrf
                    @method('PUT')
                    <label for="plan" class="sr-only">Plan</label>
                    <x-ui.select name="plan" id="plan" class="py-1.5">
                        @foreach ($plans as $key => $plan)
                            <option value="{{ $key }}" @selected($team->plan === $key)>{{ $plan['name'] }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.button type="submit" variant="secondary" size="sm">Change plan</x-ui.button>
                </form>
            </x-ui.card>

            {{-- Suspend or reinstate --}}
            <x-ui.card title="Access">
                @if ($team->isSuspended())
                    <p class="text-sm text-ink-muted">Members can't use this shop, on the web or through the API, until the suspension is lifted.</p>
                    <form method="POST" action="{{ route('admin.shops.unsuspend', $team) }}" class="mt-4">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit">Lift suspension</x-ui.button>
                    </form>
                @else
                    <p class="text-sm text-ink-muted">Suspending blocks every member from this shop, on the web and through the API. Nothing is deleted.</p>
                    <form method="POST" action="{{ route('admin.shops.suspend', $team) }}" class="mt-4 space-y-3"
                          data-confirm="Members of {{ $team->name }} won't be able to use it until you lift the suspension."
                          data-confirm-title="Suspend this shop?" data-confirm-label="Suspend">
                        @csrf
                        <x-ui.field label="Reason (shown to the shop's members)" for="reason" name="reason">
                            <x-ui.input name="reason" id="reason" required maxlength="255" placeholder="e.g. Unpaid invoice"
                                        :value="old('reason')" :invalid="$errors->has('reason')" />
                        </x-ui.field>
                        <x-ui.button type="submit" variant="danger">Suspend shop</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        </div>
    </div>
</x-admin-layout>
