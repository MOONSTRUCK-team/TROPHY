@props(['opportunity'])
@if(isset($opportunity['url']))
<a class="opportunity-card mentor-clickable-card mentor-card-link" href="{{ $opportunity['url'] }}" aria-label="View opportunity {{ $opportunity['title'] }}">
@else
<article class="opportunity-card">
@endif
    <div class="card-top"><span class="category">{{ $opportunity['type_label'] ?? ucfirst($opportunity['category'] ?? 'Opportunity') }}</span><span class="card-symbol" aria-hidden="true">↗</span></div>
    <h3>{{ $opportunity['title'] }}</h3>
    <p class="card-description">{{ $opportunity['short_description'] ?? $opportunity['description'] ?? '' }}</p>
    @if($opportunity['organisation'] ?? null)<p>{{ $opportunity['organisation'] }}</p>@endif
    @if($opportunity['thematic_area'] ?? null)<p class="opportunity-taxonomy">{{ $opportunity['thematic_area'] }}</p>@endif
    @if($opportunity['type_tags'] ?? [])<p class="opportunity-taxonomy">{{ implode(' · ', $opportunity['type_tags']) }}</p>@endif
    @if($opportunity['eligible_regions'] ?? [])<p>{{ implode(', ', $opportunity['eligible_regions']) }}</p>@endif
    @if($opportunity['availability_label'] ?? null)<p class="opportunity-availability {{ ($opportunity['availability_status'] ?? '') === 'closed' ? 'opportunity-closed' : '' }}">{{ $opportunity['availability_label'] }}</p>@endif
    @if(isset($opportunity['source']))<p>Source: {{ $opportunity['source'] }}</p>@endif
    @if($opportunity['start_date'] ?? null)<p class="opportunity-date">Start date: {{ $opportunity['start_date'] }}</p>@endif
    @if($opportunity['date'] ?? null)<p class="opportunity-date">@if(isset($opportunity['date_label'])){{ ($opportunity['start_date'] ?? null) ? 'End date / deadline' : $opportunity['date_label'] }}: @endif{{ $opportunity['date'] }}</p>@endif
@if(isset($opportunity['url']))</a>@else</article>@endif
