<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\SuperAdmin\Pages\SuperAdminPaymentGatewaySettings;
use App\Models\PlatformPaymentGateway;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Services\DokuService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentGatewayWebhookAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_tenant_payment_webhook_returns_ok_status_for_active_tenant_and_valid_provider(): void
    {
        $tenant = Tenant::create([
            'name' => 'SMA Demo',
            'slug' => 'sma-demo',
            'is_active' => true,
        ]);

        $this->get('/webhooks/tenant-payment/doit/sma-demo')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'provider' => TenantPaymentGateway::PROVIDER_DOIT,
                'tenant' => $tenant->slug,
            ]);

        $this->get('/webhooks/tenant-payment/doku/sma-demo')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'provider' => TenantPaymentGateway::PROVIDER_DOKU,
                'tenant' => $tenant->slug,
            ]);
    }

    public function test_get_tenant_payment_webhook_returns_not_found_for_inactive_tenant_or_unknown_provider(): void
    {
        Tenant::create([
            'name' => 'SMA Nonaktif',
            'slug' => 'sma-nonaktif',
            'is_active' => false,
        ]);

        Tenant::create([
            'name' => 'SMA Aktif',
            'slug' => 'sma-aktif',
            'is_active' => true,
        ]);

        $this->get('/webhooks/tenant-payment/doit/sma-nonaktif')
            ->assertNotFound();

        $this->get('/webhooks/tenant-payment/unknown/sma-aktif')
            ->assertNotFound();
    }

    public function test_post_tenant_payment_webhook_route_remains_handled(): void
    {
        Tenant::create([
            'name' => 'SMA Demo',
            'slug' => 'sma-demo',
            'is_active' => true,
        ]);

        $this->postJson('/webhooks/tenant-payment/doit/sma-demo', [])
            ->assertNotFound()
            ->assertJson([
                'message' => 'Payment gateway not active',
            ]);
    }

    public function test_doku_tenant_invoice_webhook_marks_invoice_as_paid(): void
    {
        $tenant = Tenant::create([
            'name' => 'SMA Demo',
            'slug' => 'sma-demo',
            'is_active' => true,
        ]);

        $invoice = TenantInvoice::create([
            'tenant_id' => $tenant->id,
            'period' => '2026-12',
            'transaction_count' => 10,
            'fee_per_transaction' => 2500,
            'total_amount' => 25000,
            'status' => 'unpaid',
            'doku_invoice_number' => 'INV-1-2026-12-TEST',
        ]);

        $clientId = 'BRN-TEST-CLIENT';
        $secretKey = 'SK-TEST-SECRET';

        PlatformPaymentGateway::query()->create([
            'provider' => TenantPaymentGateway::PROVIDER_DOKU,
            'is_active' => true,
            'is_production' => false,
            'credentials' => [
                'client_id' => $clientId,
                'secret_key' => $secretKey,
            ],
        ]);

        $body = json_encode([
            'order' => [
                'invoice_number' => 'INV-1-2026-12-TEST',
                'amount' => 25000,
                'currency' => 'IDR',
            ],
            'transaction' => [
                'status' => 'SUCCESS',
            ],
        ], JSON_THROW_ON_ERROR);

        $requestId = 'req-doku-001';
        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');
        $digest = base64_encode(hash('sha256', $body, true));
        $signature = app(DokuService::class)->generateSignature(
            $clientId,
            $requestId,
            $timestamp,
            '/webhooks/doku/tenant-invoice',
            $digest,
            $secretKey,
        );

        $this->call(
            'POST',
            '/webhooks/doku/tenant-invoice',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_CLIENT_ID' => $clientId,
                'HTTP_REQUEST_ID' => $requestId,
                'HTTP_REQUEST_TIMESTAMP' => $timestamp,
                'HTTP_SIGNATURE' => $signature,
            ],
            $body,
        )
            ->assertOk()
            ->assertJson(['message' => 'OK']);

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
    }

    public function test_super_admin_can_access_and_save_doku_platform_payment_gateway_settings(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));

        $this->get('/super-admin/super-admin-payment-gateway-settings')
            ->assertOk()
            ->assertSee('/webhooks/doku/tenant-invoice');

        Livewire::test(SuperAdminPaymentGatewaySettings::class)
            ->fillForm([
                'provider' => TenantPaymentGateway::PROVIDER_DOKU,
                'is_active' => true,
                'is_production' => false,
                'credentials' => [
                    'client_id' => 'BRN-SUPERADMIN',
                    'secret_key' => 'SK-SUPERADMIN',
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $gateway = PlatformPaymentGateway::query()
            ->where('provider', TenantPaymentGateway::PROVIDER_DOKU)
            ->firstOrFail();

        $this->assertTrue($gateway->is_active);
        $this->assertFalse($gateway->is_production);
        $this->assertSame('BRN-SUPERADMIN', $gateway->credential('client_id'));
        $this->assertSame('SK-SUPERADMIN', $gateway->credential('secret_key'));
    }

    public function test_super_admin_switching_provider_clears_previous_provider_credentials(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));

        PlatformPaymentGateway::query()->create([
            'provider' => TenantPaymentGateway::PROVIDER_DOIT,
            'is_active' => true,
            'is_production' => false,
            'credentials' => [
                'api_key' => 'pb_test_existing',
                'signing_secret' => 'whsec_existing',
            ],
        ]);

        Livewire::test(SuperAdminPaymentGatewaySettings::class)
            ->fillForm([
                'provider' => TenantPaymentGateway::PROVIDER_SUMOPOD,
                'is_active' => false,
                'is_production' => false,
            ])
            ->assertSet('data.credentials.api_key', '')
            ->assertSet('data.credentials.webhook_secret', '');
    }

    public function test_tenant_admin_payment_gateway_settings_displays_webhook_url(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $tenant = $this->setUpTenant($admin, 'SMA Demo', 'sma-demo');

        $this->get("/admin/{$tenant->slug}/payment-gateway-settings")
            ->assertOk()
            ->assertSee('URL Webhook / Callback untuk Dashboard Payment Gateway')
            ->assertSee('/webhooks/tenant-payment/doku/sma-demo');
    }
}
