<?php

namespace App\Providers\Filament;

use App\Filament\Pages\AccountAssistance;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureCredentialVersion;
use App\Http\Middleware\PrivateAccountResponse;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->default()->id('admin')->path('admin')->login()->authGuard('web')->brandName('TROPHY administration')->pages([Dashboard::class, AccountAssistance::class])->middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class, SubstituteBindings::class, DisableBladeIconComponents::class, DispatchServingFilamentEvent::class, PrivateAccountResponse::class], isPersistent: true)->authMiddleware([Authenticate::class, EnsureActiveAccount::class, EnsureCredentialVersion::class], isPersistent: true);
    }
}
