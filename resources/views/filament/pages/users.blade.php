<x-filament-panels::page>
    <div class="mentor-admin-content" x-data x-on:user-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())" aria-busy="false" wire:loading.attr="aria-busy">
        <p>Manage account access. Mentor review and invitations remain in <a href="{{ \App\Filament\Pages\MentorReviews::getUrl() }}">Mentors</a>.</p>
        @if($message)<p role="status">{{ $message }}</p>@endif
        <details>
            <summary>Create administrator</summary>
            <p>Administrators can manage users and review mentors and opportunities across all institutions.</p>
            <form wire:submit="createAdministrator" class="account-form"><p class="required-note">* Required field</p>
                @foreach(['name' => ['Name', 'text'], 'email' => ['Login email', 'email'], 'institution' => ['Institution (optional)', 'text'], 'password' => ['Password (at least 12 characters)', 'password'], 'password_confirmation' => ['Confirm password', 'password']] as $field => [$label, $type])
                    <label for="administrator-{{ $field }}">{{ $label }} @if($field !== 'institution')<x-required-mark />@endif</label>
                    <input id="administrator-{{ $field }}" type="{{ $type }}" wire:model="administrator.{{ $field }}" @if($field !== 'institution') required @endif @if($type !== 'password') maxlength="255" @else autocomplete="new-password" minlength="12" @endif aria-describedby="administrator-{{ $field }}-error" @if($errors->has('administrator.'.$field)) aria-invalid="true" @endif>
                    <p id="administrator-{{ $field }}-error" class="field-error">{{ $errors->first('administrator.'.$field) }}</p>
                @endforeach
                <x-filament::button type="submit" wire:loading.attr="disabled">Create administrator</x-filament::button>
            </form>
        </details>
        @if($selectedId)
            <section class="review-confirmation" aria-labelledby="user-confirm-heading">
                <h2 id="user-confirm-heading" tabindex="-1">{{ $selectedStatus === 'inactive' ? 'Restore access for' : 'Deactivate' }} {{ $selectedName }}?</h2>
                <p>{{ $selectedStatus === 'inactive' ? 'Restore account access under existing rules. A fresh login is required. Mentor approval, consent, hiding and request states stay as they are.' : 'This ends active sessions immediately. Profiles and mentorship requests are retained.' }}</p>
                <form wire:submit="{{ $selectedStatus === 'inactive' ? 'restore' : 'deactivate' }}" class="account-form"><p class="required-note">* Required field</p>
                    @if($selectedStatus !== 'inactive')
                    <label for="user-reason">Internal reason (required, administrators only) <x-required-mark /></label>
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
                    <li class="{{ $actionable ? 'mentor-clickable-card' : 'mentor-static-card' }}" wire:key="user-{{ $user['id'] }}">
                        @if($actionable)<button type="button" class="mentor-card-link mentor-workspace-card-link" id="user-action-{{ $user['id'] }}" wire:click="selectUser({{ $user['id'] }})" aria-label="{{ $user['status'] === 'inactive' ? 'Restore access for' : 'Deactivate' }} {{ $user['name'] }}">@else<div class="mentor-card-link mentor-workspace-card-link">@endif
                            <div class="mentor-workspace-card-header"><div><h3>{{ $user['name'] }}</h3><p>{{ $user['email'] }}</p></div></div>
                            <dl class="mentor-workspace-statuses">
                                @if($user['institution'])<div><dt>Institution</dt><dd>{{ $user['institution'] }}</dd></div>@endif
                                <div><dt>Role</dt><dd>{{ ucfirst($user['role']) }}</dd></div>
                                <div><dt>Account status</dt><dd><span class="mentor-status-badge">{{ ucfirst($user['status']) }}</span></dd></div>
                                <div><dt>Profile completeness</dt><dd>{{ $user['completeness'] }}</dd></div>
                            </dl>
                        @if($actionable)</button>@else</div>@endif
                    </li>
                @endforeach
            </ul>
            @if($users->isEmpty())<p>No users found. Change your filters.</p>@if($page > 1)<a href="{{ $users->url(1) }}">Return to the first page</a>@endif @endif
            {{ $users->onEachSide(1)->links('components.pagination', ['label' => 'User pages']) }}
        </section>
    </div>
</x-filament-panels::page>
