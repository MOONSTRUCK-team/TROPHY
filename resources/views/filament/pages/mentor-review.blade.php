<x-filament-panels::page>
    <div class="mentor-admin-content mentor-review-content">
        <a class="review-back-link" href="{{ $returnUrl }}">Back to mentors</a>
        @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
        <x-form-feedback :field-ids="['mentorMessage' => 'review-mentor-message', 'internalNote' => 'internal-review-note']" />
        @if($reviewedProfile)
            <section class="review-overview" aria-labelledby="review-detail-heading">
                <h2 id="review-detail-heading">Review {{ $reviewedProfile['fields']['full_name']['value'] }}</h2>
                <p class="review-version">Profile version {{ $reviewedVersion }} · Review cycle {{ $reviewedProfile['review_cycle'] }} · Updated {{ $reviewedProfile['updated_at'] }}</p>
                <dl class="review-status-grid">
                    <div><dt>Review status</dt><dd><span class="review-state" data-state="{{ $reviewedProfile['status'] }}">{{ ucwords(str_replace('_', ' ', $reviewedProfile['status'])) }}</span></dd></div>
                    <div><dt>Public-display consent</dt><dd><span class="review-state" data-state="{{ $reviewedProfile['consent'] ? 'approved' : 'missing' }}">{{ $reviewedProfile['consent'] ? 'Recorded' : 'Not currently recorded' }}</span></dd></div>
                    <div><dt>Administrator restriction</dt><dd><span class="review-state" data-state="{{ $reviewedProfile['hidden'] ? 'rejected' : 'neutral' }}">{{ $reviewedProfile['hidden'] ? 'Hidden' : 'None' }}</span></dd></div>
                </dl>
                <p class="review-context">Approval, public-display consent and administrator visibility restrictions remain separate.</p>
                @if($reviewedProfile['hidden'])<div class="review-notice"><strong>Hidden profile</strong><p>Reason: {{ $reviewedProfile['hide_reason'] }}</p></div>@endif
                @if($reviewedProfile['review_message'])<div class="review-notice"><strong>Latest message to mentor</strong><p>{{ $reviewedProfile['review_message'] }}</p></div>@endif
            </section>
            <nav class="review-section-links" aria-label="Review sections">
                <a href="#review-professional">Professional details</a><a href="#review-expertise">Expertise and support</a><a href="#review-private">Private contact</a><a href="#review-decision">Decision</a><a href="#review-history">History</a>
            </nav>
            <div class="review-readiness {{ $reviewedProfile['missing'] ? 'review-readiness-incomplete' : '' }}">
                @if($reviewedProfile['missing'])
                    <strong>This profile is incomplete.</strong>
                    <p>Approval requires all required fields and active categories.</p>
                    <ul>@foreach($reviewedProfile['missing'] as $field)<li><a href="#review-field-{{ $field }}">{{ $reviewedProfile['fields'][$field]['label'] }}</a></li>@endforeach</ul>
                @else
                    <strong>This profile is complete.</strong>
                @endif
            </div>
            <div class="review-layout">
                <div class="review-profile-panels">
                    @foreach([
                        'professional' => ['Professional details', ['full_name', 'organization', 'job_title', 'availability', 'biography']],
                        'expertise' => ['Expertise and support', ['expertise_areas', 'industry_domains', 'support_types']],
                        'private' => ['Private contact', ['contact_email', 'contact_phone']],
                    ] as $group => [$heading, $keys])
                        <section id="review-{{ $group }}" class="review-panel {{ $group === 'private' ? 'review-private-panel' : '' }}" aria-labelledby="review-{{ $group }}-heading">
                            <h2 id="review-{{ $group }}-heading">{{ $heading }}</h2>
                            @if($group === 'private')<p class="review-panel-hint">Private information. These contact details are not displayed in the public directory.</p>@endif
                            <dl class="review-fields {{ $group === 'expertise' ? 'review-fields-stacked' : '' }}">
                                @foreach($keys as $key)
                                    @php($field = $reviewedProfile['fields'][$key])
                                    <div class="{{ $key === 'biography' ? 'review-field-wide' : '' }}">
                                        <dt id="review-field-{{ $key }}">{{ $field['label'] }}@if(in_array($key, ['contact_email', 'contact_phone'])) — Private @endif</dt>
                                        <dd>
                                            @if(is_array($field['value']))
                                                @if($field['value'])<ul class="review-taxonomy-values">@foreach($field['value'] as $value)<li>{{ $value }}</li>@endforeach</ul>@else No categories selected. @endif
                                            @else
                                                <span @if($key === 'biography') class="review-biography" @endif>{{ $field['value'] ?? 'Not provided' }}</span>
                                            @endif
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                    @endforeach
                </div>
                <section id="review-decision" class="review-panel review-decision-panel" aria-labelledby="review-decision-heading">
                    <h2 id="review-decision-heading">Review decision</h2>
                    <p class="review-panel-hint">Review this saved profile version before recording a decision.</p>
            @error('profile')
                <p role="alert">{{ $message }}</p>
                <x-filament::button color="gray" wire:click="reviewProfile({{ $reviewedProfileId }})" wire:loading.attr="disabled">Reload profile</x-filament::button>
            @enderror
                <div aria-busy="false" wire:loading.attr="aria-busy" wire:target="approve,requestChanges,reject,reopen,hide,show" class="account-form review-decision-form">
                    <label for="review-mentor-message">Message to mentor <x-required-mark /></label>
                    <textarea id="review-mentor-message" wire:model="mentorMessage" maxlength="2000" aria-describedby="review-mentor-message-help{{ $errors->has('mentorMessage') ? ' review-mentor-message-error' : '' }}" @if($errors->has('mentorMessage')) aria-invalid="true" @endif></textarea>
                    <p id="review-mentor-message-help">Required for Request changes and Hide profile; optional for Reject. The mentor can read this message. Internal notes remain separate.</p>
                    @error('mentorMessage')<p id="review-mentor-message-error" role="alert">{{ $message }}</p>@enderror
                    <label for="internal-review-note">Internal note (administrators only)</label>
                    <textarea id="internal-review-note" wire:model="internalNote" maxlength="1000" @if($errors->has('internalNote')) aria-invalid="true" aria-describedby="internal-review-note-error" @endif></textarea>
                    @error('internalNote')<p id="internal-review-note-error" role="alert">{{ $message }}</p>@enderror
                <div class="review-decision-actions">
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
                </div>
                <div class="review-visibility-actions">
                    <h3>Public visibility</h3>
                @if($reviewedProfile['hidden'])
                    <p>Show profile removes only the administrator restriction. Approval, completeness, current consent and account requirements still apply.</p>
                    <x-filament::button type="button" color="gray" wire:click="show" wire:loading.attr="disabled" wire:target="approve,requestChanges,reject,reopen,hide,show" :disabled="$errors->has('profile')">
                        <span wire:loading.remove wire:target="show">Show profile</span><span wire:loading wire:target="show">Removing restriction…</span>
                    </x-filament::button>
                @else
                    <x-filament::button type="button" color="gray" wire:click="confirmHide" wire:loading.attr="disabled" :disabled="$errors->has('profile')">Hide profile</x-filament::button>
                @endif
                </div>
                @if($confirmingAction === 'reject')
                    <div class="review-confirmation" role="group" aria-labelledby="confirm-rejection-heading">
                        <p id="confirm-rejection-heading">Reject profile for {{ $reviewedProfile['fields']['full_name']['value'] }}? The mentor cannot resubmit until an administrator reopens review.</p>
                        <x-filament::button type="button" color="danger" wire:click="reject" wire:loading.attr="disabled" :disabled="$errors->has('profile')"><span wire:loading.remove wire:target="reject">Confirm rejection</span><span wire:loading wire:target="reject">Recording decision…</span></x-filament::button>
                        <x-filament::button type="button" color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                    </div>
                @elseif($confirmingAction === 'hide')
                    <div class="review-confirmation" role="group" aria-labelledby="confirm-hide-heading">
                        <p id="confirm-hide-heading">Hide profile for {{ $reviewedProfile['fields']['full_name']['value'] }}? The mentor will see your explanation. Public display stays blocked until an administrator removes this restriction.</p>
                        <x-filament::button type="button" color="danger" wire:click="hide" wire:loading.attr="disabled" :disabled="$errors->has('profile')"><span wire:loading.remove wire:target="hide">Confirm hide</span><span wire:loading wire:target="hide">Hiding profile…</span></x-filament::button>
                        <x-filament::button type="button" color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                    </div>
                @endif
                </div>
                </section>
            </div>
            <section id="review-history" class="review-panel review-history-panel" aria-labelledby="review-history-heading">
            <h2 id="review-history-heading">Decision history</h2>
            @if(!$reviewedProfile['history'])
                <p>No decisions recorded.</p>
            @else
                <ol class="review-history-list">
                    @foreach($reviewedProfile['history'] as $entry)
                        <li>
                            <p class="review-history-meta">{{ str_replace('_', ' ', $entry['action']) }} — Administrator {{ $entry['actor_id'] }} · {{ $entry['created_at'] }} · Reviewed version {{ $entry['reviewed_content_version'] }}</p>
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
