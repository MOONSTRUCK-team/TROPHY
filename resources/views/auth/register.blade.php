<x-layout title="Join TROPHY">
<section class="account-panel"><p class="eyebrow">JOIN THE COMMUNITY</p><h1>Create your account</h1>
@unless(in_array(request('role',old('role')),['student','startup','mentor'],true))
<p>Choose how you will use TROPHY.</p><div class="role-choices">
@foreach(['student'=>'Student','startup'=>'Startup representative','mentor'=>'Mentor'] as $role=>$label)
<a class="role-choice" href="{{ route('register',['role'=>$role]) }}">{{ $label }} <span aria-hidden="true">↗</span></a>
@endforeach</div>
@else
@php($role=old('role',request('role')))
<p>Registering as {{ ['student'=>'a student','startup'=>'a startup representative','mentor'=>'a mentor'][$role] }}. <a href="{{ route('register') }}">Change role</a></p>
<x-form-feedback />
<form method="POST" action="{{ route('register.store') }}" class="account-form"><p class="required-note">* Required field</p>@csrf<input type="hidden" name="role" value="{{ $role }}">
<label for="email">Email <x-required-mark /></label><input id="email" name="email" type="email" maxlength="255" autocomplete="email" value="{{ old('email') }}" required @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>@error('email')<p id="email-error" class="field-error">{{ $message }}</p>@enderror
<label for="password">Password <span>(at least 12 characters)</span> <x-required-mark /></label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>@error('password')<p id="password-error" class="field-error">{{ $message }}</p>@enderror
<label for="password_confirmation">Confirm password <x-required-mark /></label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required @error('password_confirmation') aria-invalid="true" aria-describedby="password_confirmation-error" @enderror>@error('password_confirmation')<p id="password_confirmation-error" class="field-error">{{ $message }}</p>@enderror
<label class="check-label"><input name="privacy" type="checkbox" value="1" required @checked(old('privacy'))> I have read the <a href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy Policy</a> and agree to the <a href="{{ route('terms') }}" target="_blank" rel="noopener">Terms of Service</a>. <x-required-mark /></label>
<button class="button" type="submit">Create account</button></form>
@endunless
<p>Already have an account? <a href="{{ route('login') }}">Log in</a></p></section>
</x-layout>
