<x-layout title="Mentor invitation — TROPHY">
    <section class="account-panel" aria-labelledby="invitation-heading">
        @if(!$invitation)
            <h1 id="invitation-heading">This link is unavailable</h1>
            <p>This invitation link is invalid or no longer available. Use the newest invitation email or contact the administrator.</p>
            <p><a href="{{ route('login') }}">Log in</a> if you already have an account.</p>
        @else
            <h1 id="invitation-heading">Your mentor invitation</h1>
            <p>Hello {{ $invitation->full_name }}. You have been invited to join TROPHY as a mentor.</p>
            <dl>
                <dt>Fixed email</dt><dd>{{ $invitation->email }}</dd>
                <dt>Expires</dt><dd><time datetime="{{ $invitation->expires_at->toIso8601String() }}">{{ $invitation->expires_at->toDateTimeString() }} {{ $invitation->expires_at->timezoneName }}</time></dd>
            </dl>
            <p>This invitation is single use and valid for 14 days from issue. Use the newest invitation email.</p>
            @if($wrongIdentity)
                <p>You are signed in with a different account or an expired session. Sign out, then sign in with the fixed email above to continue.</p>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="button" type="submit">Sign out</button></form>
            @elseif($target)
                <h2>Log in to accept invitation</h2>
                <p>Use your existing mentor account for {{ $invitation->email }}. Your password stays unchanged.</p>
                <p><a href="{{ route('login') }}">Log in</a></p>
            @else
                <h2>Create mentor account</h2>
                <p>To accept, you will choose a password and accept the privacy terms for the fixed email above. You can complete your mentor profile after signing in.</p>
            @endif
            <p>Opening this invitation does not create or approve an account. Public display requires your complete profile and separate public-display consent.</p>
        @endif
    </section>
</x-layout>
