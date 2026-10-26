<?php

namespace App\Filament\Pages;

use App\Enums\MentorApprovalStatus;
use App\Services\Mentors\MentorProfileCompleteness;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

class MentorReviews extends Page
{
    protected static ?string $title = 'Mentors';

    protected string $view = 'filament.pages.mentor-reviews';

    // Query values remain untrusted until normalized, including nested/array input.
    #[Url]
    public mixed $tab = 'waiting';

    #[Url]
    public mixed $filters = [];

    #[Url]
    public mixed $page = 1;

    public const FILTERS = [
        'approval' => ['draft' => 'Draft', 'pending' => 'Pending review', 'changes_requested' => 'Changes requested', 'rejected' => 'Rejected', 'approved' => 'Approved'],
        'consent' => ['current' => 'Consent recorded', 'missing' => 'Consent not given', 'withdrawn' => 'Consent withdrawn', 'outdated' => 'Consent needs renewal'],
        'visibility' => ['hidden' => 'Hidden by administrator', 'unrestricted' => 'No administrator restriction'],
        'joining' => ['self_registration' => 'Self registration', 'invitation' => 'Invitation', 'admin_created' => 'Administrator created'],
        'lifecycle' => ['none' => 'No invitation or activation', 'awaiting_acceptance' => 'Awaiting acceptance', 'accepted' => 'Invitation accepted', 'awaiting_activation' => 'Awaiting activation', 'activated' => 'Activated', 'expired' => 'Link expired', 'cancelled' => 'Link cancelled'],
        'transport' => ['none' => 'No email attempt recorded', 'queued' => 'Queued', 'submitted' => 'Submitted to mail server', 'failed' => 'Failed', 'cancelled' => 'Cancelled (obsolete)'],
    ];

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->normalizeWorkspace();
    }

    public static function workspaceState(mixed $tab, mixed $filters, mixed $page): array
    {
        $safe = [];
        foreach (self::FILTERS as $axis => $options) {
            $value = is_array($filters) ? ($filters[$axis] ?? null) : null;
            if (is_string($value) && array_key_exists($value, $options)) {
                $safe[$axis] = $value;
            }
        }

        return [
            'tab' => is_string($tab) && $tab === 'all' ? 'all' : 'waiting',
            'filters' => $safe,
            'page' => is_scalar($page) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $page) ? (int) $page : 1,
        ];
    }

    private function normalizeWorkspace(): void
    {
        $state = static::workspaceState($this->tab, $this->filters, $this->page);
        $this->tab = $state['tab'];
        $this->filters = $state['filters'];
        $this->page = $state['page'];
    }

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $this->normalizeWorkspace();

        // Derive each axis separately in SQL so filtering precedes bounded pagination.
        $latestLink = DB::table('mentor_invitations as i')
            ->whereColumn('i.mentor_profile_id', 'p.id')->orderByDesc('i.id')->limit(1);
        $lifecycle = (clone $latestLink)->selectRaw("CASE
            WHEN i.cancelled_at IS NOT NULL THEN 'cancelled'
            WHEN i.activated_at IS NOT NULL THEN 'activated'
            WHEN i.accepted_at IS NOT NULL THEN 'accepted'
            WHEN i.expires_at <= ? THEN 'expired'
            WHEN i.purpose = 'activation' THEN 'awaiting_activation'
            ELSE 'awaiting_acceptance' END", [now()]);
        $transport = DB::table('mentor_mail_attempts as m')
            ->leftJoin('mentor_invitations as mi', 'mi.id', '=', 'm.invitation_id')
            ->where(function ($query) {
                $query->whereColumn('m.mentor_profile_id', 'p.id')
                    ->orWhereColumn('mi.mentor_profile_id', 'p.id');
            })
            // Pending-review emails go to administrators, not this mentor.
            ->where('m.event_type', '!=', 'pending_review')
            ->whereColumn('m.recipient', 'u.email')
            ->where(function ($query) {
                $query->whereNull('m.invitation_id')->orWhereColumn('m.generation', 'mi.generation');
            })
            ->orderByDesc('m.created_at')->orderByDesc('m.id')->limit(1)->select('m.status');
        $base = DB::table('mentor_profiles as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->select(['p.id', 'p.full_name', 'p.organization', 'p.updated_at', 'p.submitted_at',
                'p.approval_status as approval', 'p.joining_path as joining'])
            ->selectRaw("CASE WHEN p.consent_withdrawn_at IS NOT NULL THEN 'withdrawn'
                WHEN p.public_consent_at IS NULL THEN 'missing'
                WHEN p.consent_text_version = ? THEN 'current' ELSE 'outdated' END as consent", [MentorProfileCompleteness::CONSENT_TEXT_VERSION])
            ->selectRaw("CASE WHEN p.hidden_at IS NULL THEN 'unrestricted' ELSE 'hidden' END as visibility")
            ->selectSub($lifecycle, 'lifecycle')->selectSub($transport, 'transport');
        $query = DB::query()->fromSub($base, 'workspace');
        if ($this->tab === 'waiting') {
            $query->where('approval', MentorApprovalStatus::Pending->value);
        } else {
            foreach ($this->filters as $axis => $value) {
                $value === 'none' ? $query->whereNull($axis) : $query->where($axis, $value);
            }
        }
        $profiles = $query->when($this->tab === 'waiting',
            fn ($query) => $query->orderBy('submitted_at'),
            fn ($query) => $query->orderBy('full_name'))
            ->orderBy('id')->paginate(20, ['*'], 'page', $this->page);
        $profiles->appends(['tab' => $this->tab, 'filters' => $this->filters])->fragment('mentor-results');

        return ['profiles' => $profiles, 'filterOptions' => self::FILTERS];
    }
}
