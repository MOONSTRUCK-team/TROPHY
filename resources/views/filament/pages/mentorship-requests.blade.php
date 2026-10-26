<x-filament-panels::page>
    <div class="mentor-admin-content">
        <section id="request-results" class="mentor-review-panel">
            <h2>Mentorship requests</h2>
            <p>Read-only oversight. Request decisions remain with participants.</p>
            <form wire:submit="applyFilters" class="mentor-workspace-filters account-form">
                <div><label for="request-search">Participant name</label><input id="request-search" wire:model="search" maxlength="200"></div>
                <x-dropdown id="request-status" label="Request status" wire-model="status" :selected="$status" :options="collect(['all', ...\App\Services\MentorshipRequests\AdminMentorshipRequestProjection::STATUSES])->map(fn ($value) => ['id' => $value, 'name' => ucfirst($value)])->all()" />
                <x-filament::button type="submit">Search</x-filament::button>
                <a href="{{ static::getUrl() }}#request-results">Clear filters</a>
            </form>
            <ul class="mentor-workspace-list">
                @foreach($requests as $request)
                    <li class="mentor-clickable-card" wire:key="request-{{ $request['id'] }}">
                        <a class="mentor-card-link mentor-workspace-card-link" aria-label="View request #{{ $request['id'] }}" href="{{ \App\Filament\Pages\MentorshipRequestDetail::getUrl(['request' => $request['id']] + $state) }}">
                            <div class="mentor-workspace-card-header"><div><h3>Request #{{ $request['id'] }}</h3><p>{{ $request['requester_name'] }} ({{ $request['requester_role'] }}) → {{ $request['mentor_name'] }} (mentor)</p></div></div>
                            <dl class="mentor-workspace-statuses">
                                <div><dt>Status</dt><dd><span class="mentor-status-badge">{{ ucfirst($request['status']) }}</span></dd></div>
                                <div><dt>Support</dt><dd>{{ $request['support_name'] }}</dd></div>
                                <div><dt>Created (UTC)</dt><dd>{{ $request['created_at'] }}</dd></div>
                                <div><dt>Deadline (UTC)</dt><dd>{{ $request['expires_at'] }}</dd></div>
                            </dl>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($requests->isEmpty())<p>No requests found. Change your filters.</p>@if($page > 1)<a href="{{ $requests->url(1) }}">Return to the first page</a>@endif @endif
            {{ $requests->onEachSide(1)->links('components.pagination', ['label' => 'Request pages']) }}
        </section>
    </div>
</x-filament-panels::page>
