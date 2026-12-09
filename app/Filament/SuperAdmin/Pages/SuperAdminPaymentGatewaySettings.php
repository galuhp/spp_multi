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
            ->orderByDesc('is_active')
            ->orderBy('id')
            ->first();

        $provider = $record?->provider ?? TenantPaymentGateway::PROVIDER_DOKU;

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
                'client_id' => $creds['client_id'] ?? '',
                'api_key' => $creds['api_key'] ?? '',
                'signing_secret' => $creds['signing_secret'] ?? '',
                'webhook_secret' => $creds['webhook_secret'] ?? '',
                'server_key' => $creds['server_key'] ?? '',
                'client_key' => $creds['client_key'] ?? '',
                'secret_key' => $creds['secret_key'] ?? '',
                'callback_token' => $creds['callback_token'] ?? '',
                'merchant_code' => $creds['merchant_code'] ?? '',
                'private_key' => $creds['private_key'] ?? '',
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
                        // DOKU
                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('provider') === TenantPaymentGateway::PROVIDER_DOKU)
                            ->schema([
                                TextInput::make('credentials.client_id')
                                    ->label('DOKU Client ID')
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_DOKU),
                                TextInput::make('credentials.secret_key')
                                    ->label('DOKU Secret Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_DOKU),
                            ]),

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

                        // Midtrans
                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('provider') === TenantPaymentGateway::PROVIDER_MIDTRANS)
                            ->schema([
                                TextInput::make('credentials.server_key')
                                    ->label('Midtrans Server Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_MIDTRANS),
                                TextInput::make('credentials.client_key')
                                    ->label('Midtrans Client Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_MIDTRANS),
                            ]),

                        // Xendit
                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('provider') === TenantPaymentGateway::PROVIDER_XENDIT)
                            ->schema([
                                TextInput::make('credentials.secret_key')
                                    ->label('Xendit Secret API Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_XENDIT),
                                TextInput::make('credentials.callback_token')
                                    ->label('Xendit Callback Verification Token')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_XENDIT),
                            ]),

                        // Tripay
                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('provider') === TenantPaymentGateway::PROVIDER_TRIPAY)
                            ->schema([
                                TextInput::make('credentials.merchant_code')
                                    ->label('Tripay Merchant Code')
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_TRIPAY),
                                TextInput::make('credentials.api_key')
                                    ->label('Tripay API Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_TRIPAY),
                                TextInput::make('credentials.private_key')
                                    ->label('Tripay Private Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_TRIPAY),
                            ]),

                        // Duitku
                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('provider') === TenantPaymentGateway::PROVIDER_DUITKU)
                            ->schema([
                                TextInput::make('credentials.merchant_code')
                                    ->label('Duitku Merchant Code')
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_DUITKU),
                                TextInput::make('credentials.api_key')
                                    ->label('Duitku API Key')
                                    ->password()
                                    ->revealable()
                                    ->required(fn (Get $get): bool => (bool) $get('is_active') && $get('provider') === TenantPaymentGateway::PROVIDER_DUITKU),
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
        $provider = (string) ($this->data['provider'] ?? '');

        if ($provider === TenantPaymentGateway::PROVIDER_DOKU) {
            return route('webhooks.doku.tenant-invoice');
        }

        return '';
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
