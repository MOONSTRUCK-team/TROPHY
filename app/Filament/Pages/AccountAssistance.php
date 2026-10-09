<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Accounts\ManualPasswordRecovery;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

class AccountAssistance extends Page
{
    protected string $view = 'filament.pages.account-assistance';

    public string $targetEmail = '';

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
        }$this->recoveryUrl = app(ManualPasswordRecovery::class)->issue($target, $this->identityChecked, $this->note ?: null);
        $this->identityChecked = false;
        $this->note = '';
    }
}
