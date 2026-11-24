<x-mail-layout title="Reset your password" :message="$message ?? null">
    <p>Hello,</p>
    <p>We received a request to reset the password for your TROPHY account.</p>
    <x-mail-action :url="$resetUrl">Reset your password</x-mail-action>
    <p>This private link can be used once and expires in 60 minutes. After you reset your password, you will be signed out of your other sessions.</p>
    <p>If you did not request a password reset, you can ignore this message. Your password will remain unchanged.</p>
</x-mail-layout>
