<x-mail-layout title="A mentor profile is ready for review" :message="$message ?? null">
    <p>Hello,</p>
    <p>{{ $mentorName }} has submitted a mentor profile for review.</p>
    <x-mail-action :url="$reviewUrl">Review mentor profile</x-mail-action>
    <p>Sign in to the administrator panel and review the latest saved profile before recording your decision.</p>
    <p>The profile remains private while awaiting review.</p>
</x-mail-layout>
