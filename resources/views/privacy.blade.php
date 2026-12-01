<x-layout title="Privacy Policy — TROPHY">
    <article class="account-panel legal-notice" aria-labelledby="privacy-heading">
        <p class="eyebrow">YOUR INFORMATION</p>
        <h1 id="privacy-heading">Privacy Policy</h1>
        <p>Last updated: {{ config('legal.updated') }} · Version: {{ config('legal.version') }}</p>
        <aside class="legal-draft" aria-label="Draft status">
            <p><strong>Draft for review.</strong> Bracketed details require confirmation before this policy is finalised.</p>
        </aside>
        @include('legal.privacy-content')
        <p>Read the <a href="{{ route('terms') }}">Terms of Service</a>.</p>
    </article>
</x-layout>
