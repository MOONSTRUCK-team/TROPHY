<!doctype html>
<html lang="en"><body>
@switch($event)
@case('new_request')
<h1>New mentorship request</h1>
<p>{{ $requesterName }} requested {{ $supportType }}.</p>
<p style="white-space: pre-wrap">{{ $originalMessage }}</p>
@break
@case('accepted')
<h1>Mentorship request accepted</h1>
<p>Your counterpart's current contact details:</p>
<p>{{ $contactCard['name'] }}<br>{{ $contactCard['contact_email'] }}
@if($contactCard['contact_phone'])<br>{{ $contactCard['contact_phone'] }}@endif</p>
@break
@case('declined')
<h1>Mentorship request declined</h1>
<p>View your request on TROPHY for details.</p>
@break
@case('reminder')
<h1>Unanswered mentorship request</h1>
<p>{{ $requesterName }} is waiting for your response. This request expires at {{ $expiry }}.</p>
@break
@case('expired')
<h1>Mentorship request expired</h1>
<p>This unanswered request has expired. You can view its history on TROPHY.</p>
@break
@endswitch
<p><a href="{{ $requestUrl }}">View request</a></p>
<p>Sign in to TROPHY to view the request. Replies and decisions happen on the platform.</p>
</body></html>
