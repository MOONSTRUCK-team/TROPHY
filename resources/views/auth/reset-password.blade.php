<x-layout title="Set your password — TROPHY"><section class="account-panel"><h1>Set new password</h1><x-form-feedback />
@if($valid)
<p>This private link can be used once, within {{ $manual ? '48 hours' : '60 minutes' }} of being created. Your other sessions will end.</p>
<form method="POST" action="{{ route($manual ? 'password.manual.update' : 'password.update') }}" class="account-form"><p class="required-note">* Required field</p>@csrf
<input type="hidden" name="email" value="{{ $email }}"><input type="hidden" name="token" value="{{ $token }}">
<label for="password">New password (at least 12 characters) <x-required-mark /></label><input id="password" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="1024" required @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>@error('password')<p id="password-error" class="field-error">{{ $message }}</p>@enderror
<label for="password_confirmation">Confirm new password <x-required-mark /></label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required @error('password_confirmation') aria-invalid="true" aria-describedby="password_confirmation-error" @enderror>@error('password_confirmation')<p id="password_confirmation-error" class="field-error">{{ $message }}</p>@enderror
<button class="button" type="submit">Set new password</button></form>
@else
<p>This recovery link is invalid or expired. Contact the administrator for a new link.</p><a href="{{ route('password.request') }}">Account assistance</a>
@endif
</section></x-layout>
