<x-layout title="Incoming requests — TROPHY">
    <section class="account-panel">
        <h1 id="incoming-requests-heading" tabindex="-1">Incoming requests</h1>
        <p>Review each request and choose whether you can help.</p>
        @forelse($requests as $item)
            <article class="request-history-item" id="incoming-{{ $item['id'] }}">
                <h2>Request #{{ $item['id'] }}</h2>
                <p>{{ $item['support_name'] }} · {{ ucfirst($item['status']) }}</p>
                <p>Received {{ $item['created_at'] }} UTC</p>
                <a class="button" href="{{ route('mentorship-requests.incoming', ['request' => $item['id'], 'page' => $requests->currentPage()]) }}">Review request</a>
            </article>
        @empty
            <p>No incoming requests yet.</p>
        @endforelse
        {{ $requests->links() }}
        @if($selected)
            <div x-data="{}" x-init="$nextTick(() => $refs.incomingDialog.showModal())">
                <dialog x-ref="incomingDialog" aria-labelledby="incoming-request-title" class="request-dialog"
                    x-on:close="(document.getElementById('incoming-{{ $selected['id'] }}')?.querySelector('a') || document.getElementById('incoming-requests-heading'))?.focus()">
                    <h2 id="incoming-request-title">Request #{{ $selected['id'] }}</h2>
                    <x-form-feedback :field-ids="['decline_note' => 'decline-note']" />
                    <p>Status: {{ ucfirst($selected['status']) }}</p>
                    <p>Support: {{ $selected['support_name'] }}</p>
                    <h3>Message</h3><p class="mentor-biography">{{ $selected['message'] }}</p>
                    <h3>Requester profile</h3>
                    <p>{{ $selected['requester']['role'] === 'startup' ? 'Startup representative' : 'Student' }}</p>
                    <dl>@foreach($selected['requester']['fields'] as $field)<dt>{{ $field['label'] }}</dt><dd>{{ $field['value'] ?? 'Not provided' }}</dd>@endforeach</dl>
                    @if($selected['decline_note'])<h3>Decline explanation</h3><p>{{ $selected['decline_note'] }}</p>@endif
                    <x-accepted-contact-card :card="$selected['contact_card']" />
                    @if($selected['can_decide'])
                        <p>Unanswered requests expire at {{ $selected['expires_at'] }}.</p>
                        <form method="post" action="{{ route('mentorship-requests.accept', ['id' => $selected['id']]) }}" class="account-form">
                            @csrf<input type="hidden" name="page" value="{{ $requests->currentPage() }}"><button class="button" type="submit" autofocus>Accept request</button>
                        </form>
                        <form method="post" action="{{ route('mentorship-requests.decline', ['id' => $selected['id']]) }}" class="account-form">
                            @csrf<input type="hidden" name="page" value="{{ $requests->currentPage() }}">
                            <label for="decline-note">Explanation (optional)</label>
                            <textarea id="decline-note" name="decline_note" maxlength="1000" @error('decline_note') aria-invalid="true" aria-describedby="decline-note-error" @enderror>{{ old('decline_note') }}</textarea>
                            <p>The requester can read this explanation on the platform.</p>
                            @error('decline_note')<p id="decline-note-error" class="field-error">{{ $message }}</p>@enderror
                            <button class="button button-secondary" type="submit">Decline request</button>
                        </form>
                    @endif
                    <button type="button" class="button button-secondary" x-on:click="$refs.incomingDialog.close()">Close</button>
                </dialog>
            </div>
        @endif
    </section>
</x-layout>
