<x-layout title="Terms of Service — TROPHY">
    <article class="account-panel legal-notice" aria-labelledby="terms-heading">
        <p class="eyebrow">USING TROPHY</p>
        <h1 id="terms-heading">Terms of Service</h1>
        <p>Last updated: {{ config('legal.updated') }} · Version: {{ config('legal.version') }}</p>
        <aside class="legal-draft" aria-label="Draft status">
            <p><strong>Draft for review.</strong> Bracketed details require confirmation before these terms are finalised.</p>
        </aside>
        @include('legal.terms-content')
        <p>Read the <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>
    </article>
</x-layout>
