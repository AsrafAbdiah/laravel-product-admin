@use('App\Support\LocalTime')

<x-layout :title="$product->name">
    <div class="mx-auto max-w-4xl">
        <x-ui.page-header :title="$product->name" :description="$product->category?->name" :back="route('products.index')" back-label="Products">
            <x-slot:actions>
                @can('update', $product)
                    <x-ui.button variant="secondary" :href="route('products.edit', $product)" icon="edit">Edit</x-ui.button>
                @endcan
                @can('delete', $product)
                <form method="POST" action="{{ route('products.destroy', $product) }}"
                      data-confirm="Move &quot;{{ $product->name }}&quot; to the trash? You can restore it later."
                      data-confirm-title="Move to trash" data-confirm-label="Move to trash">
                    @csrf
                    @method('DELETE')
                    <x-ui.button type="submit" variant="secondary" icon="trash" class="hover:text-danger">Delete</x-ui.button>
                </form>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>

        <div class="grid gap-6 md:grid-cols-[16rem_1fr]">
            <x-product-image :product="$product" size="aspect-square w-full max-w-64" class="rounded-xl" full />

            <x-ui.card :padding="false">
                <dl class="divide-y divide-line text-sm">
                    @foreach ([
                        'Status' => null,
                        'SKU' => $product->sku ?: '—',
                        'Price' => 'RM '.number_format($product->price, 2),
                        'Stock' => null,
                        'Low stock at' => $product->low_stock_at,
                        'Category' => null,
                        'Description' => $product->description ?: '—',
                        'Created' => LocalTime::of($product->created_at)?->format('d M Y, H:i'),
                        'Last updated' => LocalTime::of($product->updated_at)?->format('d M Y, H:i'),
                    ] as $label => $value)
                        <div class="grid grid-cols-3 gap-4 px-5 py-3.5">
                            <dt class="font-medium text-ink-muted">{{ $label }}</dt>
                            <dd class="col-span-2 min-w-0">
                                @switch($label)
                                    @case('Status') <x-status-badge :enabled="$product->enabled" /> @break
                                    @case('Stock') <x-stock-level :product="$product" /> @break
                                    @case('Category') {{ $product->category?->name }} @break
                                    @case('SKU') <span class="font-mono">{{ $value }}</span> @break
                                    @case('Description') <span class="whitespace-pre-line">{{ $value }}</span> @break
                                    @default <span class="tabular-nums">{{ $value }}</span>
                                @endswitch
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>
        </div>

        @can('update', $product)
            @php $adjustments = \App\Models\StockMovement::ADJUSTMENTS; @endphp
            {{-- Stock changes with a reason. The preview ("40 → 64") is worked out in the browser; the server checks it again. --}}
            <x-ui.card title="Adjust stock" class="mt-6 scroll-mt-20" id="adjust-stock">
                <form method="POST" action="{{ route('products.adjust-stock', $product) }}" autocomplete="off"
                      x-data="{ reason: @js(old('reason', 'received')), quantity: @js((string) old('quantity', '')), stock: {{ $product->stock }}, does: @js(collect($adjustments)->map(fn ($a) => $a['does'])),
                               get after() { const q = parseInt(this.quantity, 10) || 0; return { add: this.stock + q, remove: this.stock - q, set: q }[this.does[this.reason]]; } }">
                    @csrf
                    <fieldset>
                        <legend class="mb-2 text-sm font-medium text-ink">Why did it change?</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($adjustments as $value => $adjustment)
                                <label class="cursor-pointer">
                                    <input type="radio" name="reason" value="{{ $value }}" x-model="reason" class="peer sr-only" @checked(old('reason', 'received') === $value)>
                                    <span class="inline-flex items-center gap-1.5 rounded-full border border-line-strong px-3 py-1.5 text-sm text-ink-muted transition-colors peer-checked:border-brand peer-checked:bg-brand-soft peer-checked:font-medium peer-checked:text-brand-ink peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand hover:bg-surface-muted">
                                        <span aria-hidden="true" class="font-mono text-xs">{{ ['add' => '+', 'remove' => '−', 'set' => '='][$adjustment['does']] }}</span>
                                        {{ $adjustment['label'] }}
                                    </span>
                                </label>
                            @endforeach
                        </div>
                        @error('reason') <p class="mt-1.5 text-sm text-danger">{{ $message }}</p> @enderror
                    </fieldset>

                    <div class="mt-4 grid items-start gap-4 sm:grid-cols-[11rem_1fr_auto]">
                        <x-ui.field label="Quantity" for="quantity" name="quantity" hint="For a stock count: the number on the shelf." required>
                            <x-ui.input name="quantity" type="number" step="1" min="0" x-model="quantity" required />
                        </x-ui.field>
                        <x-ui.field label="Note" for="note" name="note">
                            <x-ui.input name="note" type="text" :value="old('note')" maxlength="255" placeholder="Optional, e.g. Invoice 1043" />
                        </x-ui.field>
                        <x-ui.button type="submit" class="sm:mt-7">Save</x-ui.button>
                    </div>

                    <p class="mt-3 text-sm text-ink-muted" aria-live="polite" x-cloak x-show="quantity !== ''">
                        Stock goes from <span class="font-medium text-ink tabular-nums" x-text="stock"></span>
                        to <span class="font-medium tabular-nums" :class="after < 0 ? 'text-danger' : 'text-ink'" x-text="after"></span><span x-show="after < 0">, which is more than you have</span>.
                    </p>
                </form>
            </x-ui.card>
        @endcan

        <x-ui.card title="Stock history" :padding="false" class="mt-6">
            @if ($movements->isEmpty())
                <x-ui.empty-state icon="box" title="No stock changes recorded yet." />
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-line text-sm">
                        <thead class="bg-surface-muted text-left text-xs font-semibold tracking-wide text-ink-muted uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3">When</th>
                                <th scope="col" class="px-5 py-3">By</th>
                                <th scope="col" class="px-5 py-3">Reason</th>
                                <th scope="col" class="px-5 py-3 text-right">Stock</th>
                                <th scope="col" class="px-5 py-3 text-right">Change</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($movements as $movement)
                                <tr>
                                    <td class="px-5 py-3 whitespace-nowrap text-ink-muted" title="{{ LocalTime::of($movement->created_at)->format('d M Y, H:i') }}">
                                        {{ $movement->created_at->diffForHumans() }}
                                    </td>
                                    <td class="px-5 py-3">{{ $movement->user?->name ?? 'System or deleted user' }}</td>
                                    <td class="px-5 py-3 text-ink-muted">
                                        {{ $movement->reasonLabel() }}
                                        @if ($movement->note)
                                            <span class="block max-w-64 truncate text-xs text-ink-subtle" title="{{ $movement->note }}">{{ $movement->note }}</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap tabular-nums">{{ $movement->old_stock }} &rarr; {{ $movement->new_stock }}</td>
                                    <td class="px-5 py-3 text-right">
                                        <x-ui.badge :tone="$movement->change > 0 ? 'success' : ($movement->change < 0 ? 'danger' : 'neutral')">
                                            {{ $movement->change > 0 ? '+' : '' }}{{ $movement->change }}
                                        </x-ui.badge>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($movements->hasPages())
                    <div class="border-t border-line px-5 py-3">{{ $movements->links() }}</div>
                @endif
            @endif
        </x-ui.card>
    </div>
</x-layout>
