<?php

namespace App\Filament\SuperAdmin\Pages;

use App\Models\PlatformPaymentGateway;
use App\Models\TenantPaymentGateway;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use UnitEnum;

class SuperAdminPaymentGatewaySettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-credit-card';

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan Platform';

    protected static ?string $navigationLabel = 'Payment Gateway';

    protected static ?string $title = 'Pengaturan Payment Gateway Platform';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.pages.payment-gateway-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public function mount(): void
    {
        $record = PlatformPaymentGateway::query()
            ->whereIn('provider', array_keys(TenantPaymentGateway::providerOptions()))
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->first();

        $provider = $record?->provider ?? TenantPaymentGateway::PROVIDER_DOIT;

        $this->fillFormForProvider($provider, $record);
    }

    protected function fillFormForProvider(string $provider, ?PlatformPaymentGateway $existing = null): void
    {
        $record = $existing ?? PlatformPaymentGateway::query()
            ->where('provider', $provider)
            ->first();

        $creds = $record?->credentials ?? [];

        $this->form->fill([
            'provider' => $provider,
            'is_active' => (bool) ($record?->is_active ?? false),
            'is_production' => (bool) ($record?->is_production ?? false),
            'credentials' => [
                'api_key' => $creds['api_key'] ?? '',
                'signing_secret' => $creds['signing_secret'] ?? '',
                'webhook_secret' => $creds['webhook_secret'] ?? '',
            ],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Provider Payment Gateway Platform')
                    ->description('Digunakan untuk menerima pembayaran tagihan langganan sekolah (Tenant Invoice).')
                    ->schema([
                        Select::make('provider')
                            ->label('Provider Payment Gateway')
                            ->options(TenantPaymentGateway::providerOptions())
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state): void {
                                if ($state) {
                                    $this->fillFormForProvider($state);
                                }
                            }),

                        Grid::make(2)->schema([
                            Toggle::make('is_active')
                                ->label('Aktifkan Pembayaran Online Platform')
                                ->inline(false),
                            Toggle::make('is_production')
                                ->label('Mode Production (Live)')
                                ->helperText('Matikan untuk mode Sandbox / Uji Coba.')
                                ->inline(false),
                        ]),
                    ]),

                Section::make('Kredensial API Provider')
                    ->description('Kredensial disimpan secara terenkripsi.')
                    ->schema([
                        // doit.id
                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('provider') === TenantPaymentGateway::PROVIDER_DOIT)
                            ->schema([
                                TextInput::make('credentials.api_key')
                                    ->label('doit.id API Key (pb_test_ / pb_live_)')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_DOIT),
                                TextInput::make('credentials.signing_secret')
                                    ->label('doit.id Webhook Signing Secret')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_DOIT),
                            ]),

                        // SumoPod Pay
                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('provider') === TenantPaymentGateway::PROVIDER_SUMOPOD)
                            ->schema([
                                TextInput::make('credentials.api_key')
                                    ->label('SumoPod Pay API Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_SUMOPOD),
                                TextInput::make('credentials.webhook_secret')
                                    ->label('SumoPod Pay Webhook Secret')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_SUMOPOD),
                            ]),
                    ]),
            ]);
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label('Simpan Pengaturan')
                ->submit('save'),
        ];
    }

    public function getWebhookUrlProperty(): string
    {
        $provider = (string) ($this->data['provider'] ?? TenantPaymentGateway::PROVIDER_DOIT);

        if (! array_key_exists($provider, TenantPaymentGateway::providerOptions())) {
            return '';
        }

        return route('webhooks.platform-payment', [
            'provider' => $provider,
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $provider = (string) ($state['provider'] ?? TenantPaymentGateway::PROVIDER_DOIT);
        $isActive = (bool) ($state['is_active'] ?? false);

        if ($isActive) {
            PlatformPaymentGateway::query()
                ->where('provider', '!=', $provider)
                ->update(['is_active' => false]);
        }

        $credentials = collect($state['credentials'] ?? [])
            ->filter(fn ($v): bool => filled($v))
            ->all();

        PlatformPaymentGateway::query()->updateOrCreate(
            ['provider' => $provider],
            [
                'is_active' => $isActive,
                'is_production' => (bool) ($state['is_production'] ?? false),
                'credentials' => $credentials,
            ],
        );

        Notification::make()
            ->success()
            ->title('Pengaturan Payment Gateway Platform disimpan')
            ->send();
    }

    /**
     * @return array{provider?: string, is_active?: bool, is_production?: bool, credentials?: array<string, mixed>}
     */
    public static function getConfig(): array
    {
        $record = PlatformPaymentGateway::query()
            ->whereIn('provider', array_keys(TenantPaymentGateway::providerOptions()))
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->first();

        if (! $record instanceof PlatformPaymentGateway) {
            return [];
        }

        return [
            'provider' => $record->provider,
            'is_active' => $record->is_active,
            'is_production' => $record->is_production,
            'credentials' => $record->credentials ?? [],
        ];
    }
}
