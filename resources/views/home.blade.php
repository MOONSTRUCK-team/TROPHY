<x-layout>
    <section class="hero" aria-labelledby="home-title">
        <p class="eyebrow">A connection can change your next step</p>
        <h1 id="home-title">Good ideas go further.<br><span>Go together.</span></h1>
        <p>Find experienced mentors and discover opportunities to turn your ambition into action.</p>
        <div class="hero-actions"><a class="button" href="{{ route('mentors.index') }}">Find a mentor <span aria-hidden="true">↗</span></a><a href="{{ route('opportunities.index') }}">Explore opportunities →</a></div>
    </section>
    @if ($samples)
        <p class="sample-note"><strong>Sample content</strong> · Meet the kind of mentors and opportunities you’ll find here. These examples are fictional.</p>
    @endif
    <section class="discovery-section" aria-labelledby="mentors-heading">
        <div class="section-heading"><div><p class="eyebrow">Learn from experience</p><h2 id="mentors-heading">{{ $samples ? 'Popular mentors' : 'Mentors' }}</h2></div><a class="text-link" href="{{ route('mentors.index') }}">All mentors ↗</a></div>
        <div class="mentor-grid">
            @forelse ($mentors as $mentor)
                <x-mentor-card :mentor="$mentor" />
            @empty
                <div class="empty-state"><h3>Mentors are coming soon</h3><p>Our mentor community is taking shape. Check back for people who can help you move forward.</p></div>
            @endforelse
        </div>
    </section>
    <section class="discovery-section" aria-labelledby="opportunities-heading">
        <div class="section-heading"><div><p class="eyebrow">Make your next move</p><h2 id="opportunities-heading">{{ $samples ? 'Popular opportunities' : 'Upcoming opportunities' }}</h2></div><a class="text-link" href="{{ route('opportunities.index') }}">All opportunities ↗</a></div>
        <div class="opportunity-grid">
            @forelse ($opportunities as $opportunity)
                <x-opportunity-card :opportunity="$opportunity" />
            @empty
                <div class="empty-state"><h3>Opportunities are coming soon</h3><p>Funding calls, events and programmes will appear here when they are ready to explore.</p></div>
            @endforelse
        </div>
    </section>
</x-layout>
