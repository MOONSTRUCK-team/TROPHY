<?php

namespace App\Filament\Pages;

use App\Services\MentorshipRequests\AdminMentorshipRequestProjection;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

class MentorshipRequests extends Page
{
    protected static ?string $title = 'Mentorship requests';

    protected string $view = 'filament.pages.mentorship-requests';

    #[Url]
    public mixed $status = 'all';

    #[Url]
    public mixed $search = '';

    #[Url]
    public mixed $page = 1;

    public static function canAccess(): bool
    {
        $user = auth()->user()?->fresh();

        return $user?->isAdministrator() && $user->credential_version === (int) session('credential_version');
    }

    public function applyFilters(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->page = 1;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $data = app(AdminMentorshipRequestProjection::class)->browse(auth()->user(), (int) session('credential_version'), $this->status, $this->search, $this->page);
        foreach ($data['state'] as $key => $value) {
            $this->$key = $value;
        }
        $data['requests']->withPath(static::getUrl())->appends($data['state'])->fragment('request-results');

        return $data;
    }
}
