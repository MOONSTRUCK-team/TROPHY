<?php

namespace App\Filament\Pages;

use App\Enums\OpportunityStatus;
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

    public array $form = ['title' => '', 'category' => '', 'description' => '', 'source' => '', 'occurs_at' => '', 'external_link' => ''];

    public string $internalNote = '';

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
        $this->reset('form', 'internalNote', 'selectedId', 'selectedVersion', 'snapshot', 'confirmingAction', 'statusMessage');
        $this->resetValidation();
    }

    public function selectOpportunity(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $record = Opportunity::find($id);
        if (! $record) {
            $this->addError('opportunity', OpportunityLifecycle::STALE_MESSAGE);

            return;
        }
        $this->loadRecord($record);
    }

    private function loadRecord(Opportunity $record): void
    {
        $this->selectedId = $record->id;
        $this->selectedVersion = $record->content_version;
        $this->snapshot = ['title' => $record->title, 'status' => $record->status->value,
            'published_at' => $record->published_at?->timezone('Europe/Belgrade')->format('Y-m-d H:i:s T')];
        $this->form = $record->only(['title', 'category', 'description', 'source', 'external_link']);
        $this->form['occurs_at'] = $record->occurs_at->timezone('Europe/Belgrade')->format('Y-m-d\TH:i:s');
        $this->internalNote = '';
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
            // Leave invalid dates to the lifecycle's complete field validator.
            if (Validator::make(['date' => $data['occurs_at'] ?? null], ['date' => 'required|date'])->passes()) {
                $data['occurs_at'] = Carbon::parse($data['occurs_at'], 'Europe/Belgrade')->utc()->toIso8601String();
            }
            $record = app(OpportunityLifecycle::class)->saveDraft(auth()->user(), $data,
                (int) session('credential_version'), $this->selectedId ? $this->selectedRecord() : null,
                $this->selectedVersion, $this->internalNote);
            $this->loadRecord($record);
            $this->statusMessage = 'Draft saved. It is private until you confirm Publish.';
        } catch (ValidationException $e) {
            $this->showErrors($e);
        }
    }

    public function confirmPublish(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->confirmingAction = 'publish';
    }

    public function cancelConfirmation(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->confirmingAction = null;
        $this->resetValidation();
    }

    public function publish(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->confirmingAction === 'publish', 422);
        $this->statusMessage = null;
        $this->resetValidation();
        try {
            $record = app(OpportunityLifecycle::class)->publish(auth()->user(), $this->selectedRecord(),
                $this->selectedVersion ?? 0, (int) session('credential_version'), $this->internalNote);
            $this->loadRecord($record);
            $this->statusMessage = 'Published on '.$this->snapshot['published_at'].'.';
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
        $this->status = is_string($this->status) && in_array($this->status, ['all', 'draft', 'published', 'archived'], true) ? $this->status : 'all';
        $this->search = is_string($this->search) ? mb_substr(trim($this->search), 0, 200) : '';
        $this->page = is_scalar($this->page) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $this->page) ? (int) $this->page : 1;
        $records = Opportunity::query()->when($this->status !== 'all', fn ($query) => $query->where('status', $this->status))
            ->when($this->search !== '', fn ($query) => $query->whereRaw('title ILIKE ?', ['%'.addcslashes($this->search, '\\%_').'%']))
            ->orderByDesc('id')->paginate(20, ['id', 'title', 'status', 'category', 'occurs_at'], 'page', $this->page)
            ->withPath(static::getUrl())->appends(['status' => $this->status, 'search' => $this->search])->fragment('opportunity-results');

        return ['opportunities' => $records];
    }
}
