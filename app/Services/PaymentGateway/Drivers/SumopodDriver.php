<?php

namespace App\Services\PaymentGateway\Drivers;

use App\Contracts\PaymentGatewayDriver;
use App\Models\StudentPaymentOrder;
use App\Models\TenantPaymentGateway;
use App\Services\PaymentGateway\WebhookPaymentResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SumopodDriver implements PaymentGatewayDriver
{
    public function createCheckout(
        StudentPaymentOrder $order,
        TenantPaymentGateway $config,
        string $returnUrl,
        string $webhookUrl,
    ): array {
        $apiKey = $config->credential('api_key');

        if ($apiKey === '') {
            throw new RuntimeException('Kredensial SumoPod Pay (API Key) belum lengkap.');
        }

        $baseUrl = $config->is_production
            ? 'https://api-pay.sumopod.com/api/v1'
            : 'https://api-pay-sandbox.sumopod.com/api/v1';

        $payload = [
            'order_id' => $order->order_number,
            'amount' => (int) $order->total_amount,
            'currency' => 'IDR',
            'payment_method_type_code' => 'QRIS',
        ];

        $response = Http::withHeaders([
            'X-Api-Key' => $apiKey,
        ])
            ->acceptJson()
            ->timeout(20)
            ->post("{$baseUrl}/payments", $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Gagal membuat transaksi SumoPod Pay: '.$response->body());
        }

        $data = $response->json();
        $paymentUrl = (string) (data_get($data, 'payment_link_url')
            ?? data_get($data, 'data.payment_link_url')
            ?? data_get($data, 'payment_url')
            ?? '');

        if ($paymentUrl === '') {
            throw new RuntimeException('SumoPod Pay tidak mengembalikan payment_link_url.');
        }

        return [
            'payment_url' => $paymentUrl,
            'snap_token' => null,
        ];
    }

    public function verifyWebhook(Request $request, TenantPaymentGateway $config): WebhookPaymentResult
    {
        $webhookSecret = $config->credential('webhook_secret');
        $incomingSignature = (string) ($request->header('X-Sumopod-Signature') ?: $request->header('X-Signature', ''));

        if ($webhookSecret === '' || $incomingSignature === '') {
            return new WebhookPaymentResult(false, false, false, '', 0, '', [], 'Missing SumoPod Pay webhook signature');
        }

        $expectedSignature = hash_hmac('sha256', $request->getContent(), $webhookSecret);

        if (! hash_equals($expectedSignature, $incomingSignature)) {
            return new WebhookPaymentResult(false, false, false, '', 0, '', [], 'Invalid SumoPod Pay webhook signature');
        }

        $payload = $request->json()->all();
        $orderNumber = (string) ($payload['order_id'] ?? data_get($payload, 'data.order_id', ''));
        $status = strtoupper((string) ($payload['status'] ?? data_get($payload, 'data.status', '')));
        $amount = (int) ($payload['amount'] ?? data_get($payload, 'data.amount', 0));

        return new WebhookPaymentResult(
            valid: true,
            paid: in_array($status, ['PAID', 'SETTLED', 'SUCCESS', 'COMPLETED'], true),
            failedOrExpired: in_array($status, ['EXPIRED', 'FAILED', 'CANCELLED', 'CANCELED'], true),
            orderNumber: $orderNumber,
            amount: $amount,
            eventId: (string) ($payload['event_id'] ?? $payload['id'] ?? "{$orderNumber}:{$status}"),
            rawPayload: $payload,
        );
    }
}
