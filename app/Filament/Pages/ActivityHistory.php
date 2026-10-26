<?php

namespace App\Filament\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class ActivityHistory extends Page
{
    protected static ?string $title = 'Activity history';

    protected static ?int $navigationSort = 90;

    protected string $view = 'filament.pages.activity-history';

    #[Url]
    public mixed $search = '';

    #[Url]
    public mixed $action = 'all';

    #[Url]
    public mixed $from = '';

    #[Url]
    public mixed $to = '';

    #[Url]
    public mixed $page = 1;

    #[Locked]
    public ?int $selectedId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function applyFilters(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->page = 1;
        $this->selectedId = null;
        $this->resetValidation();
    }

    public function selectEvent(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(DB::table('admin_action_logs')->where('id', $id)->exists(), 404);
        $this->selectedId = $this->selectedId === $id ? null : $id;
        $this->dispatch('activity-focus', id: 'activity-event-'.$id);
    }

    public function closeEvent(): void
    {
        abort_unless(static::canAccess(), 403);
        $id = $this->selectedId;
        $this->selectedId = null;
        $this->dispatch('activity-focus', id: 'activity-event-'.$id);
    }

    private function details(): ?array
    {
        // Private fields are read only after fresh authorization, never held in public Livewire state.
        abort_unless(static::canAccess(), 403);
        if ($this->selectedId === null) {
            return null;
        }
        $entry = DB::table('admin_action_logs as a')->leftJoin('users as performer', 'performer.id', '=', 'a.performed_by')
            ->where('a.id', $this->selectedId)->first(['a.id', 'a.action', 'a.note', 'a.mentor_message', 'a.target_type',
                'a.target_snapshot', 'performer.name as performed_by']);
        abort_unless($entry, 404);
        $reason = in_array($entry->action, ['account_deactivated', 'opportunity_archived', 'opportunity_deleted', 'mentor_hidden'], true);
        $snapshot = $entry->target_type === 'opportunity' ? json_decode($entry->target_snapshot, true, flags: JSON_THROW_ON_ERROR) : [];

        return ['id' => $entry->id, 'reason' => $reason ? $entry->note : null, 'note' => $reason ? null : $entry->note,
            'mentor_message' => $entry->mentor_message, 'performed_by' => $entry->performed_by,
            'snapshot' => array_intersect_key($snapshot, array_flip(['id', 'title', 'source', 'category', 'occurs_at', 'published_at']))];
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $value)) {
            return '';
        }
        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return $year >= 1900 && checkdate($month, $day, $year) ? $value : '';
    }

    private function normalizeFilters(?Collection $actions = null): bool
    {
        $actions ??= DB::table('admin_action_logs')->distinct()->orderBy('action')->pluck('action');
        $this->search = is_string($this->search) ? mb_substr(trim($this->search), 0, 200) : '';
        $this->action = is_string($this->action) && $actions->contains($this->action) ? $this->action : 'all';
        $this->from = $this->date($this->from);
        $this->to = $this->date($this->to);
        $this->page = is_scalar($this->page) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $this->page) ? (int) $this->page : 1;
        $reversed = $this->from !== '' && $this->to !== '' && $this->from > $this->to;
        if ($reversed) {
            $this->addError('to', 'The end date must be on or after the start date.');
        }

        return $reversed;
    }

    public function activityCards(): array
    {
        abort_unless(static::canAccess(), 403);
        $reversed = $this->normalizeFilters();

        // This projection deliberately excludes notes, snapshots, credentials and message bodies.
        $base = DB::table('admin_action_logs as a')->leftJoin('users as actor', 'actor.id', '=', 'a.actor_id')
            ->leftJoin('users as target', 'target.id', '=', 'a.target_user_id')
            ->leftJoin('mentor_invitations as invitation', 'invitation.id', '=', 'a.invitation_id')
            ->leftJoin('opportunities as opportunity', fn ($q) => $q->on('opportunity.id', '=', 'a.target_id')->where('a.target_type', 'opportunity'))
            ->select(['a.id', 'a.action', 'a.created_at', 'actor.name as actor_name', 'actor.email as actor_email', 'a.target_label as retained_label'])
            ->selectRaw("CASE WHEN a.target_type = 'opportunity' THEN
                CASE WHEN opportunity.id IS NULL THEN 'Deleted opportunity: ' || a.target_label ELSE 'Opportunity: ' || opportunity.title END
                WHEN a.invitation_id IS NOT NULL THEN 'Mentor invitation: ' || invitation.full_name || ' (' || invitation.email || ')'
                ELSE 'User: ' || target.name || ' (' || target.email || ')' END as target_label")
            ->selectRaw("replace(a.action, '_', ' ') as action_search");
        $query = DB::query()->fromSub($base, 'history')->when($reversed, fn ($q) => $q->whereRaw('false'))
            ->when($this->action !== 'all', fn ($q) => $q->where('action', $this->action))
            ->when($this->from !== '', fn ($q) => $q->where('created_at', '>=', Carbon::parse($this->from, 'Europe/Belgrade')->startOfDay()->utc()))
            ->when($this->to !== '', fn ($q) => $q->where('created_at', '<', Carbon::parse($this->to, 'Europe/Belgrade')->startOfDay()->addDay()->utc()))
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes($this->search, '\\%_').'%';
                $q->where(fn ($q) => $q->whereRaw('actor_name ILIKE ?', [$term])->orWhereRaw('actor_email ILIKE ?', [$term])
                    ->orWhereRaw('action ILIKE ?', [$term])->orWhereRaw('action_search ILIKE ?', [$term])
                    ->orWhereRaw('target_label ILIKE ?', [$term])->orWhereRaw('retained_label ILIKE ?', [$term]));
            });
        $entries = $query->orderByDesc('created_at')->orderByDesc('id')->paginate(20, ['*'], 'page', $this->page)
            ->withPath(static::getUrl())->appends(['search' => $this->search, 'action' => $this->action, 'from' => $this->from, 'to' => $this->to])->fragment('activity-results');
        $entries->through(fn ($entry) => ['id' => $entry->id, 'actor' => $entry->actor_name, 'actor_email' => $entry->actor_email,
            'action' => ucfirst(str_replace('_', ' ', $entry->action)), 'target' => $entry->target_label,
            'time' => Carbon::parse($entry->created_at)->setTimezone('Europe/Belgrade')->format('Y-m-d H:i:s P'),
            'datetime' => Carbon::parse($entry->created_at)->utc()->toIso8601String()]);

        return ['entries' => $entries, 'selected' => $this->details()];
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $actions = DB::table('admin_action_logs')->distinct()->orderBy('action')->pluck('action');
        $this->normalizeFilters($actions);

        return ['actionOptions' => $actions->map(fn ($action) => ['id' => $action, 'name' => ucfirst(str_replace('_', ' ', $action))])
            ->prepend(['id' => 'all', 'name' => 'All actions'])->all()];
    }
}
