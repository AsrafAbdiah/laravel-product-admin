<x-error-page code="410" title="This link has expired">
    {{ $exception->getMessage() ?: 'What it pointed to is no longer available.' }}
</x-error-page>
