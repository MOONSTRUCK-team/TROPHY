@props(['opportunity'])
<article class="opportunity-card">
    <div class="card-top"><span class="category">{{ $opportunity['category'] ?? 'Opportunity' }}</span><span class="card-symbol" aria-hidden="true">↗</span></div>
    <h3>{{ $opportunity['title'] }}</h3>
    <p class="card-description">{{ $opportunity['description'] ?? '' }}</p>
    <p class="opportunity-date">{{ $opportunity['date'] ?? 'Details coming soon' }}</p>
</article>
