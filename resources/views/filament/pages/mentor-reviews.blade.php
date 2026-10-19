<x-filament-panels::page>
    <p>Record the result of external vetting after reviewing the complete profile below. Decisions apply to the displayed version.</p>
    @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
    <x-form-feedback />
    <section aria-labelledby="pending-reviews-heading" class="assistance-output">
        <h2 id="pending-reviews-heading">Pending review</h2>
        <p wire:loading wire:target="reviewProfile">Loading profiles…</p>
        @if($pendingProfiles->isEmpty())
            <p>No profiles await review.</p>
            <p>New submissions will appear here when they are ready for review.</p>
        @else
            <ul>
                @foreach($pendingProfiles as $profile)
                    <li wire:key="review-{{ $profile->id }}">
                        <dl>
                            <dt>Full name</dt><dd>{{ $profile->full_name }}</dd>
                            <dt>Organization</dt><dd>{{ $profile->organization }}</dd>
                            <dt>Review status</dt><dd>Pending review</dd>
                            <dt>Last update</dt><dd><time datetime="{{ $profile->updated_at->toIso8601String() }}">{{ $profile->updated_at->toDateTimeString() }} {{ $profile->updated_at->timezoneName }}</time></dd>
                        </dl>
                        <x-filament::button color="gray" wire:click="reviewProfile({{ $profile->id }})" wire:loading.attr="disabled" wire:target="reviewProfile">Review profile</x-filament::button>
                    </li>
                @endforeach
            </ul>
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
            @if($reviewedProfile['status'] === 'pending')
                <form wire:submit="approve" aria-busy="false" wire:loading.attr="aria-busy" wire:target="approve" class="account-form">
                    <label for="internal-review-note">Internal note (administrators only)</label>
                    <textarea id="internal-review-note" wire:model="internalNote" maxlength="1000" @if($errors->has('internalNote')) aria-invalid="true" aria-describedby="internal-review-note-error" @endif></textarea>
                    @error('internalNote')<p id="internal-review-note-error" role="alert">{{ $message }}</p>@enderror
                    <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="approve" :disabled="(bool) $reviewedProfile['missing'] || !$reviewedProfile['consent'] || $reviewedProfile['hidden'] || $errors->has('profile')">
                        <span wire:loading.remove wire:target="approve">Approve</span>
                        <span wire:loading wire:target="approve">Recording decision…</span>
                    </x-filament::button>
                </form>
            @endif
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
</x-filament-panels::page>
