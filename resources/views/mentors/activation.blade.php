<x-layout title="Mentor activation — TROPHY">
    <section class="account-panel" aria-labelledby="activation-heading">
        @if(!$invitation)
            <h1 id="activation-heading">This link is unavailable</h1>
            <p>This activation link is invalid or no longer available. Use the newest activation email or contact the administrator.</p>
            <p><a href="{{ route('login') }}">Log in</a> if you already have an account.</p>
        @else
            <h1 id="activation-heading">Your mentor activation</h1>
            <p>Hello {{ $invitation->full_name }}. An administrator has created your private mentor draft.</p>
            <dl>
                <dt>Fixed email</dt><dd>{{ $invitation->email }}</dd>
                <dt>Expires</dt><dd><time datetime="{{ $invitation->expires_at->toIso8601String() }}">{{ $invitation->expires_at->toDateTimeString() }} {{ $invitation->expires_at->timezoneName }}</time></dd>
            </dl>
            <p>This activation is single use and valid for 14 days from issue. Use the newest activation email.</p>
            <p>Your profile remains private. Activation requires your own password and privacy-terms acceptance. You must then check and complete your profile and give separate public-display consent before publication.</p>
            @if($wrongIdentity)
                <p>You are signed in with a different account or an expired session. Sign out to continue with the fixed email above.</p>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="button" type="submit">Sign out</button></form>
            @endif
        @endif
    </section>
</x-layout>
