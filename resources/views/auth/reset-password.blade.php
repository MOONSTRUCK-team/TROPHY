<x-layout title="Set your password — TROPHY"><section class="account-panel"><h1>Set new password</h1><x-form-feedback />
@if($valid)
<p>This private link can be used once, within {{ $manual ? '48 hours' : '60 minutes' }} of being created. Your other sessions will end.</p>
<form method="POST" action="{{ route($manual ? 'password.manual.update' : 'password.update') }}" class="account-form">@csrf
<input type="hidden" name="email" value="{{ $email }}"><input type="hidden" name="token" value="{{ $token }}">
<label for="password">New password (at least 12 characters)</label><input id="password" type="password" name="password" autocomplete="new-password" minlength="12" maxlength="1024" required>
<label for="password_confirmation">Confirm new password</label><input id="password_confirmation" type="password" name="password_confirmation" autocomplete="new-password" required>
<button class="button" type="submit">Set new password</button></form>
@else
<p>This recovery link is invalid or expired. Contact the administrator for a new link.</p><a href="{{ route('password.request') }}">Account assistance</a>
@endif
</section></x-layout>
