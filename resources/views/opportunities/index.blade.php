<x-layout title="Opportunities — TROPHY">
    <section class="mentor-directory">
        <p class="eyebrow">Make your next move</p>
        <h1>Opportunities</h1>
        <p>Explore funding opportunities, innovation resources, events and programs.</p>
        <x-form-feedback :field-ids="['category' => 'opportunity-category', 'from' => 'opportunity-from', 'to' => 'opportunity-to', 'include_past' => 'opportunity-past']" />
        <div class="mentor-browser-content">
        @if($opportunities->total() <= 3)<span id="opportunity-results" class="mentor-results-anchor" aria-hidden="true"></span>@endif
        <form id="opportunity-filters" method="get" action="{{ route('opportunities.index') }}#opportunity-results" class="account-form mentor-search-form">
            <div><label for="opportunity-keywords">Search opportunities and resources</label><input id="opportunity-keywords" name="q" type="search" maxlength="200" value="{{ $applied['q'] ?? '' }}" placeholder="Search by name, organisation, topic or keyword"></div>
            <div class="mentor-filter-groups opportunity-filter-groups">
                <x-dropdown id="opportunity-type" name="type" label="Opportunity / resource type" :selected="$applied['type'] ?? $applied['category']"
                    :options="[['id' => '', 'name' => 'All types'], ['id' => 'funding', 'name' => 'Funding opportunities'], ['id' => 'resource', 'name' => 'Innovation resources'], ['id' => 'event', 'name' => 'Events'], ['id' => 'program', 'name' => 'Programs']]" />
                <x-dropdown id="opportunity-themes" name="themes" label="Thematic area" :multiple="true" :selected="$applied['themes'] ?? []" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::THEMES)" />
                <x-dropdown id="opportunity-tags" name="tags" label="Support / resource type" :multiple="true" :selected="$applied['tags'] ?? []" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::TAGS)" />
                <x-dropdown id="opportunity-regions" name="regions" label="Eligible country / region" :multiple="true" :selected="$applied['regions'] ?? []" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::REGIONS)" />
                <x-dropdown id="opportunity-availability" name="availability" label="Availability" :selected="$applied['availability'] ?? ''" :options="collect(\App\Support\OpportunityVocabulary::AVAILABILITY)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->prepend(['id' => '', 'name' => 'All availability'])->values()->all()" />
                <x-dropdown id="opportunity-sort" name="sort" label="Sort by" :selected="$applied['sort'] ?? 'date'" :options="[['id' => 'date', 'name' => 'Deadline / original order'], ['id' => 'az', 'name' => 'Name (A–Z)'], ['id' => 'newest', 'name' => 'Newest source records']]" />
                <x-date-picker id="opportunity-from" name="from" label="From date" :value="$applied['from']" />
                <x-date-picker id="opportunity-to" name="to" label="To date" :value="$applied['to']" />
            </div>
            <p class="multi-select-hint">Select any matching options within a filter. Date filters apply only to entries with a stated event date or deadline. Eligibility and current availability are determined by the provider.</p>
            <div class="hero-actions"><button class="button" type="submit">Search</button><a class="text-link" href="{{ route('opportunities.index') }}#opportunity-results">Clear filters</a></div>
        </form>
        <section @if($opportunities->total() > 3) id="opportunity-results" @endif class="mentor-results {{ $opportunities->isEmpty() ? 'mentor-results-empty' : '' }}" aria-label="Opportunity search results">
            <p role="status">{{ $opportunities->total() }} opportunities found.</p>
            <div class="opportunity-grid">
                @forelse($opportunities as $opportunity)
                    <x-opportunity-card :opportunity="$opportunity" />
                @empty
                    <div class="empty-state">
                        @if(collect($applied)->filter()->isNotEmpty())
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
