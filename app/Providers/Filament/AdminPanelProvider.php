<?php

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Guru\Pages\RekapHarian;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Activities\ActivityResource;
use App\Models\User;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use BokshornIt\FilamentActivityTimeline\ActivityTimelinePlugin;
use Filament\Actions\Action;
use Filament\Enums\GlobalSearchPosition;
use Filament\Enums\UserMenuPosition;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Joaopaulolndev\FilamentEditProfile\FilamentEditProfilePlugin;
use Joaopaulolndev\FilamentEditProfile\Pages\EditProfilePage;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login(Login::class)
            ->brandName('Aksara')
            // ->brandLogo(fn () => view('filament.components.brand-logo'))
            // ->brandLogoHeight('2.5rem')
            ->favicon(asset('LOGO%20ATTAUFIQ%20Revisi.png'))
            ->colors([
                'primary' => Color::Green,
                'gray' => Color::Zinc,
            ])
            ->font('Geist')
            ->monoFont('Geist Mono')
            ->sidebarWidth('14rem') // Diperlebar di layar besar oleh theme.css.
            ->sidebarCollapsibleOnDesktop()
            ->topbar(false)
            ->globalSearch(position: GlobalSearchPosition::Sidebar)
            ->userMenu(position: UserMenuPosition::Sidebar)
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->userMenuItems([
                'profile' => Action::make('profile')
                    ->label('Edit Profil')
                    ->url(fn (): string => EditProfilePage::getUrl())
                    ->icon(Heroicon::OutlinedUserCircle),
                Action::make('panelUjian')->label('Buka Panel Ujian')->icon(Heroicon::OutlinedClipboardDocumentCheck)
                    ->url(fn (): string => Filament::getPanel('ujian')->getUrl())
                    ->visible(fn (): bool => Filament::auth()->user()?->canAccessPanel(Filament::getPanel('ujian')) ?? false),
                Action::make('panelAkreditasi')->label('Buka Panel Akreditasi')->icon(Heroicon::OutlinedShieldCheck)
                    ->url(fn (): string => Filament::getPanel('akreditasi')->getUrl())
                    ->visible(fn (): bool => Filament::auth()->user()?->canAccessPanel(Filament::getPanel('akreditasi')) ?? false),
                Action::make('panelBendahara')->label('Buka Panel Bendahara')->icon(Heroicon::OutlinedBanknotes)
                    ->url(fn (): string => Filament::getPanel('bendahara')->getUrl())
                    ->visible(fn (): bool => Filament::auth()->user()?->canAccessPanel(Filament::getPanel('bendahara')) ?? false),
                Action::make('panelGuru')
                    ->label('Buka Panel Guru')
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->url(fn (): string => Filament::getPanel('guru')->getUrl())
                    ->visible(fn (): bool => Filament::auth()->user()?->canAccessPanel(Filament::getPanel('guru')) ?? false),
            ])
            ->navigationGroups([
                'Buku Induk',
                'Kesiswaan',
                'Administrasi Harian',
                'Kepegawaian',
                'Kurikulum',
                'Tata Usaha',
                NavigationGroup::make()->label('Master Data')->collapsed(),
                NavigationGroup::make()->label('Pengaturan')->collapsed(),
            ])
            ->plugins([
                FilamentShieldPlugin::make()
                    ->navigationGroup('Pengaturan')
                    ->navigationSort(2),
                ActivityTimelinePlugin::make()
                    ->resource(ActivityResource::class)
                    ->timelineLimit(25)
                    ->navigationGroup('Pengaturan')
                    ->navigationSort(4)
                    ->dateFormat('d-m-Y')
                    ->dateTimeFormat('d-m-Y H:i')
                    ->causerIcons([User::class => 'heroicon-m-user'])
                    ->events([
                        'backup_dibuat' => ['icon' => 'heroicon-m-circle-stack', 'color' => 'info'],
                        'backup_diunduh' => ['icon' => 'heroicon-m-arrow-down-tray', 'color' => 'warning'],
                        'backup_dihapus' => ['icon' => 'heroicon-m-trash', 'color' => 'danger'],
                        'backup_direstore' => ['icon' => 'heroicon-m-arrow-path', 'color' => 'warning'],
                    ]),
                FilamentEditProfilePlugin::make()
                    ->slug('profil')
                    ->setTitle('Profil Saya')
                    ->setNavigationLabel('Profil Saya')
                    ->setNavigationGroup('Pengaturan')
                    ->setIcon('heroicon-o-user-circle')
                    ->setSort(5)
                    ->shouldShowAvatarForm(
                        value: true,
                        directory: 'avatars',
                        rules: 'mimes:jpeg,png,webp|max:2048',
                    )
                    ->shouldShowDeleteAccountForm(false)
                    ->shouldShowBrowserSessionsForm(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
                RekapHarian::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                // AccountWidget::class,
            ])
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
            ]);
    }
}
