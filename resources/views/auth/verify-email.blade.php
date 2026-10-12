<x-layout title="Confirm email — TROPHY"><section class="account-panel"><h1>Confirm your email</h1><x-form-feedback />
@if(auth()->user()->hasVerifiedEmail())
<p role="status">Your email is confirmed.</p>
@else
<p>You can save your profile now. Confirm your email before sending mentorship requests or submitting a mentor profile for review.</p>
<p role="status">@if(!$attempt || $attempt->status === 'failed')We could not queue or submit your confirmation email. Please try again.@elseif($attempt->status === 'submitted')Confirmation submitted to the mail server. Check your inbox and spam folder.@elseif($attempt->status === 'cancelled')The previous confirmation is obsolete. Request a new one.@else Confirmation email queued for sending.@endif</p>
<form method="POST" action="{{ route('verification.send') }}" class="account-form">@csrf<button class="button" type="submit">Resend confirmation</button></form>
@endif
<p><a href="{{ route('account') }}">Back to your account</a></p></section></x-layout>
