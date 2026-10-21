<x-filament-panels::page>
    <div class="mentor-admin-content">
    @include('filament.pages.components.mentor-workspace-tabs', ['active' => 'create'])
    <p>Start with a full name and fixed email. Additional profile fields are optional. The mentor chooses their own password, checks and completes their profile, and gives separate public-display consent. Creation leaves the account Invited and private.</p>
    @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
    <x-form-feedback :field-ids="[
        'fullName' => 'create-mentor-name', 'email' => 'create-mentor-email', 'internalNote' => 'create-mentor-note',
        'profile.organization' => 'create-mentor-organization', 'profile.job_title' => 'create-mentor-job_title',
        'profile.biography' => 'create-mentor-biography', 'profile.expertise_areas' => 'create-mentor-expertise_areas',
        'profile.industry_domains' => 'create-mentor-industry_domains', 'profile.support_types' => 'create-mentor-support_types',
        'profile.contact_email' => 'create-mentor-contact_email', 'profile.contact_phone' => 'create-mentor-contact_phone',
        'profile.availability' => 'create-mentor-availability',
    ]" />
    <form wire:submit="create" class="account-form">
        <div>
            <label for="create-mentor-name">Full name</label>
            <input id="create-mentor-name" type="text" wire:model="fullName" maxlength="255" autocomplete="name" required aria-describedby="create-mentor-name-error" @error('fullName') aria-invalid="true" @enderror>
            @error('fullName')<p id="create-mentor-name-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="create-mentor-email">Fixed email</label>
            <input id="create-mentor-email" type="email" wire:model="email" maxlength="255" autocomplete="email" required aria-describedby="create-mentor-email-help create-mentor-email-error" @error('email') aria-invalid="true" @enderror>
            <p id="create-mentor-email-help">An existing account cannot be converted or reactivated. The activation is bound to this email.</p>
            @error('email')<p id="create-mentor-email-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <fieldset>
            <legend>Professional details (optional)</legend>
            @foreach(['organization' => ['Organization', 255], 'job_title' => ['Job title', 255], 'biography' => ['Biography', 3000]] as $field => [$label, $max])
                <div>
                    <label for="create-mentor-{{ $field }}">{{ $label }}</label>
                    @if($field === 'biography')
                        <textarea id="create-mentor-{{ $field }}" wire:model="profile.{{ $field }}" maxlength="{{ $max }}" aria-describedby="create-mentor-{{ $field }}-error" @error('profile.'.$field) aria-invalid="true" @enderror></textarea>
                    @else
                        <input id="create-mentor-{{ $field }}" type="text" wire:model="profile.{{ $field }}" maxlength="{{ $max }}" aria-describedby="create-mentor-{{ $field }}-error" @error('profile.'.$field) aria-invalid="true" @enderror>
                    @endif
                    @error('profile.'.$field)<p id="create-mentor-{{ $field }}-error" class="field-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
        </fieldset>
        <fieldset>
            <legend>Expertise and support (optional)</legend>
            @foreach(['expertise_areas' => ['Expertise areas', $expertiseChoices], 'industry_domains' => ['Industry / domain', $industryChoices], 'support_types' => ['Support offered', $supportChoices]] as $field => [$label, $choices])
                <div>
                    <label for="create-mentor-{{ $field }}">{{ $label }}</label>
                    <select id="create-mentor-{{ $field }}" wire:model="profile.{{ $field }}" multiple aria-describedby="create-mentor-{{ $field }}-error" @if($errors->has('profile.'.$field) || $errors->has('profile.'.$field.'.*')) aria-invalid="true" @endif>
                        @foreach($choices as $choice)<option value="{{ $choice->id }}">{{ $choice->name }}</option>@endforeach
                    </select>
                    @if($errors->has('profile.'.$field) || $errors->has('profile.'.$field.'.*'))
                        <p id="create-mentor-{{ $field }}-error" class="field-error">{{ $errors->first('profile.'.$field) ?: $errors->first('profile.'.$field.'.*') }}</p>
                    @endif
                </div>
            @endforeach
        </fieldset>
        <fieldset>
            <legend>Private contact details and availability (optional)</legend>
            @foreach(['contact_email' => ['Private contact email', 'email', 255], 'contact_phone' => ['Private phone', 'tel', 50]] as $field => [$label, $type, $max])
                <div>
                    <label for="create-mentor-{{ $field }}">{{ $label }}</label>
                    <input id="create-mentor-{{ $field }}" type="{{ $type }}" wire:model="profile.{{ $field }}" maxlength="{{ $max }}" aria-describedby="create-mentor-{{ $field }}-error" @error('profile.'.$field) aria-invalid="true" @enderror>
                    @error('profile.'.$field)<p id="create-mentor-{{ $field }}-error" class="field-error">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <p>When omitted, private contact email starts with the fixed email.</p>
            <div>
                <label for="create-mentor-availability">Availability</label>
                <select id="create-mentor-availability" wire:model="profile.availability" aria-describedby="create-mentor-availability-error" @error('profile.availability') aria-invalid="true" @enderror>
                    <option value="available">Available</option><option value="limited">Limited</option><option value="not_accepting_requests">Not accepting requests</option>
                </select>
                @error('profile.availability')<p id="create-mentor-availability-error" class="field-error">{{ $message }}</p>@enderror
            </div>
        </fieldset>
        <div>
            <label for="create-mentor-note">Internal note (optional, administrators only)</label>
            <textarea id="create-mentor-note" wire:model="internalNote" maxlength="1000" aria-describedby="create-mentor-note-error" @error('internalNote') aria-invalid="true" @enderror></textarea>
            @error('internalNote')<p id="create-mentor-note-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="create">Create mentor and send activation</x-filament::button>
        <p wire:loading wire:target="create" role="status">Creating private mentor draft…</p>
    </form>
    <section aria-labelledby="activations-heading" class="assistance-output">
        <h2 id="activations-heading">Activations</h2>
        <p>Links are single use and expire after 14 days. Email submission does not confirm delivery or activation. Failed email preserves the account and private draft.</p>
        @forelse($activations as $entry)
            @php($activation = $entry['record'])
            <article wire:key="activation-{{ $activation->id }}" class="completion-notice">
                <h3>Activation #{{ $activation->id }} — {{ $activation->full_name }}</h3>
                <dl>
                    <dt>Purpose</dt><dd>Administrator-created mentor activation</dd>
                    <dt>Fixed email</dt><dd>{{ $activation->email }}</dd>
                    <dt>Lifecycle</dt><dd>{{ $entry['lifecycle'] }}</dd>
                    <dt>Email transport</dt><dd>{{ $entry['transport'] }}</dd>
                    <dt>Expires</dt><dd><time datetime="{{ $activation->expires_at->toIso8601String() }}">{{ $activation->expires_at->toDateTimeString() }} {{ $activation->expires_at->timezoneName }}</time></dd>
                    @if($activation->internal_notes)<dt>Internal note (administrators only)</dt><dd>{{ $activation->internal_notes }}</dd>@endif
                </dl>
                @if(!$activation->activated_at && !$activation->accepted_at && !$activation->cancelled_at)
                    <p>Regenerate or resend creates a new 14-day link and invalidates all previous links.</p>
                    <div class="mentor-admin-actions">
                    <x-filament::button type="button" wire:click="regenerate({{ $activation->id }}, {{ $activation->generation }}, true)" wire:confirm="Regenerate activation for {{ $activation->email }}? All previous links will become invalid." wire:loading.attr="disabled">Regenerate activation</x-filament::button>
                    <x-filament::button type="button" wire:click="resend({{ $activation->id }}, {{ $activation->generation }}, true)" wire:confirm="Resend activation to {{ $activation->email }}? All previous links will become invalid." wire:loading.attr="disabled">Resend activation</x-filament::button>
                    <x-filament::button type="button" color="danger" wire:click="cancel({{ $activation->id }}, {{ $activation->generation }}, true)" wire:confirm="Cancel activation for {{ $activation->email }}? Its unused links will stop working." wire:loading.attr="disabled">Cancel activation</x-filament::button>
                    </div>
                @endif
            </article>
        @empty
            <h3>No activations yet.</h3><p>Create a mentor with a name and email to send an activation link.</p>
        @endforelse
    </section>
    </div>
</x-filament-panels::page>
