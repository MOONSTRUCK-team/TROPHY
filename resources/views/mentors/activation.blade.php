<x-layout title="Mentor activation — TROPHY">
    <section class="account-panel" aria-labelledby="activation-heading">
        @if(!$invitation)
            <h1 id="activation-heading">This link is unavailable</h1>
            <p>It may have expired, been replaced, been cancelled or already been used. If you have completed setup, <a href="{{ route('login') }}">log in</a>. Otherwise, contact the administrator for a new link.</p>
        @else
            <x-form-feedback :field-ids="['password' => 'activation-password', 'password_confirmation' => 'activation-password-confirmation', 'privacy' => 'activation-privacy']" />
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
            @else
                <form method="POST" action="{{ route('mentor-activations.activate', ['id' => $invitation->id]) }}" class="account-form"><p class="required-note">* Required field</p>
                    @csrf
                    <label for="activation-password">Password <x-required-mark /></label>
                    <input id="activation-password" type="password" name="password" autocomplete="new-password" minlength="12" required aria-describedby="activation-password-help activation-password-error" @error('password') aria-invalid="true" @enderror>
                    <p id="activation-password-help">Use at least 12 characters.</p>
                    @error('password')<p id="activation-password-error" class="field-error">{{ $message }}</p>@enderror
                    <label for="activation-password-confirmation">Confirm password <x-required-mark /></label>
                    <input id="activation-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
                    <label class="checkbox-row" for="activation-privacy">
                        <input id="activation-privacy" type="checkbox" name="privacy" value="1" required @error('privacy') aria-invalid="true" aria-describedby="activation-privacy-error" @enderror>
                        <span>I have read the <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy Policy</a> and agree to the <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms of Service</a>. This is separate from public-display consent.</span>
                     <x-required-mark /></label>
                    @error('privacy')<p id="activation-privacy-error" class="field-error">{{ $message }}</p>@enderror
                    <button class="button" type="submit">Activate mentor account</button>
                </form>
            @endif
        @endif
    </section>
</x-layout>
