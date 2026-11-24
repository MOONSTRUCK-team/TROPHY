<x-mail-layout title="Confirm your email address" :message="$message ?? null">
    <p>Hello,</p>
    <p>Welcome to TROPHY. Please confirm your email address to complete your account setup and use the platform.</p>
    <x-mail-action :url="$verificationUrl">Confirm your email</x-mail-action>
    <p>This link expires in 60 minutes. If it has expired, sign in to TROPHY and request a new confirmation email.</p>
    <p>If you did not create this account, you can ignore this message.</p>
</x-mail-layout>
