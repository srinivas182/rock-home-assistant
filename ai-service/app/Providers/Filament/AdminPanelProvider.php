<?php

namespace App\Providers\Filament;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The back office at /admin. Admins and permitted staff sign in with their
 * RightAlly login (single sign-on); the login form is only for the one
 * emergency account, which must use an authenticator app.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(config('assistant.brand').' AI')
            ->colors([
                'primary' => Color::hex('#1F4FE0'),
                'danger' => Color::hex('#D1432F'),
                'warning' => Color::hex('#D98E1F'),
                'success' => Color::hex('#1E9E57'),
                'gray' => Color::Slate,
            ])
            ->font('Inter')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->navigationGroups([
                NavigationGroup::make('Assistant'),
                NavigationGroup::make('Knowledge'),
                NavigationGroup::make('Settings'),
            ])
            ->multiFactorAuthentication(
                [AppAuthentication::make()->recoverable()],
                isRequired: fn (): bool => ! app()->runningInConsole() && (bool) auth()->user()?->is_emergency,
            )
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_BEFORE, fn () => Blade::render(<<<'BLADE'
                <div style="display:flex;flex-direction:column;gap:12px;margin-bottom:8px">
                    <a href="{{ route('admin.sso.start') }}" class="fi-btn fi-size-lg fi-color-primary fi-btn-color-primary" style="display:flex;justify-content:center;align-items:center;height:44px;border-radius:8px;background:#1F4FE0;color:#fff;font-weight:600;text-decoration:none">
                        Sign in with RightAlly
                    </a>
                    <p style="font-size:12.5px;color:#6B7482;text-align:center;margin:0">Use your RightAlly admin login. The form below is for the emergency account only.</p>
                </div>
            BLADE))
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
