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
                    <li class="admin-collection-row" wire:key="request-{{ $request['id'] }}">
                        <a class="admin-record-card" aria-label="View request #{{ $request['id'] }}" href="{{ \App\Filament\Pages\MentorshipRequestDetail::getUrl(['request' => $request['id']] + $state) }}">
                            <span class="mentor-workspace-card-header"><span class="admin-record-title">Request #{{ $request['id'] }}</span><span class="mentor-status-badge">{{ ucfirst($request['status']) }}</span></span>
                            <span class="admin-record-facts">{{ $request['requester_name'] }} ({{ $request['requester_role'] }}) → {{ $request['mentor_name'] }} (mentor)</span>
                            <span class="admin-record-facts">{{ $request['support_name'] }} · Created {{ $request['created_at'] }} · Deadline {{ $request['expires_at'] }} (UTC)</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if($requests->isEmpty())<p>No requests found. Change your filters.</p>@if($page > 1)<a href="{{ $requests->url(1) }}">Return to the first page</a>@endif @endif
            {{ $requests->onEachSide(1)->links('components.pagination', ['label' => 'Request pages']) }}
        </section>
    </div>
</x-filament-panels::page>
