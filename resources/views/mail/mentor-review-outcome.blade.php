<x-mail-layout :title="match ($outcome) { 'approved' => 'Your mentor profile has been approved', 'changes_requested' => 'Please update your mentor profile', default => 'Your mentor profile review decision' }" :message="$message ?? null">
    <p>Hello {{ $mentorName }},</p>
    @switch($outcome)
        @case('approved')
            <p>Your mentor profile has been approved. Thank you for joining the TROPHY mentor community.</p>
            <p>Your profile can be displayed publicly when it is complete, your account is active, you have given your public-display consent and there is no administrator restriction.</p>
            @break
        @case('changes_requested')
            <p>The administrator has requested changes to your mentor profile.</p>
            <p>Read the message below, update your profile and select Save profile. Your completed profile will then return for review.</p>
            @break
        @case('rejected')
            <p>Your mentor profile has not been approved for publication.</p>
            <p>You can still update your private profile. Please contact us if you would like to discuss the decision; an administrator must reopen the review before you can submit it again.</p>
            @break
    @endswitch
    @if($mentorMessage)<p><strong>Administrator message:</strong><br>{{ $mentorMessage }}</p>@endif
    <x-mail-action :url="$profileUrl">View your mentor profile</x-mail-action>
</x-mail-layout>
