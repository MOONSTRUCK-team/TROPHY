<x-layout title="My requests — TROPHY">
    <section class="account-panel">
        <h1>My requests</h1>
        <p>See your saved requests and their current status.</p>
        @forelse($requests as $item)
            <article class="request-history-item">
                <h2><a href="{{ route('mentorship-requests.show', ['id' => $item['id']]) }}">{{ $item['mentor_name'] }}</a></h2>
                <p>{{ $item['support_name'] }} · {{ ucfirst($item['status']) }}</p>
                <p>Sent <time datetime="{{ $item['created_at'] }}">{{ $item['created_at'] }} UTC</time></p>
                <a class="text-link" href="{{ route('mentorship-requests.show', ['id' => $item['id']]) }}">View request</a>
            </article>
        @empty
            <p>No requests yet.</p><p>Find a mentor to send your first request.</p>
        @endforelse
        {{ $requests->links() }}
        <p><a class="text-link" href="{{ route('mentors.index') }}">Find a mentor</a></p>
    </section>
</x-layout>
