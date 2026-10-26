<?php

namespace App\Filament\Pages;

use App\Models\MentorProfile;
use App\Services\Mentors\ManageMentorVisibility;
use App\Services\Mentors\ReviewMentorProfile;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class MentorReview extends Page
{
    protected static ?string $title = 'Mentor review';

    protected static ?string $slug = 'mentor-review/{profile}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.mentor-review';

    #[Locked]
    public int $routeProfileId;

    #[Url]
    public mixed $tab = 'waiting';

    #[Url]
    public mixed $filters = [];

    #[Url]
    public mixed $page = 1;

    public function mount(string $profile): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $profile), 404);
        $this->routeProfileId = (int) $profile;
        $this->reviewProfile($this->routeProfileId);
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
        abort_unless(static::canAccess() && $id === $this->routeProfileId, 403);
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
        $state = MentorReviews::workspaceState($this->tab, $this->filters, $this->page);
        $this->tab = $state['tab'];
        $this->filters = $state['filters'];
        $this->page = $state['page'];

        return ['returnUrl' => MentorReviews::getUrl($state).'#mentor-results'];
    }
}
