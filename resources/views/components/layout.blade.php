<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Connect with experienced mentors and discover opportunities for your next step with TROPHY.">
    <title>{{ $title ?? 'TROPHY — Mentors and opportunities' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <livewire:public-navigation />
    <main id="main" class="page-shell" tabindex="-1">{{ $slot }}</main>
    <footer class="site-footer"><div class="footer-inner"><span class="footer-brand">TROPHY</span><p>Connecting people. Opening possibilities.</p><a href="{{ route('home') }}">Home</a></div></footer>
    @livewireScripts
</body>
</html>
