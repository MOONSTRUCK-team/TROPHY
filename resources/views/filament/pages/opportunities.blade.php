<x-filament-panels::page>
    <div class="mentor-admin-content opportunity-workspace" x-data x-effect="const open = $wire.editorOpen; $nextTick(() => { const dialog = document.getElementById('opportunity-editor-dialog'); if (!dialog) return; if (open && !dialog.open) { dialog.showModal(); document.getElementById('opportunity-editor-heading')?.focus(); } else if (!open && dialog.open) dialog.close(); })" x-on:opportunity-focus.window="$nextTick(() => document.getElementById($event.detail.id)?.focus())" aria-busy="false" wire:loading.attr="aria-busy">
        <div class="admin-collection-heading"><p>Manage funding, events and programs.</p><x-filament::button id="opportunity-action-new" wire:click="newOpportunity">New opportunity</x-filament::button></div>
        @if($statusMessage && !$editorOpen)<p id="opportunity-status-message" role="status" tabindex="-1">{{ $statusMessage }}</p>@endif
        @if($deletedTitle)<p>Deleted opportunity: {{ $deletedTitle }}. <a href="#opportunity-history">View retained history</a></p>@endif
        <dialog id="opportunity-editor-dialog" wire:ignore.self class="admin-editor-dialog" aria-labelledby="opportunity-editor-heading" @cancel.prevent="$wire.closeEditor()">
        <section aria-labelledby="opportunity-editor-heading">
            <button type="button" class="admin-dialog-close" wire:click="closeEditor" aria-label="Close editor">×</button>
        <x-form-feedback :field-ids="['title' => 'opportunity-title', 'category' => 'opportunity-category', 'description' => 'opportunity-description', 'source' => 'opportunity-source', 'starts_at' => 'opportunity-start-date', 'occurs_at' => 'opportunity-date', 'external_link' => 'opportunity-link', 'internalNote' => 'opportunity-note', 'reason' => 'opportunity-reason', 'confirmation' => 'opportunity-confirmation', 'review_message' => 'opportunity-review-message']" />
            @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
            <h2 id="opportunity-editor-heading" tabindex="-1">{{ $selectedId ? 'Edit opportunity' : 'New opportunity' }}</h2>
            @if($snapshot)
                <p><strong>{{ $snapshot['title'] }}</strong> <span class="mentor-status-badge">{{ ucfirst($snapshot['status']) }}</span></p>
                @if($snapshot['published_at'])<p>Published on {{ $snapshot['published_at'] }}. The first publication date is retained.</p>@endif
                @if($snapshot['status'] === 'archived')
                    <p>Archived from {{ ucfirst($snapshot['archived_from_status']) }}. Restore returns to this recorded state.</p>
                    <p>Internal archive reason: {{ $snapshot['archive_reason'] }}</p>
                @endif
            @endif
            @error('opportunity')<p role="alert">{{ $message }}</p>@if($selectedId)<x-filament::button wire:click="selectOpportunity({{ $selectedId }})" color="gray">Reload opportunity</x-filament::button>@endif @enderror
            <form wire:submit="save" class="account-form" aria-busy="false" wire:loading.attr="aria-busy"><p class="required-note">* Required field</p>
                <fieldset @disabled(in_array($snapshot['status'] ?? null, ['archived', 'pending', 'rejected']))>
                @foreach(['title' => ['Title', 'text', 200, 'opportunity-title'], 'description' => ['Description (plain text)', 'textarea', 10000, 'opportunity-description'], 'source' => ['Source', 'text', 255, 'opportunity-source'], 'external_link' => ['External link (HTTP or HTTPS)', 'url', 2048, 'opportunity-link']] as $field => [$label, $type, $limit, $id])
                    <div>
                        <label for="{{ $id }}">{{ $label }} (required) <x-required-mark /></label>
                        @if($type === 'textarea')
                            <textarea id="{{ $id }}" wire:model="form.{{ $field }}" maxlength="{{ $limit }}" required aria-describedby="{{ $id }}-error" @if($errors->has($field)) aria-invalid="true" @endif></textarea>
                        @else
                            <input id="{{ $id }}" type="{{ $type }}" wire:model="form.{{ $field }}" @if($limit) maxlength="{{ $limit }}" @endif required aria-describedby="{{ $id }}-error" @if($errors->has($field)) aria-invalid="true" @endif>
                        @endif
                        <p id="{{ $id }}-error" class="field-error">{{ $errors->first($field) }}</p>
                    </div>
                @endforeach
                <x-date-picker id="opportunity-start-date" label="Start date" wire-model="form.starts_at" :value="$form['starts_at'] ?? ''" :error="$errors->first('starts_at')" />
                <x-date-picker id="opportunity-date" label="End date / deadline (optional for funding and innovation resources)" wire-model="form.occurs_at" :value="$form['occurs_at'] ?? ''" :required="empty($form['resource_type'])" :error="$errors->first('occurs_at')" />
                <x-dropdown id="opportunity-category" label="Category (required)" wire-model="form.category" :selected="$form['category'] ?? ''" :required="true" :options="[['id' => 'funding', 'name' => 'Funding'], ['id' => 'event', 'name' => 'Event'], ['id' => 'program', 'name' => 'Program']]" :error="$errors->first('category')" />
                <x-dropdown id="opportunity-resource-type" label="Funding / innovation resource" wire-model="form.resource_type" :selected="$form['resource_type'] ?? ''" :wire-live="true" :options="[['id' => '', 'name' => 'Standard event or program'], ['id' => 'funding', 'name' => 'Funding opportunity'], ['id' => 'resource', 'name' => 'Innovation resource']]" :error="$errors->first('resource_type')" />
                <x-dropdown id="opportunity-theme" label="Thematic area" wire-model="form.thematic_area" :selected="$form['thematic_area'] ?? ''" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::THEMES)" :error="$errors->first('thematic_area')" />
                <x-dropdown id="opportunity-type-tags" label="Support / resource types" wire-model="form.type_tags" :multiple="true" :selected="$form['type_tags'] ?? []" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::TAGS)" :error="$errors->first('type_tags')" />
                <x-dropdown id="opportunity-eligible-regions" label="Eligible countries / regions" wire-model="form.eligible_regions" :multiple="true" :selected="$form['eligible_regions'] ?? []" :options="\App\Support\OpportunityVocabulary::options(\App\Support\OpportunityVocabulary::REGIONS)" :error="$errors->first('eligible_regions')" />
                <x-dropdown id="opportunity-availability-status" label="Availability" wire-model="form.availability_status" :selected="$form['availability_status'] ?? 'unverified'" :options="collect(\App\Support\OpportunityVocabulary::AVAILABILITY)->map(fn ($name, $id) => ['id' => $id, 'name' => $name])->values()->all()" :error="$errors->first('availability_status')" />
                @foreach(['organisation' => ['Organisation / programme', 255], 'summary' => ['Card summary', 2000], 'status_notes' => ['Public provider / source notes', 4000], 'submitted_by' => ['Submitted / researched by', 255]] as $field => [$label, $limit])
                    <div><label for="opportunity-{{ $field }}">{{ $label }}</label><textarea id="opportunity-{{ $field }}" wire:model="form.{{ $field }}" maxlength="{{ $limit }}"></textarea><p class="field-error">{{ $errors->first($field) }}</p></div>
                @endforeach
                <x-date-picker id="opportunity-source-date" label="Submission / research date (not an application deadline)" wire-model="form.source_date" :value="$form['source_date'] ?? ''" :error="$errors->first('source_date')" />
                </fieldset>
                <div><label for="opportunity-note">Internal note (optional, administrators only)</label><textarea id="opportunity-note" wire:model="internalNote" maxlength="1000" aria-describedby="opportunity-note-error" @if($errors->has('internalNote')) aria-invalid="true" @endif></textarea><p id="opportunity-note-error" class="field-error">{{ $errors->first('internalNote') }}</p></div>
                @if(!in_array($snapshot['status'] ?? null, ['archived', 'pending', 'rejected']))<x-filament::button type="submit" wire:loading.attr="disabled">{{ !$selectedId ? 'Create and publish' : (($snapshot['status'] ?? null) === 'published' ? 'Save published changes' : 'Save draft') }}</x-filament::button>@endif
            </form>
            @if(($snapshot['status'] ?? null) === 'pending')
                <section class="review-confirmation">
                    <h3>Review mentor proposal</h3>
                    <p>Review the saved content above. Approve publishes it immediately; reject keeps it private and sends your explanation to the mentor.</p>
                    <label for="opportunity-review-message">Message to mentor (required when rejecting) <x-required-mark /></label>
                    <textarea id="opportunity-review-message" wire:model="reviewMessage" maxlength="2000" aria-describedby="opportunity-review-message-error" @if($errors->has('review_message')) aria-invalid="true" @endif></textarea>
                    <p id="opportunity-review-message-error" class="field-error">{{ $errors->first('review_message') }}</p>
                    <x-filament::button wire:click="approveProposal" wire:confirm="Approve and publish this proposal?" wire:loading.attr="disabled">Approve proposal</x-filament::button>
                    <x-filament::button color="danger" wire:click="rejectProposal" wire:confirm="Reject this proposal and notify the mentor?" wire:loading.attr="disabled">Reject proposal</x-filament::button>
                </section>
            @endif
            <div class="mentor-admin-actions">
                @if(($snapshot['status'] ?? null) === 'draft')<x-filament::button id="opportunity-action-publish" wire:click="confirmPublish" wire:loading.attr="disabled">Publish</x-filament::button>@endif
                @if(in_array($snapshot['status'] ?? null, ['draft', 'published']))<x-filament::button color="gray" id="opportunity-action-archive" wire:click="confirmArchive" wire:loading.attr="disabled">Archive</x-filament::button>@endif
                @if(($snapshot['status'] ?? null) === 'archived')<x-filament::button id="opportunity-action-restore" wire:click="confirmRestore" wire:loading.attr="disabled">Restore to {{ ucfirst($snapshot['archived_from_status']) }}</x-filament::button>@endif
                @if($selectedId)<x-filament::button id="opportunity-action-delete" color="danger" wire:click="confirmDelete" wire:loading.attr="disabled">Delete permanently</x-filament::button>@endif
            </div>
            @if($confirmingAction === 'publish')
                <div class="review-confirmation" role="group" aria-labelledby="opportunity-confirm-heading">
                    <h3 id="opportunity-confirm-heading" tabindex="-1">Confirm publication</h3>
                    <p>Publish the saved version of {{ $snapshot['title'] ?? '' }} now? It becomes public immediately. Save any unsaved changes first.</p>
                    <x-filament::button wire:click="publish" wire:loading.attr="disabled">Confirm Publish</x-filament::button>
                    <x-filament::button color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                </div>
            @endif
            @if($confirmingAction === 'delete')
                <div class="review-confirmation" role="group" aria-labelledby="opportunity-confirm-heading">
                    <h3 id="opportunity-confirm-heading" tabindex="-1">Confirm permanent deletion</h3>
                    <p>Permanently delete {{ $snapshot['title'] }}? Content cannot be restored after deletion. Administrative history is retained.</p>
                    <label for="opportunity-reason">Internal deletion reason (required) <x-required-mark /></label>
                    <textarea id="opportunity-reason" wire:model="reason" maxlength="2000" aria-describedby="opportunity-reason-error" @if($errors->has('reason')) aria-invalid="true" @endif></textarea>
                    <p id="opportunity-reason-error" class="field-error">{{ $errors->first('reason') }}</p>
                    <label for="opportunity-confirmation">Enter the exact current title: {{ $snapshot['title'] }} <x-required-mark /></label>
                    <input id="opportunity-confirmation" wire:model="confirmation" maxlength="200" autocomplete="off" aria-describedby="opportunity-confirmation-error" @if($errors->has('confirmation')) aria-invalid="true" @endif>
                    <p id="opportunity-confirmation-error" class="field-error">{{ $errors->first('confirmation') }}</p>
                    <x-filament::button color="danger" wire:click="deletePermanently" wire:loading.attr="disabled">Confirm permanent deletion</x-filament::button>
                    <x-filament::button color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                </div>
            @endif
            @if(in_array($confirmingAction, ['archive', 'restore']))
                <div class="review-confirmation" role="group" aria-labelledby="opportunity-confirm-heading">
                    <h3 id="opportunity-confirm-heading" tabindex="-1">{{ $confirmingAction === 'archive' ? 'Confirm archive' : 'Confirm restoration' }}</h3>
                    @if($confirmingAction === 'archive')
                        <p>Archive {{ $snapshot['title'] }}? Public access is removed. You can restore it to {{ ucfirst($snapshot['status']) }} later.</p>
                        <label for="opportunity-reason">Internal archive reason (required) <x-required-mark /></label>
                        <textarea id="opportunity-reason" wire:model="reason" maxlength="2000" aria-describedby="opportunity-reason-error" @if($errors->has('reason')) aria-invalid="true" @endif></textarea>
                        <p id="opportunity-reason-error" class="field-error">{{ $errors->first('reason') }}</p>
                        <x-filament::button wire:click="archive" wire:loading.attr="disabled">Confirm Archive</x-filament::button>
                    @else
                        <p>Restore {{ $snapshot['title'] }} to {{ ucfirst($snapshot['archived_from_status']) }}? {{ $snapshot['archived_from_status'] === 'published' ? 'It becomes public immediately, retaining the first publication date.' : 'It remains a private draft until explicitly published.' }}</p>
                        <x-filament::button wire:click="restore" wire:loading.attr="disabled">Confirm Restore</x-filament::button>
                    @endif
                    <x-filament::button color="gray" wire:click="cancelConfirmation" wire:loading.attr="disabled">Cancel</x-filament::button>
                </div>
            @endif
        </section>
        </dialog>
        <section id="opportunity-results" aria-labelledby="opportunity-results-heading">
            <h2 id="opportunity-results-heading">Saved opportunities</h2>
            <form wire:submit="applyFilters" class="mentor-workspace-filters">
                <div><label for="opportunity-search">Search titles</label><input id="opportunity-search" wire:model="search" maxlength="200"></div>
                <x-dropdown id="opportunity-status" label="Status" wire-model="status" :selected="$status" :options="[['id' => 'all', 'name' => 'All statuses'], ['id' => 'draft', 'name' => 'Draft'], ['id' => 'pending', 'name' => 'Waiting for review'], ['id' => 'rejected', 'name' => 'Rejected'], ['id' => 'published', 'name' => 'Published'], ['id' => 'archived', 'name' => 'Archived']]" />
                <x-filament::button type="submit" wire:loading.attr="disabled">Search</x-filament::button>
                <a href="{{ static::getUrl() }}#opportunity-results">Clear filters</a>
            </form>
            <ul class="mentor-workspace-list">
                @foreach($opportunities as $opportunity)
                    <li class="mentor-clickable-card" wire:key="opportunity-{{ $opportunity->id }}">
                        <button type="button" id="opportunity-card-{{ $opportunity->id }}" class="mentor-card-link mentor-workspace-card-link" wire:click="selectOpportunity({{ $opportunity->id }})" aria-label="Edit opportunity {{ $opportunity->title }}">
                            <div class="mentor-workspace-card-header">
                                <div>
                                    <h3>{{ $opportunity->title }}</h3>
                                    <p>{{ ucfirst($opportunity->category) }} · @if($opportunity->starts_at){{ $opportunity->starts_at->timezone('Europe/Belgrade')->format('d.m.Y.') }} – @endif {{ $opportunity->occurs_at?->timezone('Europe/Belgrade')->format('d.m.Y.') ?? 'No deadline supplied' }}</p>
                                </div>
                                <span class="mentor-status-badge">{{ ucfirst($opportunity->status->value) }}</span>
                            </div>
                        </button>
                    </li>
                @endforeach
            </ul>
            @if($opportunities->isEmpty())<p>No opportunities on this page. Create an opportunity or change filters.</p>@if($page > 1)<a href="{{ $opportunities->url(1) }}">Return to the first page</a>@endif @endif
            {{ $opportunities->onEachSide(1)->links('components.pagination', ['label' => 'Opportunity pages']) }}
        </section>
        @if($historyTargetId)
            <section id="opportunity-history" aria-labelledby="opportunity-history-heading">
                <h2 id="opportunity-history-heading">Retained opportunity history</h2>
                <p>Latest 20 recorded actions. Internal notes are visible only to administrators.</p>
                <ol class="opportunity-history-list">
                    @foreach($history as $entry)
                        <li>{{ ucfirst(str_replace('_', ' ', $entry->action)) }} · Administrator {{ $entry->actor_id }} · {{ $entry->created_at->timezone('Europe/Belgrade')->format('Y-m-d H:i:s T') }}
                            @if($entry->note)<p>Internal note: {{ $entry->note }}</p>@endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>
</x-filament-panels::page>
