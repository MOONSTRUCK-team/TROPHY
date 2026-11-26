<x-layout title="Your opportunities — TROPHY">
    <section class="account-panel">
        <h1>Your opportunities</h1>
        <p><a href="{{ route('account.mentor') }}">Mentor profile</a></p>
        <p>Propose funding opportunities, innovation resources, events and programs. An administrator reviews each proposal before publication.</p>
        <x-form-feedback :field-ids="['title' => 'title', 'description' => 'description', 'source' => 'source', 'external_link' => 'external_link', 'type' => 'type', 'category' => 'type', 'thematic_area' => 'thematic_area', 'type_tags' => 'type_tags', 'eligible_regions' => 'eligible_regions', 'availability_status' => 'availability_status', 'organisation' => 'organisation', 'summary' => 'summary', 'status_notes' => 'status_notes', 'starts_at' => 'starts_at', 'occurs_at' => 'occurs_at']" />
        <form method="POST" action="{{ route('account.opportunities.store') }}" class="account-form opportunity-entry-form"><p class="required-note">* Required field</p>
            @csrf
            @foreach(['title' => ['Title', 'text', 200], 'description' => ['Description', 'textarea', 10000], 'source' => ['Source', 'text', 255], 'external_link' => ['External link (HTTP or HTTPS)', 'url', 2048]] as $field => [$label, $type, $limit])
                <label for="{{ $field }}">{{ $label }} <x-required-mark /></label>
                @if($type === 'textarea')
                    <textarea id="{{ $field }}" name="{{ $field }}" required maxlength="{{ $limit }}" aria-describedby="{{ $field }}-error" @if($errors->has($field)) aria-invalid="true" @endif>{{ old($field) }}</textarea>
                @else
                    <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" required maxlength="{{ $limit }}" value="{{ old($field) }}" aria-describedby="{{ $field }}-error" @if($errors->has($field)) aria-invalid="true" @endif>
                @endif
                <p id="{{ $field }}-error" class="field-error">{{ $errors->first($field) }}</p>
            @endforeach
            <div class="mentor-filter-groups opportunity-filter-groups">
                <x-dropdown id="type" name="type" label="Opportunity / resource type" :required="true" :selected="old('type', old('category'))" :options="collect(\App\Support\OpportunityVocabulary::ENTRY_TYPES)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all()" :error="$errors->first('type') ?: $errors->first('category')" />
                <x-dropdown id="thematic_area" name="thematic_area" label="Thematic area" :selected="old('thematic_area')" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::THEMES)" :error="$errors->first('thematic_area')" />
                <x-dropdown id="type_tags" name="type_tags" label="Support / resource type" :multiple="true" :selected="old('type_tags', [])" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::TAGS)" :error="$errors->first('type_tags') ?: $errors->first('type_tags.0')" />
                <x-dropdown id="eligible_regions" name="eligible_regions" label="Eligible country / region" :multiple="true" :selected="old('eligible_regions', [])" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::REGIONS)" :error="$errors->first('eligible_regions') ?: $errors->first('eligible_regions.0')" />
                <x-dropdown id="availability_status" name="availability_status" label="Availability" :selected="old('availability_status', 'unverified')" :options="collect(\App\Support\OpportunityVocabulary::AVAILABILITY)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all()" :error="$errors->first('availability_status')" />
            </div>
            @foreach(['organisation' => ['Organisation / programme (optional)', 255], 'summary' => ['Card summary (optional)', 2000], 'status_notes' => ['Provider / availability notes (optional)', 4000]] as $field => [$label, $limit])
                <div class="opportunity-entry-field">
                    <label for="{{ $field }}">{{ $label }}</label>
                    @if($field === 'organisation')
                        <input id="{{ $field }}" name="{{ $field }}" type="text" maxlength="{{ $limit }}" value="{{ old($field) }}" @if($errors->has($field)) aria-invalid="true" aria-describedby="{{ $field }}-error" @endif>
                    @else
                        <textarea id="{{ $field }}" name="{{ $field }}" rows="3" maxlength="{{ $limit }}" @if($errors->has($field)) aria-invalid="true" aria-describedby="{{ $field }}-error" @endif>{{ old($field) }}</textarea>
                    @endif
                    @if($errors->has($field))<p id="{{ $field }}-error" class="field-error">{{ $errors->first($field) }}</p>@endif
                </div>
            @endforeach
            <x-date-picker id="starts_at" name="starts_at" label="Start date (optional)" :value="old('starts_at')" :error="$errors->first('starts_at')" />
            <x-date-picker id="occurs_at" name="occurs_at" label="Event date / application deadline" :value="old('occurs_at')" :error="$errors->first('occurs_at')" />
            <p>Events and programs require a date. For funding opportunities and innovation resources, leave the deadline blank if the provider has not specified one. If you add a start date, also add an end date or deadline.</p>
            <button class="button" type="submit">Submit for review</button>
        </form>
        <h2>Submitted opportunities</h2>
        @forelse($opportunities as $opportunity)
            <article class="completion-notice">
                <h3>{{ $opportunity->title }}</h3>
                <p>Status: {{ $opportunity->status === \App\Enums\OpportunityStatus::Pending ? 'Waiting for review' : ucfirst($opportunity->status->value) }}</p>
                @if($opportunity->reviewed_at)
                    <p>Review decision: {{ $opportunity->published_at ? 'Approved' : 'Rejected' }} · {{ $opportunity->reviewed_at->timezone('Europe/Belgrade')->format('d.m.Y.') }}</p>
                    @if($opportunity->review_message)<p>Administrator message: {{ $opportunity->review_message }}</p>@endif
                @endif
                @if($opportunity->status === \App\Enums\OpportunityStatus::Published && ($opportunity->occurs_at === null || $opportunity->occurs_at->gte(now('Europe/Belgrade')->startOfDay())))
                    <a href="{{ route('opportunities.show', $opportunity) }}">View published opportunity</a>
                @endif
            </article>
        @empty
            <p>No proposals yet.</p>
        @endforelse
        {{ $opportunities->links('components.pagination') }}
    </section>
</x-layout>
