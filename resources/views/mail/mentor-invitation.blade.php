<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>Your TROPHY mentor invitation</title></head>
<body>
    <h1>Your TROPHY mentor invitation</h1>
    <p>Hello {{ $mentorName }}.</p>
    <p>You have been invited to join TROPHY as a mentor using the fixed email {{ $recipientEmail }}.</p>
    <p>This single-use invitation is valid for 14 days from issue and expires {{ $expiresAt }}. Use the newest invitation email: previous links stop working when an invitation is regenerated.</p>
    <p><a href="{{ $invitationUrl }}">View your private mentor invitation</a></p>
    <p>Existing mentors sign in with their current account. New mentors choose a password when accepting. Public display still requires a complete profile and your separate public-display consent.</p>
    <p>TROPHY</p>
</body>
</html>
