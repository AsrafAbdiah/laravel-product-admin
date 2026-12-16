{{-- What only the owner of $team can do. $others: members who could take over. --}}
@php
    $transferErrors = $errors->getBag("transferShop{$team->id}");
    $deleteErrors = $errors->getBag("deleteShop{$team->id}");
@endphp

<details class="mt-3 sm:ml-12" @if ($transferErrors->any() || $deleteErrors->any()) open @endif>
    <summary class="cursor-pointer text-sm font-medium text-brand hover:underline">Hand over or delete this shop</summary>

    <div class="mt-4 space-y-6">
        <div>
            <h3 class="text-sm font-semibold">Hand over</h3>
            @if ($others->isEmpty())
                <p class="mt-1 text-sm text-ink-muted">Nobody else here can take over yet. Invite them from the Team page first; they also need a verified email address.</p>
            @else
                <p class="mt-1 text-sm text-ink-muted">The new owner gets full control straight away, and you become an admin.</p>
                <form method="POST" action="{{ route('shops.transfer', $team) }}" class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-start"
                      data-confirm="Hand {{ $team->name }} over? Only the new owner can give it back."
                      data-confirm-title="Hand over shop" data-confirm-label="Hand over">
                    @csrf
                    <x-ui.field label="New owner" :for="'new-owner-'.$team->id">
                        <x-ui.select name="new_owner" :id="'new-owner-'.$team->id" required>
                            <option value="">Choose a member</option>
                            @foreach ($others as $member)
                                <option value="{{ $member->id }}" @selected($transferErrors->any() && (int) old('new_owner') === $member->id)>{{ $member->name }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.bag-error :bag="$transferErrors" name="new_owner" />
                    </x-ui.field>
                    <x-ui.field label="Your password" :for="'transfer-password-'.$team->id">
                        <x-ui.input name="password" :id="'transfer-password-'.$team->id" type="password" required autocomplete="current-password" :invalid="$transferErrors->has('password')" />
                        <x-ui.bag-error :bag="$transferErrors" name="password" />
                    </x-ui.field>
                    <x-ui.button type="submit" variant="secondary" class="sm:mt-[26px]">Hand over</x-ui.button>
                </form>
            @endif
        </div>

        <div>
            <h3 class="text-sm font-semibold text-danger">Delete shop</h3>
            <p class="mt-1 text-sm text-ink-muted">
                Deletes every product, photo, category, stock record and activity entry, and removes all members.
                This can't be undone, so export your products first if you need them.
            </p>
            <form method="POST" action="{{ route('shops.destroy', $team) }}" class="mt-3 grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-start" autocomplete="off">
                @csrf
                @method('DELETE')
                <x-ui.field :label="'Type “'.$team->name.'”'" :for="'confirm-name-'.$team->id">
                    <x-ui.input name="confirm_name" :id="'confirm-name-'.$team->id" type="text" required autocomplete="off" :invalid="$deleteErrors->has('confirm_name')" />
                    <x-ui.bag-error :bag="$deleteErrors" name="confirm_name" />
                </x-ui.field>
                <x-ui.field label="Your password" :for="'delete-password-'.$team->id">
                    <x-ui.input name="password" :id="'delete-password-'.$team->id" type="password" required autocomplete="current-password" :invalid="$deleteErrors->has('password')" />
                    <x-ui.bag-error :bag="$deleteErrors" name="password" />
                </x-ui.field>
                <x-ui.button type="submit" variant="danger" class="sm:mt-[26px]">Delete shop</x-ui.button>
            </form>
        </div>
    </div>
</details>
