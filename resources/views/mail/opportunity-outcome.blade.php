<x-mail-layout :title="$outcome === 'approved' ? 'Your opportunity has been approved' : 'Your opportunity review decision'" :message="$message ?? null">
    <p>Hello,</p>
    @if($outcome === 'approved')
        <p>Your opportunity “{{ $opportunityTitle }}” has been approved and published on TROPHY.</p>
    @else
        <p>Your opportunity “{{ $opportunityTitle }}” has not been approved for publication.</p>
    @endif
    @if($mentorMessage)<p><strong>Administrator message:</strong><br>{{ $mentorMessage }}</p>@endif
    <x-mail-action :url="route('account.opportunities')">View your opportunities</x-mail-action>
    <p>Sign in to TROPHY to view the review decision and the current status of your submission.</p>
</x-mail-layout>
