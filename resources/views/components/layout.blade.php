<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Connect with experienced mentors and discover opportunities for your next step with TROPHY.">
    <title>{{ $title ?? 'TROPHY — Mentors and opportunities' }}</title>
    <link rel="icon" type="image/png" sizes="500x500" href="{{ asset('favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <livewire:public-navigation />
    <main id="main" class="page-shell" tabindex="-1">{{ $slot }}</main>
    <footer class="site-footer">
        <x-project-contact />
        <div class="footer-inner"><a class="footer-brand" href="{{ route('home') }}" aria-label="TROPHY home"><img class="brand-logo" src="{{ asset('images/trophy-logo.svg') }}" alt="TROPHY" width="190" height="109" loading="lazy"></a><p>Connecting people. Opening possibilities.</p><nav class="footer-links" aria-label="Footer"><a href="{{ route('home') }}">Home</a><a href="{{ route('privacy') }}">Privacy Policy</a><a href="{{ route('terms') }}">Terms of Service</a></nav></div>
        <div class="project-support" aria-label="Project support and funding">
            <div class="project-support-logos">
                <img class="project-support-climate" src="{{ asset('images/partners/climate-kic.png') }}" alt="Climate KIC" width="3770" height="1380" loading="lazy">
                <img class="project-support-eu" src="{{ asset('images/partners/funded-by-eu.jpg') }}" alt="Funded by the European Union" width="1100" height="231" loading="lazy">
                <img class="project-support-hei" src="{{ asset('images/partners/eit-higher-education.svg') }}" alt="Part of EIT Higher Education Initiative" width="1080" height="1080" loading="lazy">
            </div>
        </div>
    </footer>
    @livewireScripts
</body>
</html>
