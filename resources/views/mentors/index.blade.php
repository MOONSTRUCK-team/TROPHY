<x-layout title="Find a mentor — TROPHY">
    <section class="mentor-directory">
        <p class="eyebrow">Learn from experience</p>
        <h1>Find a mentor</h1>
        <p>Explore our mentor community and find experience to support your next step.</p>
        <x-form-feedback :field-ids="['search' => 'mentor-search', 'expertise' => 'mentor-expertise', 'industries' => 'mentor-industries', 'support' => 'mentor-support']" />
        <div class="mentor-browser-content">
        @if($mentors->isEmpty())<span id="mentor-results" class="mentor-results-anchor" aria-hidden="true"></span>@endif
        <form id="mentor-filters" method="get" action="{{ route('mentors.index') }}#mentor-results" class="account-form mentor-search-form">
            <label for="mentor-search">Keyword</label>
            <input id="mentor-search" type="search" name="search" maxlength="200" value="{{ $applied['search'] }}" placeholder="Name, organization or experience">
            <div class="mentor-filter-groups">
                @foreach(['expertise' => 'Expertise', 'industries' => 'Industry / domain', 'support' => 'Support offered'] as $group => $label)
                    <x-dropdown :multiple="true" :id="'mentor-'.$group" :label="$label" :name="$group"
                        :options="$choices[$group]" :selected="$applied[$group]" />
                @endforeach
            </div>
            <p>Mentors must match every selected option. Choose your filters, then press Search to update results.</p>
            <div class="hero-actions"><button class="button" type="submit">Search</button><a class="text-link" href="{{ route('mentors.index') }}#mentor-results">Clear filters</a></div>
        </form>
        <section @unless($mentors->isEmpty()) id="mentor-results" @endunless class="mentor-results {{ $mentors->isEmpty() ? 'mentor-results-empty' : '' }}" aria-label="Mentor search results">
        <p role="status">{{ $mentors->total() }} {{ $mentors->total() === 1 ? 'mentor' : 'mentors' }} found.</p>
        <div class="mentor-grid">
            @forelse($mentors as $mentor)
                <x-mentor-card :mentor="[
                    'name' => $mentor['full_name'], 'organization' => $mentor['organization'],
                    'expertise' => implode(' · ', array_column($mentor['expertise_areas'], 'name')),
                    'support' => implode(' · ', array_column($mentor['support_types'], 'name')),
                    'availability' => \App\Enums\MentorAvailability::from($mentor['availability'])->label(),
                    'url' => route('mentors.show', ['mentor' => $mentor['id']]),
                ]" />
            @empty
                <div class="empty-state">
                    @if($applied['search'] || $applied['expertise'] || $applied['industries'] || $applied['support'])
                        <h2>No mentors match your search.</h2><p>Change your choices and press Search, or clear filters to explore all mentors.</p>
                    @elseif($mentors->currentPage() > 1)
                        <h2>No mentors on this page.</h2><a class="text-link" href="{{ route('mentors.index') }}#mentor-results">Return to the first page</a>
                    @else
                        <h2>No mentors available yet.</h2><p>Please check back as our mentor community grows.</p>
                    @endif
                </div>
            @endforelse
        </div>
        {{ $mentors->onEachSide(1)->links('components.pagination') }}
        </section>
        </div>
    </section>
</x-layout>
