<?php

namespace App\Filament\Pages;

use App\Models\MentorProfile;
use App\Models\StartupProfile;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Administration\CreateAdministrator;
use App\Services\Administration\ManageAccountStatus;
use App\Services\Mentors\MentorProfileCompleteness;
use App\Services\Profiles\ProfileCompleteness;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class Users extends Page
{
    protected static ?string $title = 'Users';

    protected string $view = 'filament.pages.users';

    #[Url]
    public mixed $role = 'all';

    #[Url]
    public mixed $status = 'all';

    #[Url]
    public mixed $search = '';

    #[Url]
    public mixed $page = 1;

    #[Locked]
    public ?int $selectedId = null;

    #[Locked]
    public ?string $selectedName = null;

    #[Locked]
    public ?string $selectedStatus = null;

    #[Locked]
    public ?string $message = null;

    public string $reason = '';

    public array $administrator = ['name' => '', 'email' => '', 'institution' => '', 'password' => '', 'password_confirmation' => ''];

    public function createAdministrator(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->resetValidation();
        try {
            app(CreateAdministrator::class)->execute(auth()->user(), $this->administrator, (int) session('credential_version'));
            $this->reset('administrator');
            $this->message = 'Administrator created. They can sign in and review mentors and opportunities across institutions.';
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError('administrator.'.$field, $messages[0]);
            }
        }
    }

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function selectUser(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        $user = User::findOrFail($id, ['id', 'name', 'status']);
        $this->selectedId = $user->id;
        $this->selectedName = $user->name;
        $this->selectedStatus = $user->status->value;
        $this->reason = '';
        $this->message = null;
        $this->resetValidation();
        $this->dispatch('user-focus', id: 'user-confirm-heading');
    }

    public function cancel(): void
    {
        abort_unless(static::canAccess(), 403);
        $id = $this->selectedId;
        $this->reset('selectedId', 'selectedName', 'selectedStatus', 'reason');
        $this->resetValidation();
        $this->dispatch('user-focus', id: 'user-action-'.$id);
    }

    public function deactivate(): void
    {
        $this->performStatusChange(false);
    }

    public function restore(): void
    {
        $this->performStatusChange(true);
    }

    private function performStatusChange(bool $restore): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless($this->selectedId && $this->selectedStatus === ($restore ? 'inactive' : 'active'), 422);
        $this->resetValidation();
        $this->message = null;
        try {
            $service = app(ManageAccountStatus::class);
            $target = User::findOrFail($this->selectedId);
            if ($restore) {
                $service->restore(auth()->user(), $target, (int) session('credential_version'));
            } else {
                $service->deactivate(auth()->user(), $target, (int) session('credential_version'), $this->reason);
            }
            $this->cancel();
            $this->message = $restore ? 'Account restored. A fresh login is required; mentor and request rules still apply.'
                : 'Account deactivated. Active sessions and recovery credentials were revoked.';
        } catch (ValidationException $exception) {
            foreach ($exception->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }
        }
    }

    public function applyFilters(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->page = 1;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $this->role = is_string($this->role) && in_array($this->role, ['all', 'student', 'startup', 'mentor', 'administrator'], true) ? $this->role : 'all';
        $this->status = is_string($this->status) && in_array($this->status, ['all', 'active', 'inactive', 'invited', 'suspended'], true) ? $this->status : 'all';
        $this->search = is_string($this->search) ? mb_substr(trim($this->search), 0, 200) : '';
        $this->page = is_scalar($this->page) && preg_match('/^[1-9][0-9]{0,5}$/D', (string) $this->page) ? (int) $this->page : 1;
        $base = DB::table('users as u')
            ->leftJoin('student_profiles as s', fn ($q) => $q->on('s.user_id', '=', 'u.id')->where('u.role', 'student'))
            ->leftJoin('startup_profiles as t', fn ($q) => $q->on('t.user_id', '=', 'u.id')->where('u.role', 'startup'))
            ->leftJoin('mentor_profiles as m', fn ($q) => $q->on('m.user_id', '=', 'u.id')->where('u.role', 'mentor'))
            ->select(['u.id', 'u.email', 'u.role', 'u.status', 'u.institution'])
            ->selectRaw("COALESCE(NULLIF(trim(s.full_name), ''), NULLIF(trim(t.full_name), ''), NULLIF(trim(m.full_name), ''), u.name) as name");
        $users = DB::query()->fromSub($base, 'workspace')
            ->when($this->role !== 'all', fn ($q) => $q->where('role', $this->role))
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->when($this->search !== '', function ($q) {
                $term = '%'.addcslashes($this->search, '\\%_').'%';
                $q->where(fn ($q) => $q->whereRaw('name ILIKE ?', [$term])->orWhereRaw('email ILIKE ?', [$term]));
            })->orderByRaw('lower(name)')->orderBy('id')->paginate(20, ['*'], 'page', $this->page)
            ->withPath(static::getUrl())->appends(['role' => $this->role, 'status' => $this->status, 'search' => $this->search])->fragment('user-results');
        $requesterCompleteness = app(ProfileCompleteness::class);
        $mentorCompleteness = app(MentorProfileCompleteness::class);
        // Load completeness inputs only for this bounded page, and pass only the
        // final six public-to-administration list fields across the view boundary.
        $ids = $users->pluck('id');
        $students = StudentProfile::whereIn('user_id', $ids)->get(array_merge(['id', 'user_id'], array_keys($requesterCompleteness->fields(false))))->keyBy('user_id');
        $startups = StartupProfile::with('industryDomains')->whereIn('user_id', $ids)->get(array_merge(['id', 'user_id'], $requesterCompleteness->storageFields(true)))->keyBy('user_id');
        $mentors = MentorProfile::whereIn('user_id', $ids)->get(array_merge(['id', 'user_id'], array_keys($mentorCompleteness->rules(true))))->keyBy('user_id');
        $users->through(function ($user) use ($students, $startups, $mentors, $requesterCompleteness, $mentorCompleteness) {
            $profile = match ($user->role) {
                'student' => $students->get($user->id), 'startup' => $startups->get($user->id),
                'mentor' => $mentors->get($user->id), default => null,
            };
            $complete = $profile && ($user->role === 'mentor' ? $mentorCompleteness->isComplete($profile) : $requesterCompleteness->isComplete($profile));

            return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role,
                'status' => $user->status, 'institution' => $user->institution, 'completeness' => $user->role === 'administrator' ? 'N/A' : ($complete ? 'Complete' : 'Incomplete')];
        });

        return ['users' => $users];
    }
}
