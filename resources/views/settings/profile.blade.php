<x-layout title="Account settings">
    <div class="mx-auto max-w-3xl space-y-6">
        <div>
            <x-ui.page-header title="Account settings" description="Your profile, password and sign-in security." />
            @include('settings._tabs')
        </div>

        {{-- Profile --}}
        <x-ui.card title="Profile">
            <form method="POST" action="{{ route('user-profile-information.update') }}" class="space-y-5">
                @csrf
                @method('PUT')

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field label="Name" for="name">
                        <x-ui.input name="name" type="text" :value="old('name', $user->name)" required autocomplete="name"
                                    :invalid="$errors->updateProfileInformation->has('name')" />
                        @if ($errors->updateProfileInformation->has('name'))
                            <p class="mt-1.5 text-sm text-danger">{{ $errors->updateProfileInformation->first('name') }}</p>
                        @endif
                    </x-ui.field>

                    <x-ui.field label="Email" for="email" hint="Changing it means verifying the new address.">
                        <x-ui.input name="email" type="email" :value="old('email', $user->email)" required autocomplete="username"
                                    :invalid="$errors->updateProfileInformation->has('email')" />
                        @if ($errors->updateProfileInformation->has('email'))
                            <p class="mt-1.5 text-sm text-danger">{{ $errors->updateProfileInformation->first('email') }}</p>
                        @endif
                    </x-ui.field>
                </div>

                <div class="flex items-center justify-end gap-3">
                    @if (session('status') === 'profile-information-updated')
                        <span class="text-sm text-success" role="status">Saved.</span>
                    @endif
                    <x-ui.button type="submit">Save profile</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Password --}}
        <x-ui.card title="Password">
            <form method="POST" action="{{ route('user-password.update') }}" class="space-y-5">
                @csrf
                @method('PUT')

                <x-ui.field label="Current password" for="current_password">
                    <x-ui.input name="current_password" type="password" required autocomplete="current-password"
                                :invalid="$errors->updatePassword->has('current_password')" />
                    @if ($errors->updatePassword->has('current_password'))
                        <p class="mt-1.5 text-sm text-danger">{{ $errors->updatePassword->first('current_password') }}</p>
                    @endif
                </x-ui.field>

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-ui.field label="New password" for="new_password" hint="At least 8 characters.">
                        <x-ui.input name="password" id="new_password" type="password" required autocomplete="new-password"
                                    :invalid="$errors->updatePassword->has('password')" />
                        @if ($errors->updatePassword->has('password'))
                            <p class="mt-1.5 text-sm text-danger">{{ $errors->updatePassword->first('password') }}</p>
                        @endif
                    </x-ui.field>

                    <x-ui.field label="Confirm new password" for="password_confirmation">
                        <x-ui.input name="password_confirmation" type="password" required autocomplete="new-password" />
                    </x-ui.field>
                </div>

                <div class="flex items-center justify-end gap-3">
                    @if (session('status') === 'password-updated')
                        <span class="text-sm text-success" role="status">Password changed.</span>
                    @endif
                    <x-ui.button type="submit">Change password</x-ui.button>
                </div>
            </form>
        </x-ui.card>

        {{-- Two-factor authentication --}}
        @include('partials.two-factor-card', ['user' => $user])
    </div>
</x-layout>
