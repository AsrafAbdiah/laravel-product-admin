@props(['product', 'size' => 'h-10 w-10', 'full' => false])

{{--
    The product's photo: a small copy in lists, or the original with "full".
    Without a photo, a tile with the product's initials, tinted by category
    (.tile-0 to .tile-5 in resources/css/app.css).
--}}
@if ($product->image_url)
    <img src="{{ $full ? $product->image_url : $product->thumbnail_url }}" alt="{{ $product->name }}" loading="lazy"
         {{ $attributes->merge(['class' => "$size shrink-0 rounded-lg border border-line object-cover"]) }}>
@else
    {{-- Decorative: the product's name is always next to it. --}}
    <div aria-hidden="true"
         {{ $attributes->merge(['class' => "$size @container grid shrink-0 place-items-center rounded-lg font-semibold select-none tile-".($product->category_id % 6)]) }}>
        <span class="text-[36cqi] leading-none tracking-tight">{{ \App\Support\Initials::of($product->name) }}</span>
    </div>
@endif
