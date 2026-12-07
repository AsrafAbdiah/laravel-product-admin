@props(['name', 'invalid' => null])
{{-- "for" and "hint" come from the surrounding ui/field, if there is one --}}
@aware(['for' => null, 'hint' => null])

@php
    $invalid ??= $errors->has($name);
    $id = $attributes->get('id', $name);

    // Have screen readers read out the field's hint and error with the control.
    $describedBy = $for === $id
        ? implode(' ', array_filter([$hint ? "{$id}-hint" : null, $errors->has($name) ? "{$id}-error" : null]))
        : '';
@endphp

<textarea name="{{ $name }}" id="{{ $id }}"
          @if ($invalid) aria-invalid="true" @endif
          @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
          {{ $attributes->except('id')->merge(['class' => 'block w-full rounded-lg border bg-surface px-3 py-2 text-sm text-ink placeholder:text-ink-subtle focus:outline-2 focus:outline-offset-0 focus:outline-brand '.($invalid ? 'border-danger' : 'border-line-strong')]) }}>{{ $slot }}</textarea>
