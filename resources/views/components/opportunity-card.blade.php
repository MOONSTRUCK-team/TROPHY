@props(['opportunity'])
<article class="opportunity-card {{ isset($opportunity['url']) ? 'mentor-clickable-card' : '' }}">
    @if(isset($opportunity['url']))<a class="mentor-card-link" href="{{ $opportunity['url'] }}" aria-label="View opportunity {{ $opportunity['title'] }}">@endif
    <div class="card-top"><span class="category">{{ ucfirst($opportunity['category'] ?? 'Opportunity') }}</span><span class="card-symbol" aria-hidden="true">↗</span></div>
    <h3>{{ $opportunity['title'] }}</h3>
    <p class="card-description">{{ $opportunity['short_description'] ?? $opportunity['description'] ?? '' }}</p>
    @if(isset($opportunity['source']))<p>Source: {{ $opportunity['source'] }}</p>@endif
    <p class="opportunity-date">@if(isset($opportunity['date_label'])){{ $opportunity['date_label'] }}: @endif{{ $opportunity['date'] ?? '' }}</p>
    @if(isset($opportunity['url']))</a>@endif
</article>
