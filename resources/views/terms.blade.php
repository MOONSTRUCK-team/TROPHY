<x-layout title="Terms of Service — TROPHY">
    <article class="account-panel legal-notice" aria-labelledby="terms-heading">
        <p class="eyebrow">USING TROPHY</p>
        <h1 id="terms-heading">Terms of Service</h1>
        <p>Last updated: {{ config('legal.updated') }}</p>
        @include('legal.terms-content')
        <p>Read the <a href="{{ route('privacy') }}">Privacy Policy</a>.</p>
    </article>
</x-layout>
