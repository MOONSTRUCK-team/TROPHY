<x-layout title="Your mentor profile — TROPHY">
    <section class="account-panel">
        <p class="eyebrow">YOUR MENTOR ACCOUNT</p>
        <h1>Mentor profile</h1>
        @if($errors->has('profile'))
            <p><a href="{{ route('account.mentor') }}">Reload profile</a> to review the latest saved information before trying again. Reloading discards your unsaved input.</p>
        @endif
        <x-form-feedback />
        @if($errors->any() && $profile->approval_status === \App\Enums\MentorApprovalStatus::Approved && !$errors->has('consent') && !$errors->has('profile'))
            <p role="alert">Your changes were not saved. Complete the following fields to update an approved profile. Your previously saved profile is unchanged. You can still withdraw public-display consent below.</p>
        @endif
        <p><a class="text-link" href="{{ route('mentorship-requests.incoming') }}">Incoming requests</a> · <a class="text-link" href="{{ route('account.opportunities') }}">My opportunities / propose an opportunity</a></p>
<div class="completion-notice" role="status">
            <strong>Your profile is {{ $missing ? 'incomplete' : 'complete' }}.</strong>
            @if($profile->joining_path === \App\Enums\MentorJoiningPath::SelfRegistration->value
                && in_array($profile->approval_status, [\App\Enums\MentorApprovalStatus::Draft, \App\Enums\MentorApprovalStatus::ChangesRequested])
                && !auth()->user()->hasVerifiedEmail())
                <p><strong>Not submitted for review</strong></p>
                <p>Confirm your login email before your profile can enter Waiting for review. <a href="{{ route('verification.notice') }}">Confirm your email</a> to check delivery or request another confirmation.</p>
                @if(!$missing && $profile->public_consent_at && !$profile->consent_withdrawn_at && !$profile->hidden_at)
                    <p>Your saved profile and consent are ready. Confirming your email will send it for review automatically.</p>
                @endif
            @endif
            <p>{{ $isPublic ? 'Your profile is eligible for public display.' : 'Your profile is private.' }} Review status: {{ str_replace('_', ' ', $profile->approval_status->value) }}.</p>
            @if($profile->hidden_at)
                <p>An administrator has hidden your profile. Reason: {{ $profile->hide_reason }}. Saving or changing consent will not remove this restriction.</p>
            @endif
            @if($profile->approval_status === \App\Enums\MentorApprovalStatus::Pending)
                <p>Pending review — your profile is private. You can keep editing; administrators review your latest saved profile.</p>
            @endif
            @if($profile->approval_status === \App\Enums\MentorApprovalStatus::Approved)
                <p>Approved. Public display is enabled when your profile is complete, your account is active and no administrator restriction applies.</p>
            @endif
            @if($profile->approval_status === \App\Enums\MentorApprovalStatus::ChangesRequested)
                <p>Changes requested. Read the administrator's message, update your profile and select Save profile to return it for review when complete.</p>
            @endif
            @if($profile->approval_status === \App\Enums\MentorApprovalStatus::Rejected)
                <p>Your profile was rejected. An administrator must reopen review before you can submit it again. You can still save private updates.</p>
            @endif
            @if($reviewReopened)
                <p>Review reopened. Complete your profile, confirm your email and give public-display consent, then select Save profile.</p>
            @endif
            @if($profile->review_message && in_array($profile->approval_status, [\App\Enums\MentorApprovalStatus::ChangesRequested, \App\Enums\MentorApprovalStatus::Rejected]))
                <p>Message to mentor: {{ $profile->review_message }}</p>
            @endif
            @if($outcomeAttempt)
                <p>Review email: {{ match($outcomeAttempt->status) {
                    'queued' => 'Queued', 'submitted' => 'Submitted to mail server',
                    'failed' => 'Failed', 'cancelled' => 'Cancelled (obsolete)',
                } }}.</p>
                @if($outcomeAttempt->status === 'submitted')<p>Submission means acceptance by the mail server; it does not confirm inbox receipt.</p>@endif
                @if($outcomeAttempt->status === 'failed')<p>Your saved review decision remains available in this account.</p>@endif
            @endif
            @if($missing)
                <p>Add the following to complete your profile:</p>
                <ul>@foreach($missing as $key)<li><a href="#{{ $key }}">{{ $fields[$key][0] }}</a></li>@endforeach</ul>
            @endif
        </div>
        @if($profile->joining_path === \App\Enums\MentorJoiningPath::Invitation->value)
            <p>Your invitation records the administrator's approval authorization. Save a complete profile with public-display consent to complete this joining path. You can save progress and return later. A rejection or administrator restriction still applies.</p>
        @elseif($profile->joining_path === \App\Enums\MentorJoiningPath::AdminCreated->value)
            <p>An administrator started your private profile. Check the information, complete the required fields, explicitly confirm that you checked it, and give public-display consent before publication. You can save progress and return later. A rejection or administrator restriction still applies.</p>
        @else
            <p>Your profile is sent for review automatically once your saved profile is complete, your email is confirmed and public-display consent is recorded.</p>
        @endif
        <form method="POST" action="{{ route('account.mentor.save') }}" class="account-form"><p class="required-note">* Required to complete your profile for review. You can save incomplete progress; contact email is required to save.</p>
            @csrf
            @method('PUT')
            <input type="hidden" name="content_version" value="{{ $profile->content_version }}">
            <input type="hidden" name="consent_version" value="{{ $profile->consent_version }}">
            @foreach(['Professional details' => ['full_name', 'organization', 'job_title', 'biography'], 'Expertise and support' => ['expertise_areas', 'industry_domains', 'support_types'], 'Private contact details' => ['contact_email', 'contact_phone', 'availability']] as $heading => $keys)
                <h2>{{ $heading }}</h2>
                @if($heading === 'Private contact details')
                    <p>Your contact email and phone stay private. After a mentorship request is accepted, they are shared with that participant while both accounts are active. Your login email stays unchanged.</p>
                @endif
                @foreach($keys as $key)
                    @php([$label, $max] = $fields[$key])
                    @if(in_array($key, ['expertise_areas', 'industry_domains', 'support_types']))
                        <input type="hidden" name="{{ $key }}" value="">
                        <x-dropdown :multiple="true" :completion-required="true" :id="$key" :label="$label.(in_array($key, $missing) ? ' — Missing' : '')"
                            :name="$key" :options="$catalogs[$key]->toArray()" :selected="(array) old($key, $selected[$key])"
                            :hint="!$catalogs[$key]->contains(fn ($choice) => $choice->active) ? 'Categories are being prepared. You can save your progress now.' : null"
                            :error="$errors->first($key) ?: $errors->first($key.'.*')" />
                    @else
                        @if($key !== 'availability')<label for="{{ $key }}">{{ $label }} @if($key !== 'contact_phone')<x-required-mark />@endif @if(in_array($key, $missing))<span>— Missing</span>@endif</label>@endif
                        @if($key === 'availability')
                            <x-dropdown :completion-required="true" :id="$key" :name="$key" :label="$label"
                                :options="collect($availabilityOptions)->map(fn ($option) => ['id' => $option->value, 'name' => $option->label()])->all()"
                                :selected="old($key, $profile->availability->value)" :error="$errors->first($key)" />
                        @elseif($key === 'biography')
                            <textarea id="{{ $key }}" name="{{ $key }}" maxlength="{{ $max }}" @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>{{ old($key, $profile->$key) }}</textarea>
                        @else
                            <input id="{{ $key }}" name="{{ $key }}" type="{{ match($key) { 'contact_email' => 'email', 'contact_phone' => 'tel', default => 'text' } }}" value="{{ old($key, $profile->$key) }}" maxlength="{{ $max }}" @if($key === 'contact_email') required @endif @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>
                        @endif
                        @if($key !== 'availability')@error($key)<p id="{{ $key }}-error" class="field-error">{{ $message }}</p>@enderror@endif
                    @endif
                @endforeach
            @endforeach
            <h2>Public-display consent</h2>
            @if($profile->joining_path === \App\Enums\MentorJoiningPath::AdminCreated->value)
                @if(!$profile->mentor_checked_at)
                    <label class="checkbox-row" for="mentor_checked">
                        <input id="mentor_checked" type="checkbox" name="mentor_checked" value="1" @checked(old('mentor_checked')) @if($errors->has('mentor_checked')) aria-invalid="true" aria-describedby="mentor_checked-error" @endif>
                        <span><x-required-mark /> I have checked the information in my mentor profile.</span>
                    </label>
                    @error('mentor_checked')<p id="mentor_checked-error" class="field-error">{{ $message }}</p>@enderror
                @else
                    <p>You have confirmed that you checked your mentor profile.</p>
                @endif
            @endif
            <p>Your name, organization, job title, biography, expertise, industry/domain, support offered and availability may be displayed publicly. Your contact email and phone remain private. You can withdraw this consent at any time.</p>
            @if(!$profile->public_consent_at && !$profile->consent_withdrawn_at)
                <label class="checkbox-row" for="public_display_consent">
                    <input id="public_display_consent" type="checkbox" name="public_display_consent" value="1" @checked(old('public_display_consent')) @if($errors->has('public_display_consent')) aria-invalid="true" aria-describedby="public_display_consent-error" @endif>
                    <span><x-required-mark /> I agree to public display of my mentor profile.</span>
                </label>
                @error('public_display_consent')<p id="public_display_consent-error" class="field-error">{{ $message }}</p>@enderror
            @else
                <p>Public-display consent: {{ $profile->consent_withdrawn_at ? 'withdrawn' : 'recorded' }}.</p>
            @endif
            <p>Not accepting requests prevents new mentorship requests; it does not withdraw public-display consent.</p>
            <button class="button" type="submit">Save profile</button>
        </form>
        <form method="POST" action="{{ route('account.mentor.consent') }}" class="account-form">
            @csrf
            @method('PUT')
            @php($hasConsent = $profile->public_consent_at && !$profile->consent_withdrawn_at && $profile->consent_text_version === \App\Services\Mentors\MentorProfileCompleteness::CONSENT_TEXT_VERSION)
            <input type="hidden" name="consent" value="{{ $hasConsent ? '0' : '1' }}">
            @if(!$hasConsent)
                <input type="hidden" name="content_version" value="{{ $profile->content_version }}">
                <input type="hidden" name="consent_version" value="{{ $profile->consent_version }}">
                <p>Giving consent applies to your currently saved profile. Unsaved edits are not included. Approval, completeness and administrator restrictions still apply.</p>
            @else
                <p>Withdraw at any time, even with incomplete unsaved edits above. This does not save those edits.</p>
            @endif
            @error('consent')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            <button type="submit">{{ $hasConsent ? 'Withdraw public-display consent' : 'Give public-display consent' }}</button>
        </form>
        @if(!auth()->user()->hasVerifiedEmail())
            <p role="status"><a href="{{ route('verification.notice') }}">Confirm your email</a> before submitting a mentor profile for review. You can save your progress now.</p>
        @else
            <p role="status">Your email is confirmed.</p>
        @endif
    </section>
</x-layout>
