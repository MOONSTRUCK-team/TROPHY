<?php

namespace App\Filament\Pages;

use App\Enums\MentorApprovalStatus;
use App\Models\MentorProfile;
use App\Services\Mentors\ReviewMentorProfile;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class MentorReviews extends Page
{
    protected static ?string $title = 'Mentor reviews';

    protected string $view = 'filament.pages.mentor-reviews';

    #[Locked]
    public ?int $reviewedProfileId = null;

    #[Locked]
    public ?int $reviewedVersion = null;

    #[Locked]
    public array $reviewedProfile = [];

    #[Locked]
    public ?string $statusMessage = null;

    public string $internalNote = '';

    public static function canAccess(): bool
    {
        return auth()->user()?->fresh()?->isAdministrator() ?? false;
    }

    public function reviewProfile(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $snapshot = app(ReviewMentorProfile::class)->snapshot(auth()->user(), $id, (int) session('credential_version'));
        $this->reviewedProfile = $snapshot;
        $this->reviewedProfileId = $snapshot['id'];
        $this->reviewedVersion = $snapshot['content_version'];
        $this->internalNote = '';
        $this->statusMessage = null;
        $this->resetValidation();
    }

    public function approve(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        $this->resetValidation();
        $this->validate(['internalNote' => ['nullable', 'string', 'max:1000']]);
        if ($this->reviewedProfileId === null || $this->reviewedVersion === null) {
            $this->addError('profile', 'Select a profile and review its current information before deciding.');

            return;
        }
        try {
            $profile = MentorProfile::findOrFail($this->reviewedProfileId);
            app(ReviewMentorProfile::class)->approve(auth()->user(), $profile, $this->reviewedVersion, (int) session('credential_version'), $this->internalNote ?: null);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field === 'note' ? 'internalNote' : $field, $messages[0]);
            }

            return;
        }
        $this->reviewProfile($this->reviewedProfileId);
        $this->statusMessage = 'Approval recorded. The mentor can see the saved decision in their account. Email submission is tracked separately.';
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return [
            'pendingProfiles' => MentorProfile::where('approval_status', MentorApprovalStatus::Pending)
                ->orderBy('submitted_at')->orderBy('id')->get(['id', 'full_name', 'organization', 'approval_status', 'updated_at']),
        ];
    }
}
