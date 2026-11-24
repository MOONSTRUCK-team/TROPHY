<x-layout title="Your opportunities — TROPHY">
    <section class="account-panel">
        <h1>Your opportunities</h1>
        <p><a href="{{ route('account.mentor') }}">Mentor profile</a></p>
        <p>Propose funding, events and programs. An administrator reviews each proposal before publication.</p>
        <x-form-feedback :field-ids="['title' => 'title', 'description' => 'description', 'source' => 'source', 'external_link' => 'external_link', 'category' => 'category', 'starts_at' => 'starts_at', 'occurs_at' => 'occurs_at']" />
        <form method="POST" action="{{ route('account.opportunities.store') }}" class="account-form"><p class="required-note">* Required field</p>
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
            <x-dropdown id="category" name="category" label="Category" :required="true" :selected="old('category')" :options="[['id' => 'funding', 'name' => 'Funding'], ['id' => 'event', 'name' => 'Event'], ['id' => 'program', 'name' => 'Program']]" :error="$errors->first('category')" />
            <x-date-picker id="starts_at" name="starts_at" label="Start date (optional)" :value="old('starts_at')" :error="$errors->first('starts_at')" />
            <x-date-picker id="occurs_at" name="occurs_at" label="End date / deadline" :required="true" :value="old('occurs_at')" :error="$errors->first('occurs_at')" />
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
