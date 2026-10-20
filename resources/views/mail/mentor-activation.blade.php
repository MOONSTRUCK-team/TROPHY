<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="referrer" content="no-referrer"><title>Activate your TROPHY mentor account</title></head>
<body>
    <h1>Activate your TROPHY mentor account</h1>
    <p>Hello {{ $mentorName }}.</p>
    <p>A TROPHY administrator has created a private mentor draft for the fixed email {{ $recipientEmail }}.</p>
    <p>This single-use activation link is valid for 14 days from issue and expires {{ $expiresAt }}. Use the newest activation email: previous links stop working when an activation is regenerated.</p>
    <p><a href="{{ $activationUrl }}">View your private mentor activation</a></p>
    <p>Your profile remains private. You must choose your own password, review and complete your profile, and give separate public-display consent before publication.</p>
    <p>TROPHY</p>
</body>
</html>
