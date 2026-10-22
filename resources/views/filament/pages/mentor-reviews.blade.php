<x-filament-panels::page>
    <div class="mentor-admin-content">
    @include('filament.pages.components.mentor-workspace-tabs', ['active' => $tab])
    <p>Manage mentors in one place. Review submitted profiles, invite a mentor to join, create an account for a mentor, or maintain profile categories.</p>
    <p>Invitations let mentors start onboarding themselves. Create mentor saves an invited account and optional profile details for activation. Neither action gives public-display consent.</p>
    <section aria-labelledby="workspace-list-heading">
        <h2 id="workspace-list-heading">{{ $tab === 'waiting' ? 'Waiting for review' : 'All mentors' }}</h2>
        @if($tab === 'waiting')
            <p>Record the result of external vetting after reviewing the complete profile. Review the current version before making a decision.</p>
        @else
            <p>Filter each status separately. Approval and public-display consent are independent. Public display still requires an active verified account, a complete approved profile, current consent and no administrator restriction.</p>
            <form method="get" action="{{ \App\Filament\Pages\MentorReviews::getUrl() }}" class="mentor-workspace-filters">
                <input type="hidden" name="tab" value="all">
                @foreach($filterOptions as $axis => $options)
                    <div>
                        <label for="mentor-filter-{{ $axis }}">{{ ['approval' => 'Approval', 'consent' => 'Public-display consent', 'visibility' => 'Administrator visibility restriction', 'joining' => 'Joining path', 'lifecycle' => 'Invitation / activation', 'transport' => 'Latest mentor email attempt'][$axis] }}</label>
                        <select id="mentor-filter-{{ $axis }}" name="filters[{{ $axis }}]">
                            <option value="">Any</option>
                            @foreach($options as $value => $label)
                                <option value="{{ $value }}" @selected(($filters[$axis] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
                <x-filament::button type="submit">Apply filters</x-filament::button>
                <a href="{{ \App\Filament\Pages\MentorReviews::getUrl(['tab' => 'all']) }}">Clear filters</a>
            </form>
        @endif
        @if($profiles->isEmpty())
            @if($page > 1)
                <p>No mentors on this page.</p>
                <a href="{{ \App\Filament\Pages\MentorReviews::getUrl(['tab' => $tab, 'filters' => $filters]) }}">Return to the first page</a>
            @elseif($tab === 'waiting')
                <p>No profiles await review.</p>
                <p>New submissions appear here when ready. Check All mentors for drafts or profiles that need changes.</p>
            @elseif($filters)
                <p>No mentors match these filters.</p>
                <p>Clear filters to see all mentor profiles.</p>
            @else
                <p>No mentor profiles yet.</p>
                <p>Use Invitations to invite a mentor, or Create mentor to prepare an account for activation.</p>
            @endif
        @else
            <p>{{ $profiles->total() }} {{ $profiles->total() === 1 ? 'mentor' : 'mentors' }}{{ $tab === 'waiting' ? ' waiting for review' : ' matching this view' }}.</p>
            <ul>
                @foreach($profiles as $profile)
                    <li wire:key="workspace-mentor-{{ $profile->id }}">
                        <h3>{{ $profile->full_name ?: 'Incomplete mentor profile' }}</h3>
                        <p>{{ $profile->organization ?: 'Organization not provided' }}</p>
                        <dl class="mentor-workspace-statuses">
                            @foreach($filterOptions as $axis => $options)
                                <div>
                                    <dt>{{ ['approval' => 'Approval', 'consent' => 'Public-display consent', 'visibility' => 'Administrator restriction', 'joining' => 'Joining path', 'lifecycle' => 'Invitation / activation', 'transport' => 'Latest mentor email attempt'][$axis] }}</dt>
                                    <dd><span class="mentor-status-badge">{{ $options[$profile->$axis ?? 'none'] ?? 'Unknown' }}</span></dd>
                                </div>
                            @endforeach
                        </dl>
                        <p class="mentor-email-explanation">Submitted to mail server does not confirm inbox delivery. Email status does not change approval, consent or link validity.</p>
                        <p>{{ match($profile->approval) {
                            'pending' => 'Next: review the complete profile and record a decision.',
                            'changes_requested' => 'Next: the mentor updates and saves their profile for another review.',
                            'rejected' => 'Next: review the rejection before explicitly reopening review, if appropriate.',
                            'approved' => 'Approval is recorded. The mentor controls public-display consent separately.',
                            default => 'Next: the mentor completes their profile, verifies their account email and gives consent before submitting for review.',
                        } }}</p>
                        @if($profile->visibility === 'hidden')<p>Public display is blocked by an administrator. Review the restriction before choosing Show profile.</p>@endif
                        @if(in_array($profile->lifecycle, ['awaiting_activation', 'awaiting_acceptance', 'expired', 'cancelled']))
                            <p>Next: check {{ $profile->joining === 'admin_created' ? 'Create mentor for activation' : 'Invitations for link' }} status and available resend actions.</p>
                        @endif
                        <x-filament::button tag="a" color="gray" :href="\App\Filament\Pages\MentorReview::getUrl(['profile' => $profile->id, 'tab' => $tab, 'filters' => $filters, 'page' => $page])">Review profile</x-filament::button>
                    </li>
                @endforeach
            </ul>
            {{ $profiles->links() }}
        @endif
    </section>
    </div>
</x-filament-panels::page>
