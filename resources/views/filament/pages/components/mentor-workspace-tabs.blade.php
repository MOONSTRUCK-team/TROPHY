<nav aria-label="Mentor workspace" class="mentor-workspace-tabs">
    @foreach([
        'waiting' => ['Waiting for review', \App\Filament\Pages\MentorReviews::getUrl()],
        'all' => ['All mentors', \App\Filament\Pages\MentorReviews::getUrl(['tab' => 'all'])],
        'invitations' => ['Invitations', \App\Filament\Pages\MentorInvitations::getUrl()],
        'create' => ['Create mentor', \App\Filament\Pages\CreateMentor::getUrl()],
        'categories' => ['Categories', \App\Filament\Pages\MentorTaxonomies::getUrl()],
    ] as $key => [$label, $url])
        <a href="{{ $url }}" @if($active === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
