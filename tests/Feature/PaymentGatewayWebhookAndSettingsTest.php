<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\SuperAdmin\Pages\SuperAdminPaymentGatewaySettings;
use App\Models\PlatformPaymentGateway;
use App\Models\Tenant;
use App\Models\TenantInvoice;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentGatewayWebhookAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_tenant_payment_webhook_returns_ok_status_for_doit_and_sumopod(): void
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

        $this->get('/webhooks/tenant-payment/sumopod/sma-demo')
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'provider' => TenantPaymentGateway::PROVIDER_SUMOPOD,
                'tenant' => $tenant->slug,
            ]);
    }

    public function test_get_tenant_payment_webhook_returns_not_found_for_inactive_tenant_or_removed_provider(): void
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

        foreach (['unknown', 'doku', 'midtrans', 'xendit', 'tripay', 'duitku'] as $provider) {
            $this->get("/webhooks/tenant-payment/{$provider}/sma-aktif")
                ->assertNotFound();
        }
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

    public function test_platform_payment_webhook_marks_tenant_invoice_as_paid_for_doit(): void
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
            'doku_invoice_number' => 'INV-1-2026-12-DOIT',
        ]);

        $secret = 'whsec_platform_doit';

        PlatformPaymentGateway::query()->create([
            'provider' => TenantPaymentGateway::PROVIDER_DOIT,
            'is_active' => true,
            'is_production' => false,
            'credentials' => [
                'api_key' => 'pb_test_platform',
                'signing_secret' => $secret,
            ],
        ]);

        $timestamp = '1755612912';
        $body = json_encode([
            'id' => 'evt_platform_1',
            'type' => 'payment.paid',
            'data' => [
                'reference' => 'INV-1-2026-12-DOIT',
                'amount' => 25000,
                'status' => 'paid',
            ],
        ], JSON_THROW_ON_ERROR);

        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

        $this->call(
            'POST',
            '/webhooks/platform-payment/doit',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_PAYBRIDGE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            ],
            $body,
        )
            ->assertOk()
            ->assertJson(['status' => 'paid']);

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
    }

    public function test_platform_payment_webhook_marks_tenant_invoice_as_paid_for_sumopod(): void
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
            'doku_invoice_number' => 'INV-1-2026-12-SUMO',
        ]);

        $secret = 'sumo_platform_secret';

        PlatformPaymentGateway::query()->create([
            'provider' => TenantPaymentGateway::PROVIDER_SUMOPOD,
            'is_active' => true,
            'is_production' => false,
            'credentials' => [
                'api_key' => 'sumo_platform_key',
                'webhook_secret' => $secret,
            ],
        ]);

        $body = json_encode([
            'id' => 'evt_sumo_platform_1',
            'order_id' => 'INV-1-2026-12-SUMO',
            'amount' => 25000,
            'status' => 'PAID',
        ], JSON_THROW_ON_ERROR);

        $signature = hash_hmac('sha256', $body, $secret);

        $this->call(
            'POST',
            '/webhooks/platform-payment/sumopod',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_SUMOPOD_SIGNATURE' => $signature,
            ],
            $body,
        )
            ->assertOk()
            ->assertJson(['status' => 'paid']);

        $invoice->refresh();
        $this->assertTrue($invoice->isPaid());
    }

    public function test_super_admin_can_access_and_save_doit_platform_payment_gateway_settings(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));

        $this->get('/super-admin/super-admin-payment-gateway-settings')
            ->assertOk()
            ->assertSee('/webhooks/platform-payment/doit')
            ->assertDontSee('DOKU Checkout')
            ->assertDontSee('Midtrans')
            ->assertDontSee('Xendit')
            ->assertDontSee('Tripay')
            ->assertDontSee('Duitku');

        Livewire::test(SuperAdminPaymentGatewaySettings::class)
            ->fillForm([
                'provider' => TenantPaymentGateway::PROVIDER_DOIT,
                'is_active' => true,
                'is_production' => false,
                'credentials' => [
                    'api_key' => 'pb_test_superadmin',
                    'signing_secret' => 'whsec_superadmin',
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $gateway = PlatformPaymentGateway::query()
            ->where('provider', TenantPaymentGateway::PROVIDER_DOIT)
            ->firstOrFail();

        $this->assertTrue($gateway->is_active);
        $this->assertFalse($gateway->is_production);
        $this->assertSame('pb_test_superadmin', $gateway->credential('api_key'));
        $this->assertSame('whsec_superadmin', $gateway->credential('signing_secret'));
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

    public function test_tenant_admin_payment_gateway_settings_displays_doit_webhook_url_only(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $tenant = $this->setUpTenant($admin, 'SMA Demo', 'sma-demo');

        $this->get("/admin/{$tenant->slug}/payment-gateway-settings")
            ->assertOk()
            ->assertSee('URL Webhook / Callback untuk Dashboard Payment Gateway')
            ->assertSee('/webhooks/tenant-payment/doit/sma-demo')
            ->assertDontSee('DOKU Checkout')
            ->assertDontSee('Midtrans')
            ->assertDontSee('Xendit')
            ->assertDontSee('Tripay')
            ->assertDontSee('Duitku');
    }
}
