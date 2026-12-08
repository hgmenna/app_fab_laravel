<?php

namespace App\Providers\Filament;

use App\Auth\GuestUser;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FiveQuillasRanking;
use App\Filament\Widgets\DashboardHeaderWidget;
use App\Filament\Widgets\RankingsOverviewWidget;
use App\Filament\Widgets\SportsSummaryWidget;
use App\Filament\Widgets\UpcomingByDisciplineWidget;
use App\Http\Middleware\AssignGuestUser;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Proveedor GuestPanelProvider: registra dependencias y configuración de la aplicación. */
class GuestPanelProvider extends PanelProvider
{
    /**
     * Configura rutas, recursos, autenticación, navegación y presentación del panel Filament.
     */
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('guest')
            ->path('invitado')
            ->brandName(config('cliente.nombre'))
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('3rem')
            ->favicon(asset(config('cliente.favicon')))
            ->globalSearch(false)
            ->colors([
                'primary' => Color::Blue,
            ])
            ->darkMode(true)
            ->defaultThemeMode(ThemeMode::Dark)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->widgets([
                DashboardHeaderWidget::class,
                SportsSummaryWidget::class,
                UpcomingByDisciplineWidget::class,
                RankingsOverviewWidget::class,
            ])
            ->pages([
                Dashboard::class,
                FiveQuillasRanking::class,
            ])
            ->renderHook(
                PanelsRenderHook::FOOTER,
                fn (): string => view('filament.dev-footer')->render(),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                SubstituteBindings::class,
                AssignGuestUser::class,
            ])
            ->authMiddleware([]) // ← IMPORTANTE: sin autenticación
            ->topNavigation();
    }

    /**
     * Completa la configuración del panel después de registrar sus recursos y dependencias.
     */
    public function afterBoot(): void
    {
        Filament::serving(function () {

            /** @var \Filament\Auth\AuthManager $auth */
            $auth = Filament::auth();

            // Usuario invitado para el panel público
            $auth->setUserResolver(fn () => new GuestUser);
        });
    }
}
