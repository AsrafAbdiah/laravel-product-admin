{{-- Our own messages explain why (a plan limit, a wrong invitation...); Laravel's default one doesn't. --}}
@php $reason = $exception->getMessage(); @endphp
<x-error-page code="403" title="You can't do that here">
    {{ $reason !== '' && $reason !== 'This action is unauthorized.' ? $reason : 'Your role in this shop doesn\'t allow it. Ask the shop\'s owner or an admin if you need access.' }}
</x-error-page>
