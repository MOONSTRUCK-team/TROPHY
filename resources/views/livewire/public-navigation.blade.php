<header class="site-header" x-on:keydown.escape.window="$wire.close(); $refs.menuButton?.focus()">
    <div class="header-inner">
        <a class="wordmark" href="{{ route('home') }}" aria-label="TROPHY home"><span class="brand-mark" aria-hidden="true">t</span>TROPHY<span class="brand-caption">CONNECT & GROW</span></a>
        <nav class="desktop-nav" aria-label="Main navigation">
            @foreach (['home' => 'Home', 'mentors' => 'Mentors', 'opportunities' => 'Opportunities'] as $route => $label)
                <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <div class="desktop-account"><a href="{{ route('login') }}">Log in</a><a class="button button-small" href="{{ route('register') }}">Join the community <span aria-hidden="true">↗</span></a></div>
        <button x-ref="menuButton" class="menu-toggle" type="button" wire:click="toggle" aria-label="Toggle navigation" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="mobile-navigation">{{ $open ? 'Close' : 'Menu' }} <span aria-hidden="true">{{ $open ? '×' : '☰' }}</span></button>
    </div>
    <nav id="mobile-navigation" class="mobile-nav" aria-label="Mobile navigation" @if(!$open) hidden @endif>
        @foreach (['home' => 'Home', 'mentors' => 'Mentors', 'opportunities' => 'Opportunities', 'login' => 'Log in', 'register' => 'Register'] as $route => $label)
            <a href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
</header>
