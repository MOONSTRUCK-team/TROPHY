<x-filament-panels::page>
    <div class="mentor-admin-content activity-workspace" x-data x-on:activity-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus({ preventScroll: true }))" aria-busy="false" wire:loading.attr="aria-busy" wire:target="applyFilters">
        <p>Administrative activity is retained as a read-only record. Times use Europe/Belgrade with the exact UTC offset.</p>
        <section id="activity-results" aria-labelledby="activity-results-heading">
            <h2 id="activity-results-heading">Activity history</h2>
            <form wire:submit="applyFilters" class="mentor-workspace-filters" aria-busy="false" wire:loading.attr="aria-busy" wire:target="applyFilters">
                <div><label for="activity-search">Search actor, action or target</label><input id="activity-search" wire:model="search" maxlength="200"></div>
                <x-dropdown id="activity-action" label="Action" wire-model="action" :selected="$action" :options="$actionOptions" />
                <x-date-picker id="activity-from" label="From date" wire-model="from" :value="$from" />
                <x-date-picker id="activity-to" label="To date" wire-model="to" :value="$to" :error="$errors->first('to')" />
                <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="applyFilters">Search</x-filament::button>
                <a href="{{ static::getUrl() }}#activity-results">Clear filters</a>
            </form>
            @island(name: 'activity-cards', always: true, with: $this->activityCards())
            <ul class="mentor-workspace-list activity-cards">
                @foreach($entries as $entry)
                    <li class="mentor-clickable-card" wire:key="activity-{{ $entry['id'] }}">
                        <button type="button" class="mentor-card-link mentor-workspace-card-link" id="activity-event-{{ $entry['id'] }}" wire:click="selectEvent({{ $entry['id'] }})" aria-label="Activity {{ $entry['action'] }} — {{ $entry['target'] }}" aria-expanded="{{ $selectedId === $entry['id'] ? 'true' : 'false' }}" aria-controls="activity-detail-{{ $entry['id'] }}">
                            <div class="mentor-workspace-card-header"><div><h3>{{ $entry['action'] }}</h3><p>{{ $entry['target'] }}</p></div></div>
                            <dl class="mentor-workspace-statuses">
                                <div><dt>Actor</dt><dd>{{ $entry['actor'] }} ({{ $entry['actor_email'] }})</dd></div>
                                <div><dt>Time</dt><dd><time datetime="{{ $entry['datetime'] }}">{{ $entry['time'] }}</time></dd></div>
                            </dl>
                        </button>
                        @if($selected && $selected['id'] === $entry['id'])
                            <section id="activity-detail-{{ $entry['id'] }}" class="review-confirmation" aria-labelledby="activity-detail-heading-{{ $entry['id'] }}">
                                <h4 id="activity-detail-heading-{{ $entry['id'] }}">Event details (administrators only)</h4>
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
                            </section>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if($entries->isEmpty())<p role="status">No activity found. Change your filters.</p>@if($page > 1)<a href="{{ $entries->url(1) }}">Return to the first page</a>@endif @endif
            {{ $entries->onEachSide(1)->links('components.pagination', ['label' => 'Activity pages']) }}
            @endisland
        </section>
    </div>
</x-filament-panels::page>
