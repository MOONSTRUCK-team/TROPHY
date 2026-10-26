<x-layout title="Opportunities — TROPHY">
    <section class="mentor-directory">
        <p class="eyebrow">Make your next move</p>
        <h1>Opportunities</h1>
        <p>Explore funding calls, events and programs.</p>
        <x-form-feedback :field-ids="['category' => 'opportunity-category', 'from' => 'opportunity-from', 'to' => 'opportunity-to', 'include_past' => 'opportunity-past']" />
        <div class="mentor-browser-content">
        @if($opportunities->isEmpty())<span id="opportunity-results" class="mentor-results-anchor" aria-hidden="true"></span>@endif
        <form id="opportunity-filters" method="get" action="{{ route('opportunities.index') }}#opportunity-results" class="account-form mentor-search-form">
            <div class="mentor-filter-groups">
                <x-dropdown id="opportunity-category" name="category" label="Category" :selected="$applied['category']"
                    :options="[['id' => '', 'name' => 'All categories'], ['id' => 'funding', 'name' => 'Funding'], ['id' => 'event', 'name' => 'Event'], ['id' => 'program', 'name' => 'Program']]" />
                <div><label for="opportunity-from">From date</label><input id="opportunity-from" type="date" name="from" value="{{ $applied['from'] }}"></div>
                <div><label for="opportunity-to">To date</label><input id="opportunity-to" type="date" name="to" value="{{ $applied['to'] }}"></div>
            </div>
            <label for="opportunity-past"><input id="opportunity-past" type="checkbox" name="include_past" value="1" @checked($applied['include_past'])> Include past opportunities</label>
            <p>Dates use Europe/Belgrade time and include both selected days. Choose filters, then press Search to update results.</p>
            <div class="hero-actions"><button class="button" type="submit">Search</button><a class="text-link" href="{{ route('opportunities.index') }}#opportunity-results">Clear filters</a></div>
        </form>
        <section @unless($opportunities->isEmpty()) id="opportunity-results" @endunless class="mentor-results {{ $opportunities->isEmpty() ? 'mentor-results-empty' : '' }}" aria-label="Opportunity search results">
            <p role="status">{{ $opportunities->total() }} opportunities found.</p>
            <div class="opportunity-grid">
                @forelse($opportunities as $opportunity)
                    <x-opportunity-card :opportunity="$opportunity" />
                @empty
                    <div class="empty-state">
                        @if($applied['category'] || $applied['from'] || $applied['to'] || $applied['include_past'])
                            <h2>No opportunities match your search.</h2><p>Change your choices and press Search, or clear filters.</p>
                        @elseif($opportunities->currentPage() > 1)
                            <h2>No opportunities on this page.</h2><a class="text-link" href="{{ route('opportunities.index') }}#opportunity-results">Return to the first page</a>
                        @else
                            <h2>No opportunities available yet.</h2><p>Please check back for new opportunities.</p>
                        @endif
                    </div>
                @endforelse
            </div>
            {{ $opportunities->onEachSide(1)->links('components.pagination', ['label' => 'Opportunity result pages']) }}
        </section>
        </div>
    </section>
</x-layout>
