<x-layout title="Mentor invitation — TROPHY">
    <section class="account-panel" aria-labelledby="invitation-heading">
        @if(!$invitation)
            <h1 id="invitation-heading">This link is unavailable</h1>
            <p>It may have expired, been replaced, been cancelled or already been used. If you have completed setup, <a href="{{ route('login') }}">log in</a>. Otherwise, contact the administrator for a new link.</p>
        @else
            <x-form-feedback :field-ids="['password' => 'invitation-password', 'password_confirmation' => 'invitation-password-confirmation', 'privacy' => 'invitation-privacy']" />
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
            @elseif($canAccept)
                <form method="POST" action="{{ route('mentor-invitations.accept', ['id' => $invitation->id]) }}" class="account-form">
                    @csrf
                    <p>You are accepting with the mentor account for {{ $invitation->email }}. Your password stays unchanged.</p>
                    <button class="button" type="submit">Accept invitation</button>
                </form>
            @elseif($target)
                <h2>Log in to accept invitation</h2>
                <p>Use your existing mentor account for {{ $invitation->email }}. Your password stays unchanged.</p>
                <p><a href="{{ route('login') }}">Log in</a></p>
            @else
                <h2>Create mentor account</h2>
                <p>To accept, you will choose a password and accept the privacy terms for the fixed email above. You can complete your mentor profile after signing in.</p>
                <form method="POST" action="{{ route('mentor-invitations.accept', ['id' => $invitation->id]) }}" class="account-form"><p class="required-note">* Required field</p>
                    @csrf
                    <label for="invitation-password">Password <x-required-mark /></label>
                    <input id="invitation-password" type="password" name="password" autocomplete="new-password" minlength="12" required aria-describedby="invitation-password-help invitation-password-error" @error('password') aria-invalid="true" @enderror>
                    <p id="invitation-password-help">Use at least 12 characters.</p>
                    @error('password')<p id="invitation-password-error" class="field-error">{{ $message }}</p>@enderror
                    <label for="invitation-password-confirmation">Confirm password <x-required-mark /></label>
                    <input id="invitation-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
                    <label class="checkbox-row" for="invitation-privacy">
                        <input id="invitation-privacy" type="checkbox" name="privacy" value="1" required @error('privacy') aria-invalid="true" aria-describedby="invitation-privacy-error" @enderror>
                        <span>I have read the <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy Policy</a> and agree to the <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms of Service</a>. This is separate from public-display consent.</span>
                     <x-required-mark /></label>
                    @error('privacy')<p id="invitation-privacy-error" class="field-error">{{ $message }}</p>@enderror
                    <button class="button" type="submit">Create mentor account</button>
                </form>
            @endif
            <p>Opening this invitation does not create or approve an account. Public display requires your complete profile and separate public-display consent.</p>
        @endif
    </section>
</x-layout>
