<x-filament-panels::page>
    <div class="mentor-admin-content" aria-busy="false" wire:loading.attr="aria-busy">
        <p>Administrative activity is retained as a read-only record. Times use Europe/Belgrade with the exact UTC offset.</p>
        <section id="activity-results" aria-labelledby="activity-results-heading">
            <h2 id="activity-results-heading">Activity history</h2>
            <form wire:submit="applyFilters" class="mentor-workspace-filters">
                <div><label for="activity-search">Search actor, action or target</label><input id="activity-search" wire:model="search" maxlength="200"></div>
                <x-dropdown id="activity-action" label="Action" wire-model="action" :selected="$action" :options="$actionOptions" />
                <div><label for="activity-from">From date (inclusive)</label><input id="activity-from" type="date" wire:model="from"></div>
                <div><label for="activity-to">To date (inclusive)</label><input id="activity-to" type="date" wire:model="to" aria-describedby="activity-date-error" @if($errors->has('to')) aria-invalid="true" @endif></div>
                <p id="activity-date-error" class="field-error">{{ $errors->first('to') }}</p>
                <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
                <a href="{{ static::getUrl() }}#activity-results">Clear filters</a>
            </form>
            <ul class="mentor-workspace-list">
                @foreach($entries as $entry)
                    <li wire:key="activity-{{ $entry['id'] }}">
                        <h3>{{ $entry['action'] }}</h3>
                        <p>Actor: {{ $entry['actor'] }} ({{ $entry['actor_email'] }})</p>
                        <p>Target: {{ $entry['target'] }}</p>
                        <p>Time: <time datetime="{{ $entry['datetime'] }}">{{ $entry['time'] }}</time></p>
                    </li>
                @endforeach
            </ul>
            @if($entries->isEmpty())<p role="status">No activity found. Change your filters.</p>@if($page > 1)<a href="{{ $entries->url(1) }}">Return to the first page</a>@endif @endif
            {{ $entries->onEachSide(1)->links('components.pagination', ['label' => 'Activity pages']) }}
        </section>
    </div>
</x-filament-panels::page>
