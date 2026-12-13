@props(['product'])

{{-- Stock as a number, highlighted when it is at or below the product's low-stock level, or zero. --}}
@php $stock = $product->stock; @endphp
@if ($stock === 0)
    <x-ui.badge tone="danger">Out of stock</x-ui.badge>
@elseif ($product->isLowStock())
    <x-ui.badge tone="warning">{{ $stock }} left</x-ui.badge>
@else
    <span class="tabular-nums">{{ $stock }}</span>
@endif
