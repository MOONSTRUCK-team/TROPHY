@props(['mentor'])
<article class="mentor-card">
    <div class="mentor-portrait" aria-hidden="true"><span>{{ collect(explode(' ', $mentor['name']))->map(fn ($word) => mb_substr($word, 0, 1))->take(2)->join('') }}</span></div>
    <div class="card-content">
        <p class="eyebrow">{{ $mentor['expertise'] ?? 'Mentorship' }}</p>
        <h3>@if(isset($mentor['url']))<a href="{{ $mentor['url'] }}">{{ $mentor['name'] }}</a>@else{{ $mentor['name'] }}@endif</h3>
        <p class="organization">{{ $mentor['organization'] ?? '' }}</p>
        <p class="card-description">{{ $mentor['support'] ?? '' }}</p>
        <p class="availability"><span aria-hidden="true"></span>{{ $mentor['availability'] ?? 'Availability coming soon' }}</p>
    </div>
</article>
