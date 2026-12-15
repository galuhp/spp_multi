<?php

namespace App\Providers;

use App\Models\ClientAccessLog;
use App\Models\User;
use App\Support\LisensiPaket;
use App\Support\TenantContext;
use BladeUI\Icons\Factory as IconFactory;
use DutchCodingCompany\FilamentSocialite\Events\RegistrationNotEnabled;
use Filament\Notifications\Notification;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->callAfterResolving(IconFactory::class, function (IconFactory $factory): void {
            $factory->add('fontawesome-brands', [
                'path' => resource_path('svg/fab'),
                'prefix' => 'fab',
            ]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($this->app->isProduction() || str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Model::preventLazyLoading(! $this->app->isProduction());

        Blade::if('pro', fn (?string $feature = null): bool => $feature !== null
            ? LisensiPaket::hasFeature($feature)
            : LisensiPaket::isPro());

        Blade::if('basic', fn (): bool => LisensiPaket::isBasic());

        Blade::if('feature', fn (string $feature): bool => LisensiPaket::hasFeature($feature));

        $this->registerClientAccessListeners();
        $this->registerSocialiteListeners();
    }

    protected function registerClientAccessListeners(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            try {
                $user = $event->user;
                $userId = $user->getAuthIdentifier();
                $tenantId = TenantContext::id();

                if ($tenantId === null && $user instanceof User && ! $user->isSuperAdmin()) {
                    $tenantId = $user->tenants()->value('tenants.id');
                }

                ClientAccessLog::record(
                    event: ClientAccessLog::EVENT_LOGIN,
                    metadata: array_filter([
                        'guard' => $event->guard,
                        'username' => $user instanceof User ? $user->username : null,
                        'role' => $user instanceof User ? $user->role->value : null,
                        'is_super_admin' => $user instanceof User ? $user->isSuperAdmin() : false,
                    ], static fn ($v): bool => $v !== null && $v !== false),
                    userId: $userId !== null ? (int) $userId : null,
                    tenantId: $tenantId !== null ? (int) $tenantId : null,
                    statusCode: 200,
                );
            } catch (Throwable) {
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            try {
                $user = $event->user;
                $userId = $user?->getAuthIdentifier();

                ClientAccessLog::record(
                    event: ClientAccessLog::EVENT_LOGOUT,
                    metadata: array_filter([
                        'guard' => $event->guard,
                        'username' => $user instanceof User ? $user->username : null,
                    ], static fn ($v): bool => $v !== null),
                    userId: $userId !== null ? (int) $userId : null,
                    statusCode: 200,
                );
            } catch (Throwable) {
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            try {
                $user = $event->user;
                $userId = $user?->getAuthIdentifier();
                $attemptedUsername = (string) ($event->credentials['username'] ?? $event->credentials['email'] ?? '');

                ClientAccessLog::record(
                    event: ClientAccessLog::EVENT_LOGIN_FAILED,
                    metadata: array_filter([
                        'guard' => $event->guard,
                        'username' => $attemptedUsername,
                    ], static fn ($v): bool => $v !== ''),
                    userId: $userId !== null ? (int) $userId : null,
                    statusCode: 422,
                );
            } catch (Throwable) {
            }
        });
    }

    protected function registerSocialiteListeners(): void
    {
        Event::listen(RegistrationNotEnabled::class, function (RegistrationNotEnabled $event): void {
            $email = $event->oauthUser->getEmail();
            $message = filled($email)
                ? "Akun dengan email {$email} tidak ditemukan di sistem. Hubungi admin sekolah untuk mendaftarkan email Anda."
                : 'Akun Google Anda tidak ditemukan di sistem. Hubungi admin sekolah untuk mendaftarkan email Anda.';

            Notification::make()
                ->title('Akun tidak ditemukan')
                ->body($message)
                ->warning()
                ->persistent()
                ->send();
        });
    }
}
