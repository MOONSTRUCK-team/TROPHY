<x-layout :title="$opportunity['title'].' — TROPHY'">
    <article class="mentor-profile">
        <a class="text-link" href="{{ route('opportunities.index') }}#opportunity-results">Back to opportunities</a>
        <p class="eyebrow">{{ $opportunity['type_label'] ?? ucfirst($opportunity['category']) }}</p>
        <h1>{{ $opportunity['title'] }}</h1>
        <p>Source: {{ $opportunity['source'] }}</p>
        @if($opportunity['starts_at'])<p>Start date: <time datetime="{{ $opportunity['starts_at'] }}">{{ $opportunity['start_date'] }}</time></p>@endif
        @if($opportunity['occurs_at'])<p>{{ $opportunity['starts_at'] ? 'End date / deadline' : $opportunity['date_label'] }}: <time datetime="{{ $opportunity['occurs_at'] }}">{{ $opportunity['date'] }}</time></p>@endif
        @if($opportunity['organisation'] ?? null)<p>Organisation / programme: {{ $opportunity['organisation'] }}</p>@endif
        @if($opportunity['thematic_area'] ?? null)<p>Thematic area: {{ $opportunity['thematic_area'] }}</p>@endif
        @if($opportunity['type_tags'] ?? [])<p>Support / resource type: {{ implode(', ', $opportunity['type_tags']) }}</p>@endif
        @if($opportunity['eligible_regions'] ?? [])<p>Eligible country / region: {{ implode(', ', $opportunity['eligible_regions']) }}</p>@endif
        @if($opportunity['availability_label'] ?? null)<p><strong>{{ $opportunity['availability_label'] }}</strong></p>@endif
        @if($opportunity['status_notes'] ?? null)<section><h2>Provider and source notes</h2><p class="mentor-biography">{{ $opportunity['status_notes'] }}</p></section>@endif
        <section><h2>About this opportunity</h2><p class="mentor-biography">{{ $opportunity['description'] }}</p></section>
        @if($opportunity['submitted_by'] ?? null)<p>Submitted / researched by: {{ $opportunity['submitted_by'] }}</p>@endif
        @if($opportunity['source_date'] ?? null)<p>Source record date: {{ $opportunity['source_date'] }} (submission or research date).</p>@endif
        @if($opportunity['last_verified_at'] ?? null)<p>Last verified: {{ $opportunity['last_verified_at'] }}</p>@endif
        @if($opportunity['external_link'])
            <a class="button" href="{{ $opportunity['external_link'] }}" target="_blank" rel="noopener noreferrer">Visit opportunity website ↗</a>
        @endif
    </article>
</x-layout>
