<x-layout :title="$title . ' — TROPHY'">
    <section class="preview-panel">
        <p class="eyebrow">Coming soon</p>
        <h1>{{ $title }}</h1>
        <p>{{ $description }}</p>
        <a class="button" href="{{ route('home') }}">Back to home <span aria-hidden="true">↗</span></a>
    </section>
</x-layout>
