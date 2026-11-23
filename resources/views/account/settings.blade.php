<x-layout title="Account settings — TROPHY"><section class="account-panel"><h1>Account settings</h1><x-form-feedback />
<p>Login email: <strong>{{ auth()->user()->email }}</strong></p><p>Role: <strong>{{ ucfirst(auth()->user()->role->value) }}</strong>. Your role stays fixed.</p>
<p>For a login email correction, <a href="{{ route('password.request') }}">contact the administrator</a>.</p>
@if(auth()->user()->isRequester())<p>To change your private contact email or phone, <a href="{{ route('account.profile') }}">edit your profile</a>.</p>@endif
<h2>Change password</h2><p>Your current session stays open. Your other sessions and existing recovery links will end.</p>
<form method="POST" action="{{ route('account.password') }}" class="account-form"><p class="required-note">* Required field</p>@csrf @method('PUT')
@foreach(['current_password'=>'Current password','password'=>'New password (at least 12 characters)','password_confirmation'=>'Confirm new password'] as $key=>$label)
<label for="{{ $key }}">{{ $label }} <x-required-mark /></label><input id="{{ $key }}" name="{{ $key }}" type="password" autocomplete="{{ $key==='current_password' ? 'current-password' : 'new-password' }}" required @if($key==='password') minlength="12" maxlength="1024" @endif @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>
@error($key)<p id="{{ $key }}-error" class="field-error">{{ $message }}</p>@enderror
@endforeach
<button class="button" type="submit">Change password</button></form></section></x-layout>
