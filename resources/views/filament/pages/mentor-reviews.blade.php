<x-filament-panels::page>
    <div class="mentor-admin-content">
    @include('filament.pages.components.mentor-workspace-tabs', ['active' => $tab])
    <section aria-labelledby="workspace-list-heading">
        <h2 id="workspace-list-heading">{{ $tab === 'waiting' ? 'Waiting for review' : 'All mentors' }}</h2>
        @if($tab === 'waiting')
            <p>Record the result of external vetting after reviewing the complete profile. Review the current version before making a decision.</p>
            <div class="mentor-browser-content">
        @else
            <p>Filter each status separately. Approval and public-display consent are independent. Public display still requires an active verified account, a complete approved profile, current consent and no administrator restriction.</p>
            <div class="mentor-browser-content">
            @if($profiles->isEmpty())<span id="mentor-results" class="mentor-results-anchor" aria-hidden="true"></span>@endif
            <form id="mentor-filters" method="get" action="{{ \App\Filament\Pages\MentorReviews::getUrl() }}#mentor-results" class="mentor-workspace-filters">
                <input type="hidden" name="tab" value="all">
                @foreach($filterOptions as $axis => $options)
                    <x-dropdown :id="'mentor-filter-'.$axis" :name="'filters['.$axis.']'"
                        :label="['approval' => 'Approval', 'consent' => 'Public-display consent', 'visibility' => 'Administrator visibility restriction', 'joining' => 'Joining path', 'lifecycle' => 'Invitation / activation', 'transport' => 'Latest mentor email attempt'][$axis]"
                        :options="collect(['' => 'Any'] + $options)->map(fn ($label, $value) => ['id' => $value, 'name' => $label])->values()->all()"
                        :selected="$filters[$axis] ?? ''" />
                @endforeach
                <x-filament::button type="submit">Apply filters</x-filament::button>
                <a href="{{ \App\Filament\Pages\MentorReviews::getUrl(['tab' => 'all']) }}#mentor-results">Clear filters</a>
            </form>
        @endif
        @if($profiles->isEmpty() && $tab === 'waiting')<span id="mentor-results" class="mentor-results-anchor" aria-hidden="true"></span>@endif
        <section @unless($profiles->isEmpty()) id="mentor-results" @endunless class="mentor-results {{ $profiles->isEmpty() ? 'mentor-results-empty' : '' }}" aria-label="Mentor review results">
        @if($profiles->isEmpty())
            @if($page > 1)
                <p>No mentors on this page.</p>
                <a href="{{ \App\Filament\Pages\MentorReviews::getUrl(['tab' => $tab, 'filters' => $filters]) }}#mentor-results">Return to the first page</a>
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
            <ul class="mentor-workspace-list">
                @foreach($profiles as $profile)
                    <li class="mentor-clickable-card" wire:key="workspace-mentor-{{ $profile->id }}">
                        <a class="mentor-card-link mentor-workspace-card-link" aria-label="Review profile for {{ $profile->full_name ?: 'Incomplete mentor profile' }}" href="{{ \App\Filament\Pages\MentorReview::getUrl(['profile' => $profile->id, 'tab' => $tab, 'filters' => $filters, 'page' => $page]) }}">
                        <div class="mentor-workspace-card-header">
                            <div>
                                <h3>{{ $profile->full_name ?: 'Incomplete mentor profile' }}</h3>
                                @if($profile->organization)<p>{{ $profile->organization }}</p>@endif
                            </div>
                            <span class="mentor-card-action">Review profile</span>
                        </div>
                        <dl class="mentor-workspace-statuses">
                            @foreach($filterOptions as $axis => $options)
                                <div>
                                    <dt>{{ ['approval' => 'Approval', 'consent' => 'Consent', 'visibility' => 'Visibility', 'joining' => 'Joining path', 'lifecycle' => 'Link', 'transport' => 'Email'][$axis] }}</dt>
                                    <dd><span class="mentor-status-badge">{{ $options[$profile->$axis ?? 'none'] ?? 'Unknown' }}</span></dd>
                                </div>
                            @endforeach
                        </dl>
                        </a>
                    </li>
                @endforeach
            </ul>
            {{ $profiles->onEachSide(1)->links('components.pagination', ['label' => 'Mentor review pages']) }}
        @endif
        </section>
        </div>
    </section>
    </div>
</x-filament-panels::page>
