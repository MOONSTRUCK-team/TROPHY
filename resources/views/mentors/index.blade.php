<x-layout title="Find a mentor — TROPHY">
    <section class="mentor-directory">
        <p class="eyebrow">Learn from experience</p>
        <h1>Find a mentor</h1>
        <p>Explore our mentor community and find experience to support your next step.</p>
        <div class="mentor-grid">
            @forelse($mentors as $mentor)
                <x-mentor-card :mentor="[
                    'name' => $mentor['full_name'], 'organization' => $mentor['organization'],
                    'expertise' => implode(' · ', array_column($mentor['expertise_areas'], 'name')),
                    'support' => implode(' · ', array_column($mentor['support_types'], 'name')),
                    'availability' => \App\Enums\MentorAvailability::from($mentor['availability'])->label(),
                    'url' => route('mentors.show', ['mentor' => $mentor['id']]),
                ]" />
            @empty
                <div class="empty-state"><h2>No mentors available yet.</h2><p>Please check back as our mentor community grows.</p></div>
            @endforelse
        </div>
        {{ $mentors->links() }}
    </section>
</x-layout>
