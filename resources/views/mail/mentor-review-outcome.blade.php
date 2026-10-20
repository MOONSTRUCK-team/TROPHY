<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>Your TROPHY mentor profile</title></head>
<body>
    <p>Hello {{ $mentorName }},</p>
    @switch($outcome)
        @case('approved')
            <p>Your mentor profile has been approved.</p>
            <p>Public display still requires a complete profile, an active account, your public-display consent and no administrator restriction.</p>
            @break
        @case('changes_requested')
            <p>Changes requested for your mentor profile.</p>
            <p>Read the administrator's message, update your profile and select Save profile to return it for review when complete.</p>
            @break
        @case('rejected')
            <p>Your mentor profile was rejected. An administrator must reopen review before you can submit it again. You can still save private updates.</p>
            @break
    @endswitch
    @if($mentorMessage)<p>Message to mentor: {{ $mentorMessage }}</p>@endif
    <p><a href="{{ $profileUrl }}">View your private mentor profile and current status</a></p>
    <p>TROPHY</p>
</body>
</html>
