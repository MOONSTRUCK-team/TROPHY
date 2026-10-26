<x-filament-panels::page>
    <div class="mentor-admin-content" x-data x-on:activity-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())" aria-busy="false" wire:loading.attr="aria-busy">
        <p>Administrative activity is retained as a read-only record. Times use Europe/Belgrade with the exact UTC offset.</p>
        <section id="activity-results" aria-labelledby="activity-results-heading">
            <h2 id="activity-results-heading">Activity history</h2>
            <form wire:submit="applyFilters" class="mentor-workspace-filters">
                <div><label for="activity-search">Search actor, action or target</label><input id="activity-search" wire:model="search" maxlength="200"></div>
                <x-dropdown id="activity-action" label="Action" wire-model="action" :selected="$action" :options="$actionOptions" />
                <x-date-picker id="activity-from" label="From date" wire-model="from" :value="$from" />
                <x-date-picker id="activity-to" label="To date" wire-model="to" :value="$to" :error="$errors->first('to')" />
                <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
                <a href="{{ static::getUrl() }}#activity-results">Clear filters</a>
            </form>
            <ul class="mentor-workspace-list">
                @foreach($entries as $entry)
                    <li class="admin-collection-row" wire:key="activity-{{ $entry['id'] }}">
                        <button type="button" class="admin-record-card" id="activity-event-{{ $entry['id'] }}" wire:click="selectEvent({{ $entry['id'] }})" aria-label="View activity {{ $entry['action'] }} — {{ $entry['target'] }}">
                            <span class="mentor-workspace-card-header"><span class="admin-record-title">{{ $entry['action'] }}</span><time class="admin-record-meta" datetime="{{ $entry['datetime'] }}">{{ $entry['time'] }}</time></span>
                            <span class="admin-record-facts">Actor: {{ $entry['actor'] }} ({{ $entry['actor_email'] }})</span>
                            <span class="admin-record-facts">Target: {{ $entry['target'] }}</span>
                        </button>
                        @if($selected && $selected['id'] === $entry['id'])
                            <section class="review-confirmation" aria-labelledby="activity-detail-heading">
                                <h4 id="activity-detail-heading" tabindex="-1">Event details (administrators only)</h4>
                                @if($selected['performed_by'])<p>Performed by: {{ $selected['performed_by'] }}</p>@endif
                                @if($selected['reason'] !== null)<p><strong>Internal reason (administrators only)</strong></p><p class="review-text">{{ $selected['reason'] }}</p>@endif
                                @if($selected['note'] !== null)<p><strong>Optional internal note (administrators only)</strong></p><p class="review-text">{{ $selected['note'] }}</p>@endif
                                @if($selected['mentor_message'] !== null)<p><strong>Mentor-facing explanation</strong></p><p class="review-text">{{ $selected['mentor_message'] }}</p>@endif
                                @if($selected['snapshot'])
                                    <h5>Retained opportunity facts at this event</h5>
                                    <dl>
                                        @foreach($selected['snapshot'] as $field => $value)
                                            <dt>{{ ucfirst(str_replace('_', ' ', $field)) }}</dt><dd>{{ $value ?? 'Not recorded at this event' }}</dd>
                                        @endforeach
                                    </dl>
                                @endif
                                @if($selected['reason'] === null && $selected['note'] === null && $selected['mentor_message'] === null && !$selected['snapshot'])<p>No additional details recorded.</p>@endif
                                <x-filament::button color="gray" wire:click="closeEvent" wire:loading.attr="disabled">Close event details</x-filament::button>
                            </section>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($entries->isEmpty())<p role="status">No activity found. Change your filters.</p>@if($page > 1)<a href="{{ $entries->url(1) }}">Return to the first page</a>@endif @endif
            {{ $entries->onEachSide(1)->links('components.pagination', ['label' => 'Activity pages']) }}
        </section>
    </div>
</x-filament-panels::page>
