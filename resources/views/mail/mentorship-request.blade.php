<x-mail-layout :title="match ($event) { 'new_request' => 'New mentorship request', 'accepted' => 'Mentorship request accepted', 'declined' => 'Mentorship request declined', 'reminder' => 'Reminder: a mentorship request needs your response', 'expired' => 'Mentorship request expired' }" :message="$message ?? null">
    <p>Hello,</p>
    @switch($event)
        @case('new_request')
            <p>{{ $requesterName }} has requested your support with {{ $supportType }}.</p>
            <p><strong>Message from the requester:</strong></p>
            <p style="white-space:pre-wrap;">{{ $originalMessage }}</p>
            <p>Please review the request on TROPHY and accept or decline it before {{ $expiry }}.</p>
            @break
        @case('accepted')
            <p>Your mentorship request has been accepted. You can now contact each other to arrange the next steps.</p>
            <p><strong>Your counterpart's current contact details:</strong></p>
            <p>{{ $contactCard['name'] }}<br>{{ $contactCard['contact_email'] }}@if($contactCard['contact_phone'])<br>{{ $contactCard['contact_phone'] }}@endif</p>
            @break
        @case('declined')
            <p>Your mentorship request has been declined.</p>
            <p>Sign in to TROPHY to view the request and any explanation provided. You can explore other mentors to find suitable support.</p>
            @break
        @case('reminder')
            <p>{{ $requesterName }} is waiting for your response to a mentorship request.</p>
            <p>Please accept or decline the request on TROPHY before {{ $expiry }}. If no decision is made by then, the request will expire automatically.</p>
            @break
        @case('expired')
            <p>This mentorship request has expired because it did not receive a response within the available time.</p>
            <p>You can view its history on TROPHY.</p>
            @break
    @endswitch
    <x-mail-action :url="$requestUrl">View request</x-mail-action>
    <p>Sign in to TROPHY to view the request. Replies and decisions happen on the platform.</p>
</x-mail-layout>
