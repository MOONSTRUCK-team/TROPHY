<?php

namespace App\Filament\Pages;

use App\Enums\MentorApprovalStatus;
use App\Models\MentorProfile;
use App\Services\Mentors\ManageMentorVisibility;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Mentors\ReviewMentorProfile;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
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

    #[Locked]
    public ?int $reviewedProfileId = null;

    #[Locked]
    public ?int $reviewedVersion = null;

    #[Locked]
    public array $reviewedProfile = [];

    #[Locked]
    public ?string $statusMessage = null;

    public string $internalNote = '';

    public string $mentorMessage = '';

    #[Locked]
    public ?string $confirmingAction = null;

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function reviewProfile(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $snapshot = app(ReviewMentorProfile::class)->snapshot(auth()->user(), $id, (int) session('credential_version'));
        $this->reviewedProfile = $snapshot;
        $this->reviewedProfileId = $snapshot['id'];
        $this->reviewedVersion = $snapshot['content_version'];
        $this->internalNote = '';
        $this->mentorMessage = '';
        $this->confirmingAction = null;
        $this->statusMessage = null;
        $this->resetValidation();
    }

    public function approve(): void
    {
        $this->performAction('approve');
    }

    public function requestChanges(): void
    {
        $this->performAction('requestChanges');
    }

    public function confirmRejection(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->confirmingAction = 'reject';
    }

    public function reject(): void
    {
        abort_unless($this->confirmingAction === 'reject', 422);
        $this->performAction('reject');
    }

    public function reopen(): void
    {
        $this->performAction('reopen');
    }

    public function confirmHide(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->confirmingAction = 'hide';
    }

    public function hide(): void
    {
        abort_unless($this->confirmingAction === 'hide', 422);
        $this->performAction('hide');
    }

    public function show(): void
    {
        $this->performAction('show');
    }

    public function cancelConfirmation(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->confirmingAction = null;
    }

    private function performAction(string $action): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        $this->resetValidation();
        if ($this->reviewedProfileId === null || $this->reviewedVersion === null) {
            $this->addError('profile', 'Select a profile and review its current information before deciding.');

            return;
        }
        try {
            $profile = MentorProfile::findOrFail($this->reviewedProfileId);
            $review = app(ReviewMentorProfile::class);
            $visibility = app(ManageMentorVisibility::class);
            $actor = auth()->user();
            $credentials = (int) session('credential_version');
            $note = $this->internalNote ?: null;
            match ($action) {
                'approve' => $review->approve($actor, $profile, $this->reviewedVersion, $credentials, $note),
                'requestChanges' => $review->requestChanges($actor, $profile, $this->reviewedVersion, $credentials, $this->mentorMessage, $note),
                'reject' => $review->reject($actor, $profile, $this->reviewedVersion, $credentials, $this->mentorMessage ?: null, $note),
                'reopen' => $review->reopen($actor, $profile, $this->reviewedVersion, $credentials, $note),
                'hide' => $visibility->hide($actor, $profile, $this->reviewedVersion, $credentials, $this->mentorMessage, $note),
                'show' => $visibility->show($actor, $profile, $this->reviewedVersion, $credentials, $note),
                default => throw new \InvalidArgumentException('Unsupported review action.'),
            };
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError(match ($field) {
                    'note' => 'internalNote', 'mentor_message' => 'mentorMessage', default => $field,
                }, $messages[0]);
            }

            return;
        }
        $this->reviewProfile($this->reviewedProfileId);
        $this->statusMessage = match ($action) {
            'approve' => 'Approval recorded. The mentor can see the saved decision in their account. Email submission is tracked separately.',
            'requestChanges' => 'Changes requested. The mentor can read your message in their account. Email submission is tracked separately.',
            'reject' => 'Rejection recorded. An administrator must reopen review before the mentor can resubmit. Email submission is tracked separately.',
            'reopen' => 'Review reopened. The mentor must select Save profile when eligible to enter review again. This does not approve or publish the profile.',
            'hide' => 'Profile hidden. The mentor can read your explanation in their account. Saving or changing consent cannot remove this restriction.',
            'show' => 'Administrator restriction removed. Public display still requires an active verified account, approval, completeness and current public-display consent.',
        };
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
        $profiles->appends(['tab' => $this->tab, 'filters' => $this->filters]);

        return ['profiles' => $profiles, 'filterOptions' => self::FILTERS];
    }
}
