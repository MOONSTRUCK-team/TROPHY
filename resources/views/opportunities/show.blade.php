<x-layout :title="$opportunity['title'].' — TROPHY'">
    <article class="mentor-profile">
        <a class="text-link" href="{{ route('opportunities.index') }}#opportunity-results">Back to opportunities</a>
        <p class="eyebrow">{{ ucfirst($opportunity['category']) }}</p>
        <h1>{{ $opportunity['title'] }}</h1>
        <p>Source: {{ $opportunity['source'] }}</p>
        @if($opportunity['starts_at'])<p>Start date: <time datetime="{{ $opportunity['starts_at'] }}">{{ $opportunity['start_date'] }}</time></p>@endif
        <p>{{ $opportunity['starts_at'] ? 'End date / deadline' : $opportunity['date_label'] }}: <time datetime="{{ $opportunity['occurs_at'] }}">{{ $opportunity['date'] }}</time></p>
        <section><h2>About this opportunity</h2><p class="mentor-biography">{{ $opportunity['description'] }}</p></section>
        @if($opportunity['external_link'])
            <a class="button" href="{{ $opportunity['external_link'] }}" target="_blank" rel="noopener noreferrer">Visit opportunity website ↗</a>
        @endif
    </article>
</x-layout>
