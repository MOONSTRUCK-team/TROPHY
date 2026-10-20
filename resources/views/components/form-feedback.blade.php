@props(['fieldIds' => [
    'email' => 'email', 'password' => 'password', 'password_confirmation' => 'password_confirmation',
    'current_password' => 'current_password', 'full_name' => 'full_name', 'organization' => 'organization',
    'job_title' => 'job_title', 'biography' => 'biography', 'contact_email' => 'contact_email',
    'contact_phone' => 'contact_phone', 'availability' => 'availability', 'expertise_areas' => 'expertise_areas',
    'industry_domains' => 'industry_domains', 'support_types' => 'support_types',
    'mentor_checked' => 'mentor_checked', 'public_display_consent' => 'public_display_consent',
    'institution' => 'institution', 'field_of_interest' => 'field_of_interest', 'location' => 'location',
    'goals' => 'goals', 'role_in_startup' => 'role_in_startup', 'startup_name' => 'startup_name',
    'description' => 'description', 'website' => 'website', 'year_founded' => 'year_founded',
    'team_size' => 'team_size', 'development_stage' => 'development_stage',
    'industry_domain_id' => 'industry_domain_id', 'support_needed' => 'support_needed',
]])
@if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
@if($errors->any())
    <div class="form-errors" role="alert" tabindex="-1"
        data-error-version="{{ \Illuminate\Support\Str::uuid() }}"
        x-data="{
            observer: null,
            init() {
                this.$nextTick(() => {
                    this.$el.focus();
                    this.observer = new MutationObserver(() => this.$nextTick(() => this.$el.focus()));
                    this.observer.observe(this.$el, {
                        childList: true, subtree: true, characterData: true,
                        attributes: true, attributeFilter: ['data-error-version']
                    });
                });
            },
            destroy() { this.observer?.disconnect(); }
        }">
        <strong>Please correct the following fields.</strong>
        <ul>
            @foreach($errors->getMessages() as $field => $messages)
                @php
                    $mappedField = $field;
                    while (!array_key_exists($mappedField, $fieldIds) && str_contains($mappedField, '.')) {
                        $mappedField = substr($mappedField, 0, strrpos($mappedField, '.'));
                    }
                    $target = $fieldIds[$mappedField] ?? null;
                @endphp
                @foreach($messages as $error)
                    <li>@if($target)<a href="#{{ $target }}" x-on:click.prevent="document.getElementById(@js($target))?.focus()">{{ $error }}</a>@else{{ $error }}@endif</li>
                @endforeach
            @endforeach
        </ul>
    </div>
@endif
