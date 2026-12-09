<?php

namespace Tests\Unit;

use App\Models\StudentPaymentOrder;
use App\Models\TenantPaymentGateway;
use App\Services\PaymentGateway\Drivers\DoitDriver;
use App\Services\PaymentGateway\Drivers\DokuDriver;
use App\Services\PaymentGateway\Drivers\DuitkuDriver;
use App\Services\PaymentGateway\Drivers\MidtransDriver;
use App\Services\PaymentGateway\Drivers\SumopodDriver;
use App\Services\PaymentGateway\Drivers\TripayDriver;
use App\Services\PaymentGateway\Drivers\XenditDriver;
use App\Services\PaymentGateway\PaymentGatewayManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class PaymentGatewayDriversTest extends TestCase
{
    public function test_manager_resolves_all_supported_drivers(): void
    {
        $manager = app(PaymentGatewayManager::class);

        $this->assertInstanceOf(DokuDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_DOKU));
        $this->assertInstanceOf(DoitDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_DOIT));
        $this->assertInstanceOf(SumopodDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_SUMOPOD));
        $this->assertInstanceOf(MidtransDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_MIDTRANS));
        $this->assertInstanceOf(XenditDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_XENDIT));
        $this->assertInstanceOf(TripayDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_TRIPAY));
        $this->assertInstanceOf(DuitkuDriver::class, $manager->driver(TenantPaymentGateway::PROVIDER_DUITKU));
    }

    public function test_manager_throws_exception_for_unknown_provider(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(PaymentGatewayManager::class)->driver('unknown_provider');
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

    public function test_midtrans_driver_create_checkout_uses_sandbox_and_returns_snap_token(): void
    {
        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-tok-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-tok-123',
            ], 201),
        ]);

        $order = new StudentPaymentOrder([
            'order_number' => 'SPP-MID-001',
            'total_amount' => 250000,
            'items' => [['label' => 'SPP Juli 2026', 'nominal' => 250000]],
        ]);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_MIDTRANS,
            'is_production' => false,
            'credentials' => ['server_key' => 'SB-Mid-server-test'],
        ]);

        $result = (new MidtransDriver)->createCheckout(
            $order,
            $config,
            'https://school.test/return',
            'https://school.test/webhook',
        );

        $this->assertSame('https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-tok-123', $result['payment_url']);
        $this->assertSame('snap-tok-123', $result['snap_token']);
    }

    public function test_midtrans_driver_throws_when_server_key_missing(): void
    {
        $this->expectException(RuntimeException::class);

        $order = new StudentPaymentOrder([
            'order_number' => 'SPP-MID-ERR',
            'total_amount' => 100000,
        ]);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_MIDTRANS,
            'credentials' => [],
        ]);

        (new MidtransDriver)->createCheckout($order, $config, 'https://school.test/return', 'https://school.test/webhook');
    }

    public function test_midtrans_driver_verify_webhook_validates_sha512_signature_and_statuses(): void
    {
        $serverKey = 'SB-Mid-server-secret';
        $orderId = 'SPP-MID-001';
        $statusCode = '200';
        $grossAmount = '250000.00';
        $signature = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_MIDTRANS,
            'credentials' => ['server_key' => $serverKey],
        ]);

        $paidBody = json_encode([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_status' => 'settlement',
            'transaction_id' => 'tx-mid-1',
        ], JSON_THROW_ON_ERROR);

        $paidReq = Request::create('/webhooks/tenant-payment/midtrans/demo', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $paidBody);
        $paid = (new MidtransDriver)->verifyWebhook($paidReq, $config);

        $this->assertTrue($paid->valid);
        $this->assertTrue($paid->paid);
        $this->assertFalse($paid->failedOrExpired);
        $this->assertSame(250000, $paid->amount);
        $this->assertSame('tx-mid-1', $paid->eventId);

        $expireBody = json_encode([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $signature,
            'transaction_status' => 'expire',
        ], JSON_THROW_ON_ERROR);

        $expireReq = Request::create('/webhooks/tenant-payment/midtrans/demo', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $expireBody);
        $expired = (new MidtransDriver)->verifyWebhook($expireReq, $config);

        $this->assertTrue($expired->valid);
        $this->assertFalse($expired->paid);
        $this->assertTrue($expired->failedOrExpired);

        $badBody = json_encode([
            'order_id' => $orderId,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => 'invalid-signature',
            'transaction_status' => 'settlement',
        ], JSON_THROW_ON_ERROR);

        $badReq = Request::create('/webhooks/tenant-payment/midtrans/demo', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $badBody);
        $this->assertFalse((new MidtransDriver)->verifyWebhook($badReq, $config)->valid);
    }

    public function test_xendit_driver_create_checkout_and_verify_webhook(): void
    {
        Http::fake([
            'https://api.xendit.co/v2/invoices' => Http::response([
                'id' => 'inv_xendit_1',
                'invoice_url' => 'https://checkout.xendit.co/web/inv_xendit_1',
            ], 200),
        ]);

        $order = new StudentPaymentOrder([
            'order_number' => 'SPP-XEN-001',
            'total_amount' => 300000,
        ]);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_XENDIT,
            'credentials' => [
                'secret_key' => 'xnd_development_secret',
                'callback_token' => 'xnd_cb_token',
            ],
        ]);

        $checkout = (new XenditDriver)->createCheckout(
            $order,
            $config,
            'https://school.test/return',
            'https://school.test/webhook',
        );

        $this->assertSame('https://checkout.xendit.co/web/inv_xendit_1', $checkout['payment_url']);
        $this->assertNull($checkout['snap_token']);

        $paidBody = json_encode([
            'id' => 'inv_xendit_1',
            'external_id' => 'SPP-XEN-001',
            'status' => 'PAID',
            'paid_amount' => 300000,
        ], JSON_THROW_ON_ERROR);

        $paidReq = Request::create('/webhooks/tenant-payment/xendit/demo', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_TOKEN' => 'xnd_cb_token',
        ], $paidBody);

        $paid = (new XenditDriver)->verifyWebhook($paidReq, $config);
        $this->assertTrue($paid->valid);
        $this->assertTrue($paid->paid);
        $this->assertSame('SPP-XEN-001', $paid->orderNumber);
        $this->assertSame(300000, $paid->amount);

        $badReq = Request::create('/webhooks/tenant-payment/xendit/demo', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_TOKEN' => 'wrong_token',
        ], $paidBody);

        $this->assertFalse((new XenditDriver)->verifyWebhook($badReq, $config)->valid);
    }

    public function test_tripay_driver_create_checkout_and_verify_webhook(): void
    {
        Http::fake([
            'https://tripay.co.id/api-sandbox/transaction/create' => Http::response([
                'success' => true,
                'data' => [
                    'reference' => 'DEV-T123',
                    'checkout_url' => 'https://tripay.co.id/checkout/DEV-T123',
                ],
            ], 200),
        ]);

        $order = new StudentPaymentOrder([
            'order_number' => 'SPP-TRI-001',
            'total_amount' => 175000,
            'items' => [['label' => 'SPP Agustus 2026', 'nominal' => 175000]],
        ]);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_TRIPAY,
            'is_production' => false,
            'credentials' => [
                'api_key' => 'tri_api_key',
                'private_key' => 'tri_priv_key',
                'merchant_code' => 'T0001',
                'default_channel' => 'QRIS',
            ],
        ]);

        $checkout = (new TripayDriver)->createCheckout(
            $order,
            $config,
            'https://school.test/return',
            'https://school.test/webhook',
        );

        $this->assertSame('https://tripay.co.id/checkout/DEV-T123', $checkout['payment_url']);
        $this->assertNull($checkout['snap_token']);

        $body = json_encode([
            'reference' => 'DEV-T123',
            'merchant_ref' => 'SPP-TRI-001',
            'total_amount' => 175000,
            'status' => 'PAID',
        ], JSON_THROW_ON_ERROR);

        $sig = hash_hmac('sha256', $body, 'tri_priv_key');

        $paidReq = Request::create('/webhooks/tenant-payment/tripay/demo', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => $sig,
        ], $body);

        $paid = (new TripayDriver)->verifyWebhook($paidReq, $config);
        $this->assertTrue($paid->valid);
        $this->assertTrue($paid->paid);
        $this->assertSame('SPP-TRI-001', $paid->orderNumber);
        $this->assertSame(175000, $paid->amount);

        $badReq = Request::create('/webhooks/tenant-payment/tripay/demo', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CALLBACK_SIGNATURE' => 'invalid_sig',
        ], $body);

        $this->assertFalse((new TripayDriver)->verifyWebhook($badReq, $config)->valid);
    }

    public function test_duitku_driver_create_checkout_and_verify_webhook(): void
    {
        Http::fake([
            'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry' => Http::response([
                'statusCode' => '00',
                'paymentUrl' => 'https://sandbox.duitku.com/topup/abc123',
            ], 200),
        ]);

        $order = new StudentPaymentOrder([
            'order_number' => 'SPP-DUI-001',
            'total_amount' => 200000,
        ]);

        $config = new TenantPaymentGateway([
            'provider' => TenantPaymentGateway::PROVIDER_DUITKU,
            'is_production' => false,
            'credentials' => [
                'merchant_code' => 'D0001',
                'api_key' => 'duitku_api_key',
                'default_channel' => 'SP',
            ],
        ]);

        $checkout = (new DuitkuDriver)->createCheckout(
            $order,
            $config,
            'https://school.test/return',
            'https://school.test/webhook',
        );

        $this->assertSame('https://sandbox.duitku.com/topup/abc123', $checkout['payment_url']);
        $this->assertNull($checkout['snap_token']);

        $sig = md5('D0001'.'200000'.'SPP-DUI-001'.'duitku_api_key');

        $paidReq = Request::create('/webhooks/tenant-payment/duitku/demo', 'POST', [
            'merchantCode' => 'D0001',
            'amount' => '200000',
            'merchantOrderId' => 'SPP-DUI-001',
            'resultCode' => '00',
            'reference' => 'DUI-REF-1',
            'signature' => $sig,
        ]);

        $paid = (new DuitkuDriver)->verifyWebhook($paidReq, $config);
        $this->assertTrue($paid->valid);
        $this->assertTrue($paid->paid);
        $this->assertFalse($paid->failedOrExpired);
        $this->assertSame('SPP-DUI-001', $paid->orderNumber);
        $this->assertSame(200000, $paid->amount);

        $failedReq = Request::create('/webhooks/tenant-payment/duitku/demo', 'POST', [
            'merchantCode' => 'D0001',
            'amount' => '200000',
            'merchantOrderId' => 'SPP-DUI-001',
            'resultCode' => '01',
            'signature' => $sig,
        ]);

        $failed = (new DuitkuDriver)->verifyWebhook($failedReq, $config);
        $this->assertTrue($failed->valid);
        $this->assertFalse($failed->paid);
        $this->assertTrue($failed->failedOrExpired);

        $badReq = Request::create('/webhooks/tenant-payment/duitku/demo', 'POST', [
            'merchantCode' => 'D0001',
            'amount' => '200000',
            'merchantOrderId' => 'SPP-DUI-001',
            'resultCode' => '00',
            'signature' => 'wrong_md5',
        ]);

        $this->assertFalse((new DuitkuDriver)->verifyWebhook($badReq, $config)->valid);
    }
}
