<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Administration\ManageAccountStatus;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class Users extends Page
{
    protected static ?string $title = 'Users';

    protected string $view = 'filament.pages.users';

    #[Locked]
    public ?int $selectedId = null;

    #[Locked]
    public ?string $selectedName = null;

    #[Locked]
    public ?string $message = null;

    public string $reason = '';

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function selectUser(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $user = User::findOrFail($id, ['id', 'name']);
        $this->selectedId = $user->id;
        $this->selectedName = $user->name;
        $this->reason = '';
        $this->message = null;
        $this->resetValidation();
        $this->dispatch('user-focus', id: 'user-confirm-heading');
    }

    public function cancel(): void
    {
        abort_unless(static::canAccess(), 403);
        $id = $this->selectedId;
        $this->reset('selectedId', 'selectedName', 'reason');
        $this->resetValidation();
        $this->dispatch('user-focus', id: 'user-action-'.$id);
    }

    public function deactivate(): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->selectedId, 422);
        try {
            app(ManageAccountStatus::class)->deactivate(auth()->user(), User::findOrFail($this->selectedId),
                (int) session('credential_version'), $this->reason);
            $this->cancel();
            $this->message = 'Account deactivated. Active sessions and recovery credentials were revoked.';
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }
        }
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);

        return ['users' => User::orderBy('name')->orderBy('id')->paginate(20, ['id', 'name', 'email', 'role', 'status'])];
    }
}
