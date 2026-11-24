<x-mail-layout title="You are invited to join TROPHY as a mentor" :message="$message ?? null">
    <p>Hello {{ $mentorName }},</p>
    <p>You have been invited to join TROPHY as a mentor using {{ $recipientEmail }}.</p>
    <x-mail-action :url="$invitationUrl">View your mentor invitation</x-mail-action>
    <p>This single-use invitation is valid for 14 days and expires on {{ $expiresAt }}. If you receive a new invitation email, use the newest link; earlier links will no longer work.</p>
    <p>If you already have a mentor account with this email address, sign in with your existing password. Otherwise, you will be asked to create a password when accepting the invitation.</p>
    <p>Your profile will only be displayed publicly once it is complete, approved and you have given your consent.</p>
    <p>If you were not expecting this invitation, you can ignore this message or contact us below.</p>
</x-mail-layout>
