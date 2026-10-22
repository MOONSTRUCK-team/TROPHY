<x-layout title="Find a mentor — TROPHY">
    <section class="mentor-directory">
        <p class="eyebrow">Learn from experience</p>
        <h1>Find a mentor</h1>
        <p>Explore our mentor community and find experience to support your next step.</p>
        <x-form-feedback :field-ids="['search' => 'mentor-search', 'expertise' => 'mentor-expertise', 'industries' => 'mentor-industries', 'support' => 'mentor-support']" />
        <form method="get" action="{{ route('mentors.index') }}" class="account-form mentor-search-form">
            <label for="mentor-search">Keyword</label>
            <input id="mentor-search" type="search" name="search" maxlength="200" value="{{ $applied['search'] }}" placeholder="Name, organization or experience">
            <div class="mentor-filter-groups">
                @foreach(['expertise' => ['Expertise', 'Mentors must offer all selected expertise.'], 'industries' => ['Industry / domain', 'Match any selected industry.'], 'support' => ['Support offered', 'Match any selected support type.']] as $group => [$label, $hint])
                    <fieldset id="mentor-{{ $group }}" aria-describedby="mentor-{{ $group }}-hint">
                        <legend>{{ $label }}</legend>
                        <p id="mentor-{{ $group }}-hint">{{ $hint }}</p>
                        @forelse($choices[$group] as $choice)
                            <label class="checkbox-row"><input type="checkbox" name="{{ $group }}[]" value="{{ $choice['id'] }}" @checked(in_array($choice['id'], $applied[$group], true))> {{ $choice['name'] }}</label>
                        @empty
                            <p>No categories available yet.</p>
                        @endforelse
                    </fieldset>
                @endforeach
            </div>
            <p>Choose your filters, then press Search to update results.</p>
            <div class="hero-actions"><button class="button" type="submit">Search</button><a class="text-link" href="{{ route('mentors.index') }}">Clear filters</a></div>
        </form>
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
                        <h2>No mentors on this page.</h2><a class="text-link" href="{{ route('mentors.index') }}">Return to the first page</a>
                    @else
                        <h2>No mentors available yet.</h2><p>Please check back as our mentor community grows.</p>
                    @endif
                </div>
            @endforelse
        </div>
        {{ $mentors->onEachSide(1)->links('components.pagination') }}
    </section>
</x-layout>
