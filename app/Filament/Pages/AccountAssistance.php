<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Accounts\ChangeLoginEmail;
use App\Services\Accounts\ManualPasswordRecovery;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class AccountAssistance extends Page
{
    protected string $view = 'filament.pages.account-assistance';

    public string $targetEmail = '';

    public string $newEmail = '';

    #[Locked]
    public ?string $statusMessage = null;

    public bool $identityChecked = false;

    public string $note = '';

    #[Locked]
    public ?string $recoveryUrl = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->fresh()?->isAdministrator() ?? false;
    }

    public function issueRecovery(): void
    {
        $this->recoveryUrl = null;
        $this->validate(['targetEmail' => 'required|email|max:255', 'identityChecked' => 'accepted', 'note' => 'nullable|string|max:1000']);
        $target = User::where('email', strtolower(trim($this->targetEmail)))->first();
        if (! $target) {
            $this->addError('targetEmail', 'No account matches that login email.');

            return;
        }
        $this->recoveryUrl = app(ManualPasswordRecovery::class)->issue($target, $this->identityChecked, $this->note ?: null);
        $this->identityChecked = false;
        $this->note = '';
    }

    public function changeLoginEmail(): void
    {
        $this->recoveryUrl = null;
        $this->statusMessage = null;
        $this->validate(['targetEmail' => 'required|email|max:255', 'newEmail' => 'required|email|max:255', 'identityChecked' => 'accepted', 'note' => 'nullable|string|max:1000']);
        $target = User::where('email', strtolower(trim($this->targetEmail)))->first();
        if (! $target) {
            $this->addError('targetEmail', 'No account matches that login email.');

            return;
        }
        try {
            app(ChangeLoginEmail::class)->execute($target, $this->newEmail, $this->identityChecked, $this->note ?: null);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key === 'new_email' ? 'newEmail' : $key, $messages[0]);
            }

            return;
        }
        $this->statusMessage = 'Login email updated. All previous sessions and recovery links have ended. Private contact email and role are unchanged.';
        $this->targetEmail = strtolower(trim($this->newEmail));
        $this->newEmail = '';
        $this->identityChecked = false;
        $this->note = '';
    }
}
