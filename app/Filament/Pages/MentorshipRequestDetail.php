<?php

namespace App\Filament\Pages;

use App\Services\MentorshipRequests\AdminMentorshipRequestProjection;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

class MentorshipRequestDetail extends Page
{
    protected static ?string $title = 'Mentorship request detail';

    protected static ?string $slug = 'mentorship-request-detail/{request}';

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.mentorship-request-detail';

    #[Locked]
    public int $routeRequestId;

    #[Url]
    public mixed $status = 'all';

    #[Url]
    public mixed $search = '';

    #[Url]
    public mixed $page = 1;

    public static function canAccess(): bool
    {
        return MentorshipRequests::canAccess();
    }

    public function mount(string $request): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(preg_match('/^[1-9][0-9]{0,17}$/D', $request), 404);
        $this->routeRequestId = (int) $request;
    }

    protected function getViewData(): array
    {
        abort_unless(static::canAccess(), 403);
        $state = AdminMentorshipRequestProjection::state($this->status, $this->search, $this->page);

        return ['request' => app(AdminMentorshipRequestProjection::class)->detail(auth()->user(), $this->routeRequestId, (int) session('credential_version')),
            'returnUrl' => MentorshipRequests::getUrl($state).'#request-results'];
    }
}
