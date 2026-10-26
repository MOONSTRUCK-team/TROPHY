<x-filament-panels::page>
    <div class="mentor-admin-content opportunity-workspace">
        <p>Create a private draft, then publish it immediately with a separate confirmation.</p>
        @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
        <x-form-feedback :field-ids="['title' => 'opportunity-title', 'category' => 'opportunity-category', 'description' => 'opportunity-description', 'source' => 'opportunity-source', 'occurs_at' => 'opportunity-date', 'external_link' => 'opportunity-link', 'internalNote' => 'opportunity-note']" />
        <section aria-labelledby="opportunity-editor-heading">
            <h2 id="opportunity-editor-heading">{{ $selectedId ? 'Edit opportunity' : 'New opportunity' }}</h2>
            @if($snapshot)
                <p><strong>{{ $snapshot['title'] }}</strong> <span class="mentor-status-badge">{{ ucfirst($snapshot['status']) }}</span></p>
                @if($snapshot['published_at'])<p>Published on {{ $snapshot['published_at'] }}. The first publication date is retained.</p>@endif
            @endif
            @error('opportunity')<p role="alert">{{ $message }}</p>@if($selectedId)<x-filament::button wire:click="selectOpportunity({{ $selectedId }})" color="gray">Reload opportunity</x-filament::button>@endif @enderror
            <form wire:submit="save" class="account-form" aria-busy="false" wire:loading.attr="aria-busy">
                @foreach(['title' => ['Title', 'text', 200, 'opportunity-title'], 'description' => ['Description (plain text)', 'textarea', 10000, 'opportunity-description'], 'source' => ['Source', 'text', 255, 'opportunity-source'], 'occurs_at' => ['Event date / deadline (Europe/Belgrade)', 'datetime-local', null, 'opportunity-date'], 'external_link' => ['External link (HTTP or HTTPS)', 'url', 2048, 'opportunity-link']] as $field => [$label, $type, $limit, $id])
                    <div>
                        <label for="{{ $id }}">{{ $label }} (required)</label>
                        @if($type === 'textarea')
                            <textarea id="{{ $id }}" wire:model="form.{{ $field }}" maxlength="{{ $limit }}" required aria-describedby="{{ $id }}-error" @if($errors->has($field)) aria-invalid="true" @endif></textarea>
                        @else
                            <input id="{{ $id }}" type="{{ $type }}" wire:model="form.{{ $field }}" @if($limit) maxlength="{{ $limit }}" @endif @if($type === 'datetime-local') step="1" @endif required aria-describedby="{{ $id }}-error" @if($errors->has($field)) aria-invalid="true" @endif>
                        @endif
                        <p id="{{ $id }}-error" class="field-error">{{ $errors->first($field) }}</p>
                    </div>
                @endforeach
                <x-dropdown id="opportunity-category" label="Category (required)" wire-model="form.category" :selected="$form['category'] ?? ''" :required="true" :options="[['id' => 'funding', 'name' => 'Funding'], ['id' => 'event', 'name' => 'Event'], ['id' => 'program', 'name' => 'Program']]" :error="$errors->first('category')" />
                <div><label for="opportunity-note">Internal note (optional, administrators only)</label><textarea id="opportunity-note" wire:model="internalNote" maxlength="1000" aria-describedby="opportunity-note-error" @if($errors->has('internalNote')) aria-invalid="true" @endif></textarea><p id="opportunity-note-error" class="field-error">{{ $errors->first('internalNote') }}</p></div>
                <x-filament::button type="submit" wire:loading.attr="disabled">Save draft</x-filament::button>
            </form>
            <div class="mentor-admin-actions">
                <x-filament::button color="gray" wire:click="newOpportunity" wire:loading.attr="disabled">New opportunity</x-filament::button>
                @if(($snapshot['status'] ?? null) === 'draft')<x-filament::button wire:click="confirmPublish" wire:loading.attr="disabled">Publish</x-filament::button>@endif
            </div>
            @if($confirmingAction === 'publish')
                <div class="review-confirmation" role="group" aria-labelledby="opportunity-confirm-heading">
                    <h3 id="opportunity-confirm-heading">Confirm publication</h3>
                    <p>Publish the saved version of {{ $snapshot['title'] ?? '' }} now? It becomes public immediately. Save any unsaved changes first.</p>
                    <x-filament::button wire:click="publish" wire:loading.attr="disabled">Confirm Publish</x-filament::button>
                    <x-filament::button color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                </div>
            @endif
        </section>
        <section id="opportunity-results" aria-labelledby="opportunity-results-heading">
            <h2 id="opportunity-results-heading">Saved opportunities</h2>
            <form wire:submit="applyFilters" class="mentor-workspace-filters">
                <div><label for="opportunity-search">Search titles</label><input id="opportunity-search" wire:model="search" maxlength="200"></div>
                <x-dropdown id="opportunity-status" label="Status" wire-model="status" :selected="$status" :options="[['id' => 'all', 'name' => 'All statuses'], ['id' => 'draft', 'name' => 'Draft'], ['id' => 'published', 'name' => 'Published'], ['id' => 'archived', 'name' => 'Archived']]" />
                <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
                <a href="{{ static::getUrl() }}#opportunity-results">Clear filters</a>
            </form>
            <ul class="mentor-workspace-list">
                @foreach($opportunities as $opportunity)
                    <li wire:key="opportunity-{{ $opportunity->id }}">
                        <h3>{{ $opportunity->title }}</h3>
                        <p><span class="mentor-status-badge">{{ ucfirst($opportunity->status->value) }}</span> · {{ ucfirst($opportunity->category) }} · {{ $opportunity->occurs_at->timezone('Europe/Belgrade')->format('Y-m-d H:i T') }}</p>
                        <x-filament::button color="gray" wire:click="selectOpportunity({{ $opportunity->id }})" wire:loading.attr="disabled">Open {{ $opportunity->title }}</x-filament::button>
                    </li>
                @endforeach
            </ul>
            @if($opportunities->isEmpty())<p>No opportunities on this page. Create a draft or change filters.</p>@if($page > 1)<a href="{{ $opportunities->url(1) }}">Return to the first page</a>@endif @endif
            {{ $opportunities->onEachSide(1)->links('components.pagination', ['label' => 'Opportunity pages']) }}
        </section>
    </div>
</x-filament-panels::page>
