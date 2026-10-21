<x-layout :title="$mentor['full_name'].' — TROPHY'">
    <article class="mentor-profile">
        <a class="text-link" href="{{ route('mentors.index') }}">Back to mentors</a>
        <p class="eyebrow">Meet your mentor</p>
        <h1>{{ $mentor['full_name'] }}</h1>
        <p>{{ $mentor['job_title'] }} · {{ $mentor['organization'] }}</p>
        <p class="availability">{{ \App\Enums\MentorAvailability::from($mentor['availability'])->label() }}</p>
        <section><h2>About</h2><p class="mentor-biography">{{ $mentor['biography'] }}</p></section>
        @foreach(['expertise_areas' => 'Expertise', 'industry_domains' => 'Industry / domain', 'support_types' => 'Support offered'] as $field => $label)
            <section><h2>{{ $label }}</h2><ul>@foreach($mentor[$field] as $choice)<li>{{ $choice['name'] }}</li>@endforeach</ul></section>
        @endforeach
        @if($mentor['availability'] !== 'not_accepting_requests')
            <section id="request-setup">
                <h2>Request mentorship</h2>
                <p>Students and startup representatives can request mentorship after confirming their email and completing their profile.</p>
                @guest
                    <a class="button" href="{{ route('login', ['mentor' => $mentor['id']]) }}">Log in to request mentorship</a>
                    <a class="text-link" href="{{ route('register', ['mentor' => $mentor['id']]) }}">Create a student or startup account</a>
                @else
                    @if(auth()->user()->isRequester())
                        <a class="button" href="{{ route('mentors.show', ['mentor' => $mentor['id'], 'request' => 1]) }}">Continue to request mentorship</a>
                    @else
                        <p>Mentorship requests are available to student and startup representative accounts.</p>
                    @endif
                @endguest
            </section>
        @endif
    </article>
</x-layout>
