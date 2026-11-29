<x-admin-layout title="Account security">
    <x-ui.page-header title="Account security" description="Your BandarOS staff account." />

    @if (config('bandaros.admin_requires_2fa') && ! $user->hasEnabledTwoFactorAuthentication())
        <div class="mb-6 flex gap-3 rounded-xl border border-warning/30 bg-warning-soft px-4 py-3 text-sm">
            <x-ui.icon name="lock" class="mt-0.5 h-4 w-4 shrink-0 text-warning" />
            <p>Admin accounts can see every shop, so two-factor login is required. Turn it on below to open the admin area.</p>
        </div>
    @endif

    <div class="max-w-3xl">
        @include('partials.two-factor-card', ['user' => $user])
    </div>
</x-admin-layout>
