<x-layout title="Opportunities — TROPHY">
    <section class="mentor-directory">
        <p class="eyebrow">Make your next move</p>
        <h1>Opportunities</h1>
        <p>Explore funding calls, events and programs.</p>
        <section id="opportunity-results" class="mentor-results" aria-label="Opportunity search results">
            <p role="status">{{ $opportunities->total() }} opportunities found.</p>
            <div class="opportunity-grid">
                @forelse($opportunities as $opportunity)
                    <article class="opportunity-card"><span class="category">{{ ucfirst($opportunity['category']) }}</span><h2>{{ $opportunity['title'] }}</h2><p>{{ $opportunity['short_description'] }}</p><p>{{ $opportunity['source'] }}</p><p>{{ $opportunity['date_label'] }}: {{ $opportunity['date'] }}</p></article>
                @empty
                    <div class="empty-state"><h2>No opportunities available yet.</h2><p>Please check back for new opportunities.</p></div>
                @endforelse
            </div>
            {{ $opportunities->onEachSide(1)->links('components.pagination', ['label' => 'Opportunity result pages']) }}
        </section>
    </section>
</x-layout>
