<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\PembayaranGabungans\PembayaranGabunganResource;
use App\Filament\Resources\PengeluaranSekolahs\PengeluaranSekolahResource;
use App\Filament\Widgets\LatestPembayaranWidget;
use App\Filament\Widgets\StatsOverviewWidget;
use App\Http\Middleware\EnsureTenantInvoiceIsPaid;
use App\Models\ProfilSekolah;
use App\Models\Tenant;
use App\Models\User;
use App\Support\GlobalThemePreferenceStore;
use DutchCodingCompany\FilamentSocialite\FilamentSocialitePlugin;
use DutchCodingCompany\FilamentSocialite\Provider;
use Filament\Actions\Action;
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
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Saivra\MeUi\MeUiPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $socialitePlugin = FilamentSocialitePlugin::make()
            ->providers([
                Provider::make('google')
                    ->label('Login with Google')
                    ->icon('fab-google')
                    ->color(Color::hex('#4285F4'))
                    ->outlined(false),
            ])
            ->registration(fn (string $provider, SocialiteUserContract $oauthUser, ?Authenticatable $user): bool => $user !== null);

        $allowedDomains = config('services.google.allowed_domains', []);

        if ($allowedDomains !== []) {
            $socialitePlugin->domainAllowList($allowedDomains);
        }

        $meuiPlugin = MeUiPlugin::make()
            ->density(fn (): string => GlobalThemePreferenceStore::option('density', 'comfortable'))
            ->palette(fn (): string => GlobalThemePreferenceStore::option('palette', 'slate'))
            ->accent(fn (): string => GlobalThemePreferenceStore::option('accent', 'blue'))
            ->radius(fn (): string => GlobalThemePreferenceStore::option('radius', 'rounded'))
            ->surface(fn (): string => GlobalThemePreferenceStore::option('surface', 'elevated'))
            ->sidebarStyle(fn (): string => GlobalThemePreferenceStore::option('sidebar', 'soft'))
            ->workspace(fn (): string => GlobalThemePreferenceStore::option('workspace', 'inset'))
            ->contrast(fn (): string => GlobalThemePreferenceStore::option('contrast', 'standard'))
            ->customizer(authorize: function (): bool {
                $user = Filament::auth()->user();

                return $user instanceof User
                    && ! $user->isSuperAdmin()
                    && $user->isAdmin()
                    && Filament::getTenant() !== null;
            })
            ->preferences(
                load: fn (): array => GlobalThemePreferenceStore::read(),
                save: fn (array $values) => GlobalThemePreferenceStore::write($values),
            );

        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->spa()
            ->tenant(Tenant::class, slugAttribute: 'slug')
            ->tenantMiddleware([
                EnsureTenantInvoiceIsPaid::class,
            ], isPersistent: true)
            ->login(Login::class)
            ->passwordReset()
            ->plugin($socialitePlugin)
            ->plugin($meuiPlugin)
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): View => view('filament.partials.pembayaran-form-styles'),
            )
            ->renderHook(
                PanelsRenderHook::STYLES_AFTER,
                fn (): View => view('filament.partials.sidebar-styles'),
            )
            ->renderHook(
                PanelsRenderHook::USER_MENU_BEFORE,
                fn (): View => view('filament.partials.trial-badge'),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): View => view('filament.partials.pembayaran-form-scripts'),
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_AFTER,
                fn (): View => view('filament.partials.livewire-session-recovery'),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_START,
                fn (): View => view('filament.partials.sidebar-toggle-button'),
            )
            ->renderHook(
                PanelsRenderHook::BODY_START,
                fn (): View => view('filament.partials.impersonation-banner'),
            )
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): View => view('filament.partials.tenant-invoice-grace-banner'),
            )
            ->renderHook(
                PanelsRenderHook::CONTENT_START,
                fn (): View => view('filament.partials.tenant-announcements-banner'),
            )
            ->brandName(fn (): string => ProfilSekolah::current()->appName())
            ->brandLogo(fn (): View => view('filament.partials.brand'))
            ->brandLogoHeight('2.5rem')
            ->favicon(fn (): string => ProfilSekolah::current()->logoUrl() ?? asset('favicon.ico'))
            ->font('DM Sans')
            ->colors([
                'primary' => Color::Blue,
                'gray' => Color::Slate,
            ])
            ->profile(isSimple: false)
            ->userMenuItems([
                'profile' => fn (Action $action): Action => $action->label('Profil Saya'),
                'logout' => fn (Action $action): Action => $action->label('Keluar'),
            ])
            // Livewire melaporkan halaman yang kedaluwarsa karena deploy baru (release token
            // mismatch) sebagai HTTP 419. Biarkan handler Livewire yang menanganinya agar
            // halaman dimuat ulang otomatis, bukan menampilkan notifikasi error.
            ->disabledErrorNotification(419)
            ->navigationGroups([
                'Transaksi SPP',
                'Laporan',
                'Portal Siswa',
                'Kesiswaan',
                'Master Data',
                'Pengaturan & Akses',
            ])
            ->navigationItems([
                NavigationItem::make('Entry Pembayaran Kolektif')
                    ->key('buat-pembayaran-massal')
                    ->group('Transaksi SPP')
                    ->icon(Heroicon::OutlinedPlusCircle)
                    ->sort(1)
                    ->url(fn (): string => PembayaranGabunganResource::getUrl('create'))
                    ->visible(fn (): bool => PembayaranGabunganResource::canCreate())
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.pembayaran-gabungans.create')),
                NavigationItem::make('Transaksi Pengeluaran Operasional Sekolah')
                    ->key('transaksi-pengeluaran-operasional-sekolah')
                    ->group('Transaksi SPP')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->sort(2)
                    ->url(fn (): string => PengeluaranSekolahResource::getUrl('index'))
                    ->visible(fn (): bool => PengeluaranSekolahResource::canViewAny())
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.admin.resources.pengeluaran-sekolahs.*')),
            ])
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->resources([
                PengeluaranSekolahResource::class,
            ])
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                StatsOverviewWidget::class,
                LatestPembayaranWidget::class,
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
