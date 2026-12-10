<?php

namespace Tests\Unit;

use App\Models\StudentPaymentOrder;
use App\Models\TenantPaymentGateway;
use App\Services\PaymentGateway\Drivers\DoitDriver;
use App\Services\PaymentGateway\Drivers\SumopodDriver;
use App\Services\PaymentGateway\PaymentGatewayManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class PaymentGatewayDriversTest extends TestCase
{
    public function test_manager_resolves_only_doit_and_sumopod_drivers(): void
    {
        $manager = app(PaymentGatewayManager::class);

        $this->assertSame([
            TenantPaymentGateway::PROVIDER_DOIT => 'doit.id',
            TenantPaymentGateway::PROVIDER_SUMOPOD => 'SumoPod Pay',
        ], TenantPaymentGateway::providerOptions());

        $this->assertInstanceOf(DoitDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_DOIT));
        $this->assertInstanceOf(SumopodDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_SUMOPOD));
    }

    public function test_manager_throws_exception_for_unsupported_providers(): void
    {
        $manager = app(PaymentGatewayManager::class);

        foreach (['unknown_provider', 'doku', 'midtrans', 'xendit', 'tripay', 'duitku'] as $provider) {
            try {
                $manager->driver($provider);
                $this->fail("Expected InvalidArgumentException for provider [{$provider}].");
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_doit_driver_create_checkout_returns_hosted_url(): void
    {
        Http::fake([
            'https://pay.doit.id/v1/payments' => Http::response([
                'id' => 'pay_123',
                'status' => 'pending',
                'hosted_url' => 'https://pay.doit.id/p/pay_123',
            ], 201),
        ]);

        $order = new StudentPaymentOrder([
            'order_number' => 'SPP-2026-001',
            'total_amount' => 150000,
        ]);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_DOIT,
            'is_production' => false,
            'credentials' => ['api_key' => 'pb_test_123'],
        ]);

        $result = (new DoitDriver)->createCheckout(
            $order,
            $config,
            'https://school.test/return',
            'https://school.test/webhook',
        );

        $this->assertSame('https://pay.doit.id/p/pay_123', $result['payment_url']);
        $this->assertNull($result['snap_token']);
    }

    public function test_doit_driver_verify_webhook_validates_signature_and_status(): void
    {
        $secret = 'whsec_test_secret';
        $timestamp = '1755612912';
        $body = json_encode([
            'id' => 'evt_001',
            'type' => 'payment.paid',
            'data' => [
                'reference' => 'SPP-2026-001',
                'amount' => 150000,
                'status' => 'paid',
            ],
        ], JSON_THROW_ON_ERROR);

        $signature = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);

        $request = Request::create(
            '/webhooks/tenant-payment/doit/demo',
            'POST',
            [],
            [],
            [],
            ['HTTP_PAYBRIDGE_SIGNATURE' => "t={$timestamp},v1={$signature}"],
            $body,
        );

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_DOIT,
            'credentials' => ['signing_secret' => $secret],
        ]);

        $result = (new DoitDriver)->verifyWebhook($request, $config);

        $this->assertTrue($result->valid);
        $this->assertTrue($result->paid);
        $this->assertFalse($result->failedOrExpired);
        $this->assertSame('SPP-2026-001', $result->orderNumber);
        $this->assertSame(150000, $result->amount);
    }

    public function test_sumopod_driver_create_checkout_uses_sandbox_and_returns_payment_link_url(): void
    {
        Http::fake([
            'https://api-pay-sandbox.sumopod.com/api/v1/payments' => Http::response([
                'payment_link_url' => 'https://pay-sandbox.sumopod.com/l/abc123',
            ], 200),
        ]);

        $order = new StudentPaymentOrder([
            'order_number' => 'SPP-2026-002',
            'total_amount' => 50000,
        ]);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_SUMOPOD,
            'is_production' => false,
            'credentials' => ['api_key' => 'sumo_test_key'],
        ]);

        $result = (new SumopodDriver)->createCheckout(
            $order,
            $config,
            'https://school.test/return',
            'https://school.test/webhook',
        );

        $this->assertSame('https://pay-sandbox.sumopod.com/l/abc123', $result['payment_url']);
        $this->assertNull($result['snap_token']);
    }

    public function test_sumopod_driver_verify_webhook_validates_hmac_signature(): void
    {
        $secret = 'sumo_wh_secret';
        $body = json_encode([
            'id' => 'evt_sumo_1',
            'order_id' => 'SPP-2026-002',
            'amount' => 50000,
            'status' => 'PAID',
        ], JSON_THROW_ON_ERROR);

        $signature = hash_hmac('sha256', $body, $secret);

        $request = Request::create(
            '/webhooks/tenant-payment/sumopod/demo',
            'POST',
            [],
            [],
            [],
            ['HTTP_X_SUMOPOD_SIGNATURE' => $signature],
            $body,
        );

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_SUMOPOD,
            'credentials' => ['webhook_secret' => $secret],
        ]);

        $result = (new SumopodDriver)->verifyWebhook($request, $config);

        $this->assertTrue($result->valid);
        $this->assertTrue($result->paid);
        $this->assertSame('SPP-2026-002', $result->orderNumber);
        $this->assertSame(50000, $result->amount);
    }

    public function test_doit_driver_rejects_invalid_signature_and_detects_expired_status(): void
    {
        $secret = 'whsec_test_secret';
        $timestamp = '1755612912';
        $body = json_encode([
            'id' => 'evt_exp',
            'type' => 'payment.expired',
            'data' => [
                'reference' => 'SPP-2026-003',
                'amount' => 150000,
                'status' => 'expired',
            ],
        ], JSON_THROW_ON_ERROR);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_DOIT,
            'credentials' => ['signing_secret' => $secret],
        ]);

        $invalidReq = Request::create('/webhooks/tenant-payment/doit/demo', 'POST', [], [], [], [
            'HTTP_PAYBRIDGE_SIGNATURE' => "t={$timestamp},v1=wrong_sig",
        ], $body);

        $invalid = (new DoitDriver)->verifyWebhook($invalidReq, $config);
        $this->assertFalse($invalid->valid);

        $validSig = hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
        $expiredReq = Request::create('/webhooks/tenant-payment/doit/demo', 'POST', [], [], [], [
            'HTTP_PAYBRIDGE_SIGNATURE' => "t={$timestamp},v1={$validSig}",
        ], $body);

        $expired = (new DoitDriver)->verifyWebhook($expiredReq, $config);
        $this->assertTrue($expired->valid);
        $this->assertFalse($expired->paid);
        $this->assertTrue($expired->failedOrExpired);
        $this->assertSame('SPP-2026-003', $expired->orderNumber);
    }

    public function test_sumopod_driver_rejects_invalid_signature_and_detects_failed_status(): void
    {
        $secret = 'sumo_wh_secret';
        $body = json_encode([
            'id' => 'evt_sumo_fail',
            'order_id' => 'SPP-2026-004',
            'amount' => 75000,
            'status' => 'EXPIRED',
        ], JSON_THROW_ON_ERROR);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_SUMOPOD,
            'credentials' => ['webhook_secret' => $secret],
        ]);

        $badReq = Request::create('/webhooks/tenant-payment/sumopod/demo', 'POST', [], [], [], [
            'HTTP_X_SUMOPOD_SIGNATURE' => 'bad_signature',
        ], $body);

        $this->assertFalse((new SumopodDriver)->verifyWebhook($badReq, $config)->valid);

        $goodSig = hash_hmac('sha256', $body, $secret);
        $goodReq = Request::create('/webhooks/tenant-payment/sumopod/demo', 'POST', [], [], [], [
            'HTTP_X_SUMOPOD_SIGNATURE' => $goodSig,
        ], $body);

        $result = (new SumopodDriver)->verifyWebhook($goodReq, $config);
        $this->assertTrue($result->valid);
        $this->assertFalse($result->paid);
        $this->assertTrue($result->failedOrExpired);
        $this->assertSame('SPP-2026-004', $result->orderNumber);
    }
}
