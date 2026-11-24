<x-mail-layout title="Activate your mentor account" :message="$message ?? null">
    <p>Hello {{ $mentorName }},</p>
    <p>A TROPHY administrator has prepared a private mentor profile for you using {{ $recipientEmail }}.</p>
    <x-mail-action :url="$activationUrl">Activate your mentor account</x-mail-action>
    <p>This single-use activation link is valid for 14 days and expires on {{ $expiresAt }}. If you receive a new activation email, use the newest link; earlier links will no longer work.</p>
    <p>To activate your account, choose your password, then review and complete your profile. Your profile remains private until the publication requirements are met and you have given your consent.</p>
    <p>If you were not expecting this account, you can ignore this message or contact us below.</p>
</x-mail-layout>
