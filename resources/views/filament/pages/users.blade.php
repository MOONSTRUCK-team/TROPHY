<x-filament-panels::page>
    <div class="mentor-admin-content" x-data x-on:user-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())" aria-busy="false" wire:loading.attr="aria-busy">
        <p>Manage account access. Mentor review and invitations remain in <a href="{{ \App\Filament\Pages\MentorReviews::getUrl() }}">Mentors</a>.</p>
        @if($message)<p role="status">{{ $message }}</p>@endif
        @if($selectedId)
            <section class="review-confirmation" aria-labelledby="user-confirm-heading">
                <h2 id="user-confirm-heading" tabindex="-1">{{ $selectedStatus === 'inactive' ? 'Restore access for' : 'Deactivate' }} {{ $selectedName }}?</h2>
                <p>{{ $selectedStatus === 'inactive' ? 'Restore account access under existing rules. A fresh login is required. Mentor approval, consent, hiding and request states stay as they are.' : 'This ends active sessions immediately. Profiles and mentorship requests are retained.' }}</p>
                <form wire:submit="{{ $selectedStatus === 'inactive' ? 'restore' : 'deactivate' }}" class="account-form">
                    @if($selectedStatus !== 'inactive')
                    <label for="user-reason">Internal reason (required, administrators only)</label>
                    <textarea id="user-reason" wire:model="reason" maxlength="2000" required aria-describedby="user-reason-error" @if($errors->has('reason')) aria-invalid="true" @endif></textarea>
                    <p id="user-reason-error" class="field-error">{{ $errors->first('reason') }}</p>
                    @endif
                    @error('account')<p role="alert">{{ $message }}</p>@enderror
                    <x-filament::button type="submit" color="{{ $selectedStatus === 'inactive' ? 'primary' : 'danger' }}" wire:loading.attr="disabled">{{ $selectedStatus === 'inactive' ? 'Confirm restoration' : 'Confirm deactivation' }}</x-filament::button>
                    <x-filament::button color="gray" wire:click="cancel" wire:loading.attr="disabled">Cancel</x-filament::button>
                </form>
            </section>
        @endif
        <section id="user-results" aria-labelledby="user-results-heading">
            <h2 id="user-results-heading">Users</h2>
            <form wire:submit="applyFilters" class="mentor-workspace-filters">
                <div><label for="user-search">Search display name or login email</label><input id="user-search" wire:model="search" maxlength="200"></div>
                <x-dropdown id="user-role" label="Role" wire-model="role" :selected="$role" :options="[['id' => 'all', 'name' => 'All roles'], ['id' => 'student', 'name' => 'Student'], ['id' => 'startup', 'name' => 'Startup'], ['id' => 'mentor', 'name' => 'Mentor'], ['id' => 'administrator', 'name' => 'Administrator']]" />
                <x-dropdown id="user-status" label="Account status" wire-model="status" :selected="$status" :options="[['id' => 'all', 'name' => 'All statuses'], ['id' => 'active', 'name' => 'Active'], ['id' => 'inactive', 'name' => 'Inactive'], ['id' => 'invited', 'name' => 'Invited'], ['id' => 'suspended', 'name' => 'Suspended']]" />
                <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
                <a href="{{ static::getUrl() }}#user-results">Clear filters</a>
            </form>
            <ul class="mentor-workspace-list">
                @foreach($users as $user)
                    @php($actionable = ($user['status'] === 'active' && $user['id'] !== auth()->id()) || $user['status'] === 'inactive')
                    <li class="admin-collection-row" wire:key="user-{{ $user['id'] }}">
                        @if($actionable)<button type="button" class="admin-record-card" id="user-action-{{ $user['id'] }}" wire:click="selectUser({{ $user['id'] }})" aria-label="{{ $user['status'] === 'inactive' ? 'Restore access for' : 'Deactivate' }} {{ $user['name'] }}">@else<div class="admin-record-card admin-record-static">@endif
                            <span class="mentor-workspace-card-header"><span class="admin-record-title">{{ $user['name'] }}</span><span class="mentor-status-badge">{{ ucfirst($user['status']) }}</span></span>
                            <span class="admin-record-facts">{{ $user['email'] }}</span>
                            <span class="admin-record-facts">{{ ucfirst($user['role']) }} · Profile completeness: {{ $user['completeness'] }}</span>
                        @if($actionable)</button>@else</div>@endif
                    </li>
                @endforeach
            </ul>
            @if($users->isEmpty())<p>No users found. Change your filters.</p>@if($page > 1)<a href="{{ $users->url(1) }}">Return to the first page</a>@endif @endif
            {{ $users->onEachSide(1)->links('components.pagination', ['label' => 'User pages']) }}
        </section>
    </div>
</x-filament-panels::page>
