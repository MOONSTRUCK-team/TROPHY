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
<form method="POST" action="{{ route('register.store') }}" class="account-form">@csrf<input type="hidden" name="role" value="{{ $role }}">
<label for="email">Email</label><input id="email" name="email" type="email" maxlength="255" autocomplete="email" value="{{ old('email') }}" required>
<label for="password">Password <span>(at least 12 characters)</span></label><input id="password" name="password" type="password" autocomplete="new-password" minlength="12" required>
<label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
<label class="check-label"><input name="privacy" type="checkbox" value="1" required @checked(old('privacy'))> I accept the <a href="{{ route('privacy') }}" target="_blank" rel="noopener">privacy and consent terms</a>.</label>
<button class="button" type="submit">Create account</button></form>
@endunless
<p>Already have an account? <a href="{{ route('login') }}">Log in</a></p></section>
</x-layout>
