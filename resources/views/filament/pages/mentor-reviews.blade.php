<x-filament-panels::page>
    <div class="mentor-admin-content">
    @include('filament.pages.components.mentor-workspace-tabs', ['active' => $tab])
    <p>Manage mentors in one place. Review submitted profiles, invite a mentor to join, create an account for a mentor, or maintain profile categories.</p>
    <p>Invitations let mentors start onboarding themselves. Create mentor saves an invited account and optional profile details for activation. Neither action gives public-display consent.</p>
    @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
    <x-form-feedback :field-ids="['mentorMessage' => 'review-mentor-message', 'internalNote' => 'internal-review-note']" />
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
                        <x-filament::button color="gray" wire:click="reviewProfile({{ $profile->id }})" wire:loading.attr="disabled" wire:target="reviewProfile">Review profile</x-filament::button>
                    </li>
                @endforeach
            </ul>
            {{ $profiles->links() }}
        @endif
    </section>
    @if($reviewedProfile)
        <section aria-labelledby="review-detail-heading" class="assistance-form assistance-output">
            <h2 id="review-detail-heading">Review {{ $reviewedProfile['fields']['full_name']['value'] }}</h2>
            <p>Profile version {{ $reviewedVersion }} · Review cycle {{ $reviewedProfile['review_cycle'] }} · Updated {{ $reviewedProfile['updated_at'] }}</p>
            <p>Review status: {{ str_replace('_', ' ', $reviewedProfile['status']) }}.</p>
            <p>Public-display consent: {{ $reviewedProfile['consent'] ? 'recorded' : 'not currently recorded' }}.</p>
            <p>Administrator restriction: {{ $reviewedProfile['hidden'] ? 'Hidden' : 'None' }}.</p>
            @if($reviewedProfile['hidden'])<p>Reason: {{ $reviewedProfile['hide_reason'] }}</p>@endif
            @if($reviewedProfile['review_message'])<p>Message to mentor: {{ $reviewedProfile['review_message'] }}</p>@endif
            @if($reviewedProfile['missing'])
                <p>This profile is incomplete. Approval requires all required fields and active categories.</p>
                <ul>@foreach($reviewedProfile['missing'] as $field)<li>{{ $reviewedProfile['fields'][$field]['label'] }}</li>@endforeach</ul>
            @else
                <p>This profile is complete.</p>
            @endif
            <dl>
                @foreach($reviewedProfile['fields'] as $key => $field)
                    <dt>{{ $field['label'] }}@if(in_array($key, ['contact_email', 'contact_phone'])) — Private @endif</dt>
                    <dd>
                        @if(is_array($field['value']))
                            @if($field['value'])<ul>@foreach($field['value'] as $value)<li>{{ $value }}</li>@endforeach</ul>@else No categories selected. @endif
                        @else
                            {{ $field['value'] ?? 'Not provided' }}
                        @endif
                    </dd>
                @endforeach
            </dl>
            @error('profile')
                <p role="alert">{{ $message }}</p>
                <x-filament::button color="gray" wire:click="reviewProfile({{ $reviewedProfileId }})" wire:loading.attr="disabled">Reload profile</x-filament::button>
            @enderror
                <div aria-busy="false" wire:loading.attr="aria-busy" wire:target="approve,requestChanges,reject,reopen,hide,show" class="account-form">
                    <label for="review-mentor-message">Message to mentor</label>
                    <textarea id="review-mentor-message" wire:model="mentorMessage" maxlength="2000" aria-describedby="review-mentor-message-help{{ $errors->has('mentorMessage') ? ' review-mentor-message-error' : '' }}" @if($errors->has('mentorMessage')) aria-invalid="true" @endif></textarea>
                    <p id="review-mentor-message-help">Required for Request changes and Hide profile; optional for Reject. The mentor can read this message. Internal notes remain separate.</p>
                    @error('mentorMessage')<p id="review-mentor-message-error" role="alert">{{ $message }}</p>@enderror
                    <label for="internal-review-note">Internal note (administrators only)</label>
                    <textarea id="internal-review-note" wire:model="internalNote" maxlength="1000" @if($errors->has('internalNote')) aria-invalid="true" aria-describedby="internal-review-note-error" @endif></textarea>
                    @error('internalNote')<p id="internal-review-note-error" role="alert">{{ $message }}</p>@enderror
                @if($reviewedProfile['status'] === 'pending')
                    <x-filament::button type="button" wire:click="approve" wire:loading.attr="disabled" wire:target="approve,requestChanges,reject,reopen,hide,show" :disabled="(bool) $reviewedProfile['missing'] || !$reviewedProfile['consent'] || $reviewedProfile['hidden'] || $errors->has('profile')">
                        <span wire:loading.remove wire:target="approve">Approve</span>
                        <span wire:loading wire:target="approve">Recording decision…</span>
                    </x-filament::button>
                    <x-filament::button type="button" color="gray" wire:click="requestChanges" wire:loading.attr="disabled" wire:target="approve,requestChanges,reject,reopen,hide,show" :disabled="$errors->has('profile')">
                        <span wire:loading.remove wire:target="requestChanges">Request changes</span><span wire:loading wire:target="requestChanges">Recording decision…</span>
                    </x-filament::button>
                    <x-filament::button type="button" color="danger" wire:click="confirmRejection" wire:loading.attr="disabled" :disabled="$errors->has('profile')">Reject</x-filament::button>
                @elseif($reviewedProfile['status'] === 'rejected')
                    <p>Reopen review permits a later eligible Save profile. It does not approve or publish this profile.</p>
                    <x-filament::button type="button" color="gray" wire:click="reopen" wire:loading.attr="disabled" wire:target="approve,requestChanges,reject,reopen,hide,show" :disabled="$errors->has('profile')">
                        <span wire:loading.remove wire:target="reopen">Reopen review</span><span wire:loading wire:target="reopen">Reopening review…</span>
                    </x-filament::button>
                @endif
                @if($reviewedProfile['hidden'])
                    <p>Show profile removes only the administrator restriction. Approval, completeness, current consent and account requirements still apply.</p>
                    <x-filament::button type="button" color="gray" wire:click="show" wire:loading.attr="disabled" wire:target="approve,requestChanges,reject,reopen,hide,show" :disabled="$errors->has('profile')">
                        <span wire:loading.remove wire:target="show">Show profile</span><span wire:loading wire:target="show">Removing restriction…</span>
                    </x-filament::button>
                @else
                    <x-filament::button type="button" color="gray" wire:click="confirmHide" wire:loading.attr="disabled" :disabled="$errors->has('profile')">Hide profile</x-filament::button>
                @endif
                @if($confirmingAction === 'reject')
                    <div role="group" aria-labelledby="confirm-rejection-heading">
                        <p id="confirm-rejection-heading">Reject profile for {{ $reviewedProfile['fields']['full_name']['value'] }}? The mentor cannot resubmit until an administrator reopens review.</p>
                        <x-filament::button type="button" color="danger" wire:click="reject" wire:loading.attr="disabled" :disabled="$errors->has('profile')"><span wire:loading.remove wire:target="reject">Confirm rejection</span><span wire:loading wire:target="reject">Recording decision…</span></x-filament::button>
                        <x-filament::button type="button" color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                    </div>
                @elseif($confirmingAction === 'hide')
                    <div role="group" aria-labelledby="confirm-hide-heading">
                        <p id="confirm-hide-heading">Hide profile for {{ $reviewedProfile['fields']['full_name']['value'] }}? The mentor will see your explanation. Public display stays blocked until an administrator removes this restriction.</p>
                        <x-filament::button type="button" color="danger" wire:click="hide" wire:loading.attr="disabled" :disabled="$errors->has('profile')"><span wire:loading.remove wire:target="hide">Confirm hide</span><span wire:loading wire:target="hide">Hiding profile…</span></x-filament::button>
                        <x-filament::button type="button" color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                    </div>
                @endif
                </div>
            <h2>Decision history</h2>
            @if(!$reviewedProfile['history'])
                <p>No decisions recorded.</p>
            @else
                <ol>
                    @foreach($reviewedProfile['history'] as $entry)
                        <li>
                            <p>{{ str_replace('_', ' ', $entry['action']) }} — Administrator {{ $entry['actor_id'] }} · {{ $entry['created_at'] }} · Reviewed version {{ $entry['reviewed_content_version'] }}</p>
                            @if($entry['note'])<p>Internal note (administrators only): {{ $entry['note'] }}</p>@endif
                            @if($entry['mentor_message'])<p>Message to mentor: {{ $entry['mentor_message'] }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif
    </div>
</x-filament-panels::page>
