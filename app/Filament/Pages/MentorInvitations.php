<?php

namespace App\Filament\Pages;

use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Services\Mentors\ManageMentorInvitation;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class MentorInvitations extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Mentor invitations';

    protected string $view = 'filament.pages.mentor-invitations';

    public string $fullName = '';

    public string $email = '';

    public string $internalNote = '';

    #[Locked]
    public ?string $statusMessage = null;

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function issue(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        $this->resetValidation();
        try {
            $invitation = app(ManageMentorInvitation::class)->issue(auth()->user(), $this->email,
                $this->fullName, (int) session('credential_version'), $this->internalNote ?: null);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError(match ($field) {
                    'full_name' => 'fullName', 'note' => 'internalNote', default => $field,
                }, $messages[0]);
            }

            return;
        }
        $this->fullName = '';
        $this->email = '';
        $this->internalNote = '';
        $this->statusMessage = 'Invitation #'.$invitation->id.' saved. Email submission is tracked separately. No account has been created or approved.';
    }

    public function regenerate(int $id, int $generation, bool $confirmed = false): void
    {
        $this->changeInvitation($id, $generation, $confirmed, 'regenerate');
    }

    public function resend(int $id, int $generation, bool $confirmed = false): void
    {
        $this->changeInvitation($id, $generation, $confirmed, 'resend');
    }

    public function cancel(int $id, int $generation, bool $confirmed = false): void
    {
        $this->changeInvitation($id, $generation, $confirmed, 'cancel');
    }

    private function changeInvitation(int $id, int $generation, bool $confirmed, string $action): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        $this->resetValidation();
        try {
            app(ManageMentorInvitation::class)->$action(auth()->user(), MentorInvitation::findOrFail($id),
                $generation, (int) session('credential_version'), $confirmed);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }
        $this->statusMessage = $action === 'cancel'
            ? 'Invitation #'.$id.' cancelled. Its unused links cannot be accepted.'
            : 'Invitation #'.$id.' regenerated and queued for email. Every previous link is invalid. The new link is valid for 14 days; submission is tracked separately.';
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $invitations = MentorInvitation::where('purpose', 'invitation')->orderByDesc('id')->get();
        $attempts = MentorMailAttempt::whereIn('invitation_id', $invitations->modelKeys())
            ->where('event_type', 'invitation')->orderByDesc('created_at')->orderByDesc('id')->get();

        return ['invitations' => $invitations->map(function ($invitation) use ($attempts) {
            $attempt = $attempts->first(fn ($entry) => $entry->invitation_id === $invitation->id
                && $entry->generation === $invitation->generation && $entry->recipient === $invitation->email);

            return [
                'record' => $invitation,
                'lifecycle' => match (true) {
                    $invitation->cancelled_at !== null => 'Cancelled',
                    $invitation->accepted_at !== null => 'Accepted',
                    $invitation->expires_at->lte(now()) => 'Expired',
                    default => 'Awaiting acceptance',
                },
                'transport' => match ($attempt?->status) {
                    'queued' => 'Queued', 'submitted' => 'Submitted to mail server',
                    'failed' => 'Failed', 'cancelled' => 'Cancelled (obsolete)',
                    default => 'No email attempt recorded',
                },
            ];
        })];
    }
}
