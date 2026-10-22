@props(['card'])
@if($card)
    <section class="completion-notice" aria-label="Counterpart contact details">
        <h2>{{ $card['role'] === 'mentor' ? 'Mentor contact details' : 'Requester contact details' }}</h2>
        <p>{{ $card['name'] }}</p>
        <dl><dt>Contact email</dt><dd><a href="mailto:{{ $card['contact_email'] }}">{{ $card['contact_email'] }}</a></dd>
            @if($card['contact_phone'])<dt>Phone</dt><dd>{{ $card['contact_phone'] }}</dd>@endif
        </dl>
        <p>Continue your conversation outside TROPHY.</p>
    </section>
@endif
