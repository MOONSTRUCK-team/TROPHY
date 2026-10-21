<x-layout title="Request details — TROPHY">
    <section class="account-panel">
        <a class="text-link" href="{{ route('mentorship-requests.index') }}">My requests</a>
        <h1>Request to {{ $mentorship['mentor_name'] }}</h1>
        <x-form-feedback />
        <p>Status: {{ ucfirst($mentorship['status']) }}</p>
        <p>Support: {{ $mentorship['support_name'] }}</p>
        <h2>Original message</h2><p class="mentor-biography">{{ $mentorship['message'] }}</p>
        @if($mentorship['decline_note'])<h2>Mentor explanation</h2><p class="mentor-biography">{{ $mentorship['decline_note'] }}</p>@endif
        @if($mentorship['status'] === 'pending')
            <p>Unanswered requests expire at {{ $mentorship['expires_at'] }} UTC.</p>
            <form method="post" action="{{ route('mentorship-requests.cancel', ['id' => $mentorship['id']]) }}" class="account-form">
                @csrf
                <button type="submit" class="button button-secondary">Cancel request</button>
            </form>
        @elseif($mentorship['status'] === 'expired')
            <p>This unanswered request has expired.</p>
        @endif
        <p><a class="text-link" href="{{ route('mentors.index') }}">Explore mentors</a></p>
    </section>
</x-layout>
