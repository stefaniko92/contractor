<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\Register;
use App\Filament\Pages\SubscriptionManagement;
use App\Http\Middleware\SetLocale;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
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
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->registration(Register::class)
            ->passwordReset()
            ->brandLogo(function () {
                $currentRoute = request()->route()?->getName();
                $authRoutes = ['filament.admin.auth.login', 'filament.admin.auth.register', 'filament.admin.auth.password-reset.request', 'filament.admin.auth.password-reset.reset'];

                if (in_array($currentRoute, $authRoutes)) {
                    return asset('images/pausalci-logo-transparent.png');
                }

                return asset('images/pausalci-small.png');
            })
            ->brandLogoHeight('2.5rem')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                SetLocale::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->navigationGroups([
                NavigationGroup::make('Fakturisanje')
                    ->icon('heroicon-o-document-text'),
                NavigationGroup::make('Moja kompanija')
                    ->icon('heroicon-o-building-office'),
                NavigationGroup::make('Postavke')
                    ->icon('heroicon-o-cog-6-tooth'),
                NavigationGroup::make('Administracija')
                    ->icon('heroicon-o-shield-check'),
                NavigationGroup::make('Testing & Development')
                    ->icon('heroicon-o-code-bracket'),
            ])
            ->userMenuItems([
                'subscription' => MenuItem::make()
                    ->label(function () {
                        $user = Auth::user();
                        if ($user->is_grandfathered) {
                            return 'Pretplata (Grandfather)';
                        }
                        if ($user->subscribed('default')) {
                            return 'Pretplata (Aktivna)';
                        }

                        return 'Pretplata (Free)';
                    })
                    ->url(fn () => SubscriptionManagement::getUrl())
                    ->icon('heroicon-o-credit-card'),
                'logout' => fn (Action $action) => $action->label('Odjavi se'),
            ])
            ->renderHook(
                PanelsRenderHook::TOPBAR_START,
                fn () => view('filament.components.workspace-navigation'),
            )
            ->sidebarWidth('15rem')
            ->maxContentWidth('full')
            ->sidebarCollapsibleOnDesktop()
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn () => view('filament.components.language-switcher')
            )
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => '<style>
                    .fi-form-actions,
                    .fi-fo-actions,
                    form > .fi-section:last-child,
                    form > button:last-child,
                    [wire\\:submit] > div:last-child {
                        margin-top: 32px !important;
                    }
                </style>'
            )
            ->renderHook(
                PanelsRenderHook::BODY_END,
                fn (): string => \Blade::render('<x-exchange-rate-button />').'
                <script>
                (function(){if(!window.chatbase||window.chatbase("getState")!=="initialized"){window.chatbase=(...arguments)=>{if(!window.chatbase.q){window.chatbase.q=[]}window.chatbase.q.push(arguments)};window.chatbase=new Proxy(window.chatbase,{get(target,prop){if(prop==="q"){return target.q}return(...args)=>target(prop,...args)}})}const onLoad=function(){const script=document.createElement("script");script.src="https://www.chatbase.co/embed.min.js";script.id="WXi41rusdLk7aMCPkR2oc";script.domain="www.chatbase.co";document.body.appendChild(script)};if(document.readyState==="complete"){onLoad()}else{window.addEventListener("load",onLoad)}})();
                </script>'
            );
    }
}
