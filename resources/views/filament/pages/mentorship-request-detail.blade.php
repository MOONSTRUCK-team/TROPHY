<x-filament-panels::page>
    <div class="mentor-admin-content mentor-review-content">
        <a class="review-back-link" href="{{ $returnUrl }}">Back to mentorship requests</a>
        <section class="review-panel">
            <h2>Request #{{ $request['id'] }} · {{ ucfirst($request['status']) }}</h2>
            <p>Read-only oversight · {{ $request['support_name'] }}</p>
            <dl class="review-fields">
                @foreach(['requester' => 'Requester', 'mentor' => 'Mentor'] as $key => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ $request[$key]['name'] }} ({{ $request[$key]['role'] }}) · {{ $request[$key]['organization'] ?? 'Not provided' }}</dd></div>
                @endforeach
                @foreach($request['facts'] as $key => $value)
                    <div><dt>{{ ucwords(str_replace('_', ' ', $key)) }} (UTC)</dt><dd>{{ $value ?? 'Not recorded' }}</dd></div>
                @endforeach
                <div><dt>Responded by user</dt><dd>{{ $request['responded_by'] ?? 'Not recorded' }}</dd></div>
                <div><dt>Cancelled by user</dt><dd>{{ $request['cancelled_by'] ?? 'Not recorded' }}</dd></div>
            </dl>
        </section>
        <section class="review-panel"><h2>Original message</h2><p class="review-biography">{{ $request['message'] }}</p></section>
        <section class="review-panel"><h2>Decline note</h2><p class="review-biography">{{ $request['decline_note'] ?? 'Not provided' }}</p></section>
        <section class="review-panel"><h2>Timeline</h2><ol class="review-history-list">
            @foreach($request['timeline'] as $entry)<li>{{ $entry['label'] }} · {{ $entry['at'] }} (UTC)</li>@endforeach
        </ol></section>
    </div>
</x-filament-panels::page>
