@props(['bag', 'name'])

{{-- A field's error from a named error bag, for pages with several forms. --}}
@if ($bag->has($name))
    <p class="mt-1.5 text-sm text-danger" role="alert">{{ $bag->first($name) }}</p>
@endif
