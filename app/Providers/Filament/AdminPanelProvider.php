<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AccountAssistance;
use App\Filament\Pages\ActivityHistory;
use App\Filament\Pages\CreateMentor;
use App\Filament\Pages\MentorInvitations;
use App\Filament\Pages\MentorReview;
use App\Filament\Pages\MentorReviews;
use App\Filament\Pages\MentorshipRequestDetail;
use App\Filament\Pages\MentorshipRequests;
use App\Filament\Pages\MentorTaxonomies;
use App\Filament\Pages\Opportunities;
use App\Filament\Pages\Reports;
use App\Filament\Pages\Users;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureCredentialVersion;
use App\Http\Middleware\PrivateAccountResponse;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel->renderHook(PanelsRenderHook::BODY_END,
            fn () => Blade::render("@vite('resources/js/app.js')"));

        return $panel->default()->id('admin')->darkMode(false)->themeSwitcher(false)->defaultThemeMode(ThemeMode::Light)->path('admin')->login()->authGuard('web')->brandName('TROPHY administration')->brandLogo(asset('images/trophy-logo.svg'))->brandLogoHeight('4rem')->favicon(asset('favicon.png'))->colors(['primary' => Color::hex('#C3317D')])->viteTheme('resources/css/filament/admin/theme.css')->pages([Dashboard::class, AccountAssistance::class, MentorTaxonomies::class, MentorReviews::class, MentorReview::class, MentorInvitations::class, CreateMentor::class, Opportunities::class, Users::class, MentorshipRequests::class, MentorshipRequestDetail::class, ActivityHistory::class, Reports::class])->middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, SubstituteBindings::class, DisableBladeIconComponents::class, DispatchServingFilamentEvent::class, PrivateAccountResponse::class])->authMiddleware([Authenticate::class, EnsureActiveAccount::class, EnsureCredentialVersion::class, PrivateAccountResponse::class], isPersistent: true);
    }
}
