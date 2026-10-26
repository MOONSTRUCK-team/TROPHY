<x-filament-panels::page>
    <div class="mentor-admin-content" x-data x-on:user-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())" aria-busy="false" wire:loading.attr="aria-busy">
        <p>Manage account access. Mentor review and invitations remain in <a href="{{ \App\Filament\Pages\MentorReviews::getUrl() }}">Mentors</a>.</p>
        @if($message)<p role="status">{{ $message }}</p>@endif
        @if($selectedId)
            <section class="review-confirmation" aria-labelledby="user-confirm-heading">
                <h2 id="user-confirm-heading" tabindex="-1">Deactivate {{ $selectedName }}?</h2>
                <p>This ends active sessions immediately. Profiles and mentorship requests are retained.</p>
                <form wire:submit="deactivate" class="account-form">
                    <label for="user-reason">Internal reason (required, administrators only)</label>
                    <textarea id="user-reason" wire:model="reason" maxlength="2000" required aria-describedby="user-reason-error" @if($errors->has('reason')) aria-invalid="true" @endif></textarea>
                    <p id="user-reason-error" class="field-error">{{ $errors->first('reason') }}</p>
                    @error('account')<p role="alert">{{ $message }}</p>@enderror
                    <x-filament::button type="submit" color="danger" wire:loading.attr="disabled">Confirm deactivation</x-filament::button>
                    <x-filament::button color="gray" wire:click="cancel" wire:loading.attr="disabled">Cancel</x-filament::button>
                </form>
            </section>
        @endif
        <section id="user-results" aria-labelledby="user-results-heading">
            <h2 id="user-results-heading">Users</h2>
            <ul class="mentor-workspace-list">
                @foreach($users as $user)
                    <li wire:key="user-{{ $user->id }}">
                        <h3>{{ $user->name }}</h3><p>{{ $user->email }}</p>
                        <p>{{ ucfirst($user->role->value) }} · {{ ucfirst($user->status->value) }}</p>
                        @if($user->status->value === 'active' && $user->id !== auth()->id())
                            <x-filament::button id="user-action-{{ $user->id }}" color="gray" wire:click="selectUser({{ $user->id }})" wire:loading.attr="disabled">Deactivate {{ $user->name }}</x-filament::button>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($users->isEmpty())<p>No users found. Change your filters.</p>@endif
            {{ $users->onEachSide(1)->links('components.pagination', ['label' => 'User pages']) }}
        </section>
    </div>
</x-filament-panels::page>
