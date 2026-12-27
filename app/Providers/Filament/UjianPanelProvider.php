<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\GlobalSearch\PencarianPanel;
use App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource;
use App\Http\Middleware\WajibGantiPassword;
use App\Models\KegiatanUjian;
use Filament\Actions\Action;
use Filament\Enums\DatabaseNotificationsPosition;
use Filament\Enums\GlobalSearchPosition;
use Filament\Enums\UserMenuPosition;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The exam panel for teachers and curriculum staff: question bank, and later exam papers and answer sheets.
 */
class UjianPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('ujian')
            ->path('ujian')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false)
            ->brandName('Aksara: Ujian')
            ->brandLogo(fn () => view('filament.components.brand-logo'))
            ->brandLogoHeight('2.5rem')
            ->favicon(asset('LOGO%20ATTAUFIQ%20Revisi.png'))
            ->colors([
                'primary' => Color::Amber,
            ])
            ->font('Geist')
            ->monoFont('Geist Mono')
            ->sidebarWidth('14rem')
            ->sidebarCollapsibleOnDesktop()
            ->topbar(false)
            ->globalSearch(PencarianPanel::class, position: GlobalSearchPosition::Sidebar)
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->databaseNotifications(position: DatabaseNotificationsPosition::Sidebar)
            ->databaseNotificationsPolling('30s')
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.components.pencarian-sidebar'))
            ->userMenuItems([
                Action::make('panelGuru')->label('Buka Panel Guru')->icon(Heroicon::OutlinedAcademicCap)
                    ->url(fn (): string => Filament::getPanel('guru')->getUrl())
                    ->visible(fn (): bool => Filament::auth()->user()?->canAccessPanel(Filament::getPanel('guru')) ?? false),
                Action::make('panelAkreditasi')->label('Buka Panel Akreditasi')->icon(Heroicon::OutlinedShieldCheck)
                    ->url(fn (): string => Filament::getPanel('akreditasi')->getUrl())
                    ->visible(fn (): bool => Filament::auth()->user()?->canAccessPanel(Filament::getPanel('akreditasi')) ?? false),
                Action::make('panelAdmin')
                    ->label('Buka Panel Admin')
                    ->icon(Heroicon::OutlinedBuildingOffice2)
                    ->url(fn (): string => Filament::getPanel('admin')->getUrl())
                    ->visible(fn (): bool => Filament::auth()->user()?->canAccessPanel(Filament::getPanel('admin')) ?? false),
            ])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->discoverResources(in: app_path('Filament/Ujian/Resources'), for: 'App\Filament\Ujian\Resources')
            ->navigationItems([
                NavigationItem::make('Perangkat Ujian')
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->sort(4)
                    ->visible(fn (): bool => KegiatanUjianResource::canViewAny())
                    ->url(function (): string {
                        $terbaru = KegiatanUjian::query()->latest('id')->first();

                        return $terbaru !== null
                            ? KegiatanUjianResource::getUrl('perangkat', ['record' => $terbaru])
                            : KegiatanUjianResource::getUrl();
                    }),
                NavigationItem::make('Jadwal & Pengawas')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->sort(5)
                    ->visible(fn (): bool => KegiatanUjianResource::canViewAny())
                    ->url(function (): string {
                        $terbaru = KegiatanUjian::query()->latest('id')->first();

                        return $terbaru !== null
                            ? KegiatanUjianResource::getUrl('jadwal-pengawas', ['record' => $terbaru])
                            : KegiatanUjianResource::getUrl();
                    }),
            ])
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Ujian/Widgets'), for: 'App\Filament\Ujian\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                WajibGantiPassword::class,
            ]);
    }
}
