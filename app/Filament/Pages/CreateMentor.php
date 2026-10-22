<?php

namespace App\Filament\Pages;

use App\Models\ExpertiseArea;
use App\Models\IndustryDomain;
use App\Models\MentorInvitation;
use App\Models\MentorMailAttempt;
use App\Models\SupportType;
use App\Services\Mentors\CreateMentorAccount;
use App\Services\Mentors\ManageMentorInvitation;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CreateMentor extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Create mentor';

    protected string $view = 'filament.pages.create-mentor';

    public string $fullName = '';

    public string $email = '';

    public array $profile = ['expertise_areas' => [], 'industry_domains' => [], 'support_types' => [], 'availability' => 'available'];

    public string $internalNote = '';

    #[Locked]
    public ?string $statusMessage = null;

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function create(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        $this->resetValidation();
        $prefill = $this->profile;
        if (array_key_exists('contact_email', $prefill) && is_string($prefill['contact_email']) && trim($prefill['contact_email']) === '') {
            unset($prefill['contact_email']);
        }
        try {
            $invitation = app(CreateMentorAccount::class)->execute(auth()->user(), array_replace($prefill, [
                'full_name' => $this->fullName, 'email' => $this->email, 'internal_notes' => $this->internalNote ?: null,
            ]), (int) session('credential_version'));
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError(match ($field) {
                    'full_name' => 'fullName', 'email' => 'email', 'internal_notes' => 'internalNote', default => 'profile.'.$field,
                }, $messages[0]);
            }

            return;
        }
        $this->reset('fullName', 'email', 'profile', 'internalNote');
        $this->statusMessage = 'Mentor created. Activation #'.$invitation->id.' is saved and email submission is tracked separately. The account is Invited and the profile remains private until the mentor activates, checks and completes it, and gives public-display consent.';
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $activations = MentorInvitation::where('purpose', 'activation')->orderByDesc('id')->get();
        $attempts = MentorMailAttempt::whereIn('invitation_id', $activations->modelKeys())->where('event_type', 'activation')
            ->orderByDesc('created_at')->orderByDesc('id')->get();

        return [
            'expertiseChoices' => ExpertiseArea::where('active', true)->orderBy('name')->get(),
            'industryChoices' => IndustryDomain::where('active', true)->orderBy('name')->get(),
            'supportChoices' => SupportType::where('active', true)->orderBy('name')->get(),
            'activations' => $activations->map(function ($activation) use ($attempts) {
                $attempt = $attempts->first(fn ($entry) => $entry->invitation_id === $activation->id
                    && $entry->generation === $activation->generation && $entry->recipient === $activation->email);

                return [
                    'record' => $activation,
                    'lifecycle' => match (true) {
                        $activation->cancelled_at !== null => 'Cancelled', $activation->activated_at !== null => 'Activated',
                        $activation->expires_at->lte(now()) => 'Expired', default => 'Awaiting activation',
                    },
                    'transport' => match ($attempt?->status) {
                        'queued' => 'Queued', 'submitted' => 'Submitted to mail server', 'failed' => 'Failed',
                        'cancelled' => 'Cancelled (obsolete)', default => 'No email attempt recorded',
                    },
                ];
            }),
        ];
    }

    public function regenerate(int $id, int $generation, bool $confirmed = false): void
    {
        $this->changeActivation($id, $generation, $confirmed, 'regenerate');
    }

    public function resend(int $id, int $generation, bool $confirmed = false): void
    {
        $this->changeActivation($id, $generation, $confirmed, 'resend');
    }

    public function cancel(int $id, int $generation, bool $confirmed = false): void
    {
        $this->changeActivation($id, $generation, $confirmed, 'cancel');
    }

    private function changeActivation(int $id, int $generation, bool $confirmed, string $action): void
    {
        abort_unless(static::canAccess(), 403);
        $this->statusMessage = null;
        $this->resetValidation();
        try {
            app(ManageMentorInvitation::class)->$action(auth()->user(), MentorInvitation::where('purpose', 'activation')->findOrFail($id),
                $generation, (int) session('credential_version'), $confirmed);
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }
        $this->statusMessage = $action === 'cancel'
            ? 'Activation #'.$id.' cancelled. Its unused links cannot activate the account.'
            : 'Activation #'.$id.' regenerated and queued for email. Every previous link is invalid. The new link is valid for 14 days; submission is tracked separately.';
    }
}
