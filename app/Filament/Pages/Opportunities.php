<?php

namespace App\Filament\Pages;

use App\Enums\OpportunityStatus;
use App\Models\AdminActionLog;
use App\Models\Opportunity;
use App\Services\Opportunities\OpportunityLifecycle;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class Opportunities extends Page
{
    protected static ?string $title = 'Opportunities';

    protected string $view = 'filament.pages.opportunities';

    #[Url]
    public mixed $status = 'all';

    #[Url]
    public mixed $search = '';

    #[Url]
    public mixed $page = 1;

    public array $form = ['title' => '', 'type' => '', 'category' => '', 'description' => '', 'source' => '', 'starts_at' => '', 'occurs_at' => '', 'external_link' => '',
        'resource_type' => '', 'thematic_area' => '', 'type_tags' => [], 'eligible_regions' => [], 'organisation' => '', 'summary' => '',
        'status_notes' => '', 'availability_status' => 'unverified', 'submitted_by' => '', 'source_date' => ''];

    public string $internalNote = '';

    public string $reason = '';

    public string $reviewMessage = '';

    public string $confirmation = '';

    #[Locked]
    public bool $editorOpen = false;

    #[Locked]
    public ?int $historyTargetId = null;

    #[Locked]
    public ?string $deletedTitle = null;

    #[Locked]
    public ?int $selectedId = null;

    #[Locked]
    public ?int $selectedVersion = null;

    #[Locked]
    public array $snapshot = [];

    #[Locked]
    public ?string $confirmingAction = null;

    #[Locked]
    public ?string $statusMessage = null;

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function newOpportunity(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->reset('form', 'internalNote', 'reason', 'reviewMessage', 'confirmation', 'historyTargetId', 'deletedTitle', 'selectedId', 'selectedVersion', 'snapshot', 'confirmingAction', 'statusMessage');
        $this->resetValidation();
        $this->editorOpen = true;
        $this->dispatch('opportunity-focus', id: 'opportunity-editor-heading');
    }

    public function closeEditor(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->editorOpen = false;
        $this->reset('reason', 'confirmation', 'confirmingAction');
        $this->resetValidation();
        $this->dispatch('opportunity-focus', id: $this->selectedId ? 'opportunity-card-'.$this->selectedId : 'opportunity-action-new');
    }

    public function selectOpportunity(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $this->confirmingAction = null;
        $this->statusMessage = null;
        $this->resetValidation();
        $record = Opportunity::find($id);
        if (! $record) {
            $this->addError('opportunity', OpportunityLifecycle::STALE_MESSAGE);

            return;
        }
        $this->loadRecord($record);
        $this->editorOpen = true;
        $this->dispatch('opportunity-focus', id: 'opportunity-editor-heading');
    }

    private function loadRecord(Opportunity $record): void
    {
        $this->selectedId = $record->id;
        $this->selectedVersion = $record->content_version;
        $this->historyTargetId = $record->id;
        $this->deletedTitle = null;
        $this->snapshot = ['title' => $record->title, 'status' => $record->status->value,
            'archived_from_status' => $record->archived_from_status, 'archive_reason' => $record->archive_reason,
            'published_at' => $record->published_at?->timezone('Europe/Belgrade')->format('d.m.Y.')];
        $this->form = $record->only(['title', 'category', 'description', 'source', 'external_link', 'resource_type', 'thematic_area', 'type_tags', 'eligible_regions', 'organisation', 'summary', 'status_notes', 'availability_status', 'submitted_by']);
        $this->form['type'] = $record->resource_type ?: $record->category;
        $this->form['source_date'] = $record->source_date?->format('Y-m-d') ?? '';
        $this->form['starts_at'] = $record->starts_at?->timezone('Europe/Belgrade')->format('Y-m-d') ?? '';
        $this->form['occurs_at'] = $record->occurs_at?->timezone('Europe/Belgrade')->format('Y-m-d') ?? '';
        $this->internalNote = '';
        $this->reason = '';
        $this->reviewMessage = '';
        $this->confirmation = '';
        $this->confirmingAction = null;
        $this->statusMessage = null;
        $this->resetValidation();
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetValidation();
        $this->statusMessage = null;
        $this->confirmingAction = null;
        try {
            $data = $this->form;
            $service = app(OpportunityLifecycle::class);
            $selected = $this->selectedId ? $this->selectedRecord() : null;
            $creating = $selected === null;
            if (! $creating) {
                Validator::make($data, ['occurs_at' => [\App\Support\OpportunityVocabulary::hasOptionalDeadline($data) ? 'nullable' : 'required', 'string', 'date_format:Y-m-d'], 'starts_at' => ['nullable', 'string', 'date_format:Y-m-d']])->validate();
                $data['starts_at'] = empty($data['starts_at']) ? null : Carbon::parse($data['starts_at'], 'Europe/Belgrade')->startOfDay()->utc()->toIso8601String();
                $data['occurs_at'] = empty($data['occurs_at']) ? null : Carbon::parse($data['occurs_at'], 'Europe/Belgrade')->startOfDay()->utc()->toIso8601String();
            }
            if ($creating) {
                $record = $service->createPublished(auth()->user(), $data, (int) session('credential_version'), $this->internalNote);
            } elseif (($this->snapshot['status'] ?? null) === OpportunityStatus::Published->value) {
                $record = $service->savePublished(auth()->user(), $selected, $data, $this->selectedVersion ?? 0,
                    (int) session('credential_version'), $this->internalNote);
            } else {
                $record = $service->saveDraft(auth()->user(), $data, (int) session('credential_version'), $selected,
                    $this->selectedVersion, $this->internalNote);
            }
            $this->loadRecord($record);
            $this->editorOpen = false;
            $this->statusMessage = $creating ? 'Opportunity created and published.' : 'Opportunity changes saved.';
            $this->dispatch('opportunity-focus', id: 'opportunity-status-message');
        } catch (ValidationException $e) {
            $this->showErrors($e);
        }
    }

    public function confirmPublish(): void
    {
        $this->beginConfirmation('publish', ['draft']);
    }

    public function confirmArchive(): void
    {
        $this->beginConfirmation('archive', ['draft', 'published']);
    }

    public function confirmRestore(): void
    {
        $this->beginConfirmation('restore', ['archived']);
    }

    public function confirmDelete(): void
    {
        $this->beginConfirmation('delete', ['draft', 'pending', 'rejected', 'published', 'archived']);
    }

    public function approveProposal(): void
    {
        $this->reviewProposal(true);
    }

    public function rejectProposal(): void
    {
        $this->reviewProposal(false);
    }

    private function reviewProposal(bool $approve): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetValidation();
        try {
            $record = app(OpportunityLifecycle::class)->review(auth()->user(), $this->selectedRecord(),
                $this->selectedVersion ?? 0, (int) session('credential_version'), $approve, $this->reviewMessage);
            $this->loadRecord($record);
            $this->statusMessage = $approve ? 'Proposal approved and published. Mentor notification queued.' : 'Proposal rejected. Mentor notification queued.';
        } catch (ValidationException $e) {
            $this->showErrors($e);
        }
    }

    private function beginConfirmation(string $action, array $states): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->selectedId && in_array($this->snapshot['status'] ?? null, $states, true), 422);
        $this->resetValidation();
        $this->reason = '';
        $this->confirmation = '';
        $this->statusMessage = null;
        $this->confirmingAction = $action;
        $this->dispatch('opportunity-focus', id: 'opportunity-confirm-heading');
    }

    public function cancelConfirmation(): void
    {
        abort_unless(static::canAccess(), 403);
        $action = $this->confirmingAction;
        $this->confirmingAction = null;
        $this->reason = '';
        $this->confirmation = '';
        $this->resetValidation();
        $this->dispatch('opportunity-focus', id: 'opportunity-action-'.($action ?? 'new'));
    }

    public function publish(): void
    {
        $this->performLifecycleAction('publish');
    }

    public function archive(): void
    {
        $this->performLifecycleAction('archive');
    }

    public function restore(): void
    {
        $this->performLifecycleAction('restore');
    }

    public function deletePermanently(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->confirmingAction === 'delete', 422);
        $this->resetValidation();
        $this->statusMessage = null;
        try {
            app(OpportunityLifecycle::class)->deletePermanently(auth()->user(), $this->selectedRecord(),
                $this->selectedVersion ?? 0, (int) session('credential_version'), $this->reason, $this->confirmation);
            $id = $this->selectedId;
            $title = $this->snapshot['title'];
            $this->newOpportunity();
            $this->editorOpen = false;
            $this->historyTargetId = $id;
            $this->deletedTitle = $title;
            $this->statusMessage = 'Opportunity permanently deleted. Administrative history is retained.';
            $this->dispatch('opportunity-focus', id: 'opportunity-status-message');
        } catch (ValidationException $e) {
            $this->showErrors($e);
        }
    }

    private function performLifecycleAction(string $action): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->confirmingAction === $action, 422);
        $this->statusMessage = null;
        $this->resetValidation();
        try {
            $service = app(OpportunityLifecycle::class);
            $record = $service->$action(auth()->user(), $this->selectedRecord(), $this->selectedVersion ?? 0,
                (int) session('credential_version'), $action === 'archive' ? $this->reason : $this->internalNote);
            $this->loadRecord($record);
            $this->statusMessage = match ($action) {
                'publish' => 'Published on '.$this->snapshot['published_at'].'.',
                'archive' => 'Archived. Public access is removed; the recorded origin is retained.',
                'restore' => 'Restored to '.ucfirst($this->snapshot['status']).'.',
            };
        } catch (ValidationException $e) {
            $this->showErrors($e);
        }
    }

    private function selectedRecord(): Opportunity
    {
        $record = $this->selectedId ? Opportunity::find($this->selectedId) : null;
        if (! $record) {
            throw ValidationException::withMessages(['opportunity' => OpportunityLifecycle::STALE_MESSAGE]);
        }

        return $record;
    }

    private function showErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            $this->addError($field === 'note' ? 'internalNote' : $field, $messages[0]);
        }
    }

    public function applyFilters(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->page = 1;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $this->status = is_string($this->status) && in_array($this->status, ['all', 'draft', 'pending', 'rejected', 'published', 'archived'], true) ? $this->status : 'all';
        $this->search = is_string($this->search) ? mb_substr(trim($this->search), 0, 200) : '';
        $this->page = is_scalar($this->page) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $this->page) ? (int) $this->page : 1;
        $records = Opportunity::query()->when($this->status !== 'all', fn ($query) => $query->where('status', $this->status))
            ->when($this->search !== '', fn ($query) => $query->whereRaw('title ILIKE ?', ['%'.addcslashes($this->search, '\\%_').'%']))
            ->orderByDesc('id')->paginate(20, ['id', 'title', 'status', 'category', 'starts_at', 'occurs_at'], 'page', $this->page)
            ->withPath(static::getUrl())->appends(['status' => $this->status, 'search' => $this->search])->fragment('opportunity-results');

        return ['opportunities' => $records, 'history' => $this->historyTargetId
            ? AdminActionLog::where('target_type', 'opportunity')->where('target_id', $this->historyTargetId)
                ->orderByDesc('id')->limit(20)->get(['action', 'actor_id', 'created_at', 'note'])
            : collect()];
    }
}
