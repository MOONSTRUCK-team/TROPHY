<x-layout title="Privacy Policy — TROPHY">
    <article class="account-panel legal-notice" aria-labelledby="privacy-heading">
        <p class="eyebrow">YOUR INFORMATION</p>
        <h1 id="privacy-heading">Privacy Policy</h1>
        <p>Last updated: {{ config('legal.updated') }}</p>
        @include('legal.privacy-content')
        <p>Read the <a href="{{ route('terms') }}">Terms of Service</a>.</p>
    </article>
</x-layout>
