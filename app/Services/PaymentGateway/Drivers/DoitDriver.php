<?php

namespace App\Services\PaymentGateway\Drivers;

use App\Contracts\PaymentGatewayDriver;
use App\Models\StudentPaymentOrder;
use App\Models\TenantPaymentGateway;
use App\Services\PaymentGateway\WebhookPaymentResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class DoitDriver implements PaymentGatewayDriver
{
    public function createCheckout(
        StudentPaymentOrder $order,
        TenantPaymentGateway $config,
        string $returnUrl,
        string $webhookUrl,
    ): array {
        $apiKey = $config->credential('api_key');

        if ($apiKey === '') {
            throw new RuntimeException('Kredensial doit.id (API Key) belum lengkap.');
        }

        $siswa = $order->siswa;

        $payload = [
            'amount' => (int) $order->total_amount,
            'rail' => 'any',
            'reference' => $order->order_number,
            'return_url' => $returnUrl,
            'customer' => [
                'name' => $siswa?->nama ?? 'Siswa',
            ],
        ];

        $response = Http::withToken($apiKey)
            ->withHeaders([
                'Idempotency-Key' => $order->order_number,
            ])
            ->acceptJson()
            ->timeout(20)
            ->post('https://pay.doit.id/v1/payments', $payload);

        if (! $response->successful()) {
            throw new RuntimeException('Gagal membuat transaksi doit.id: '.$response->body());
        }

        $hostedUrl = (string) data_get($response->json(), 'hosted_url', '');

        if ($hostedUrl === '') {
            throw new RuntimeException('doit.id tidak mengembalikan hosted_url.');
        }

        return [
            'payment_url' => $hostedUrl,
            'snap_token' => null,
        ];
    }

    public function verifyWebhook(Request $request, TenantPaymentGateway $config): WebhookPaymentResult
    {
        $signingSecret = $config->credential('signing_secret');
        $header = (string) $request->header('PayBridge-Signature', '');

        if ($signingSecret === '' || $header === '') {
            return new WebhookPaymentResult(false, false, false, '', 0, '', [], 'Missing doit.id PayBridge-Signature');
        }

        parse_str(str_replace(',', '&', $header), $parts);
        $timestamp = (string) ($parts['t'] ?? '');
        $signature = (string) ($parts['v1'] ?? '');

        if ($timestamp === '' || $signature === '') {
            return new WebhookPaymentResult(false, false, false, '', 0, '', [], 'Malformed doit.id PayBridge-Signature');
        }

        $expectedSignature = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $signingSecret);

        if (! hash_equals($expectedSignature, $signature)) {
            return new WebhookPaymentResult(false, false, false, '', 0, '', [], 'Invalid doit.id PayBridge-Signature');
        }

        $payload = $request->json()->all();
        $eventType = (string) ($payload['type'] ?? '');
        $data = (array) ($payload['data'] ?? []);
        $reference = (string) ($data['reference'] ?? '');
        $status = strtolower((string) ($data['status'] ?? ''));
        $amount = (int) ($data['amount'] ?? 0);

        return new WebhookPaymentResult(
            valid: true,
            paid: $eventType === 'payment.paid' || $status === 'paid',
            failedOrExpired: $eventType === 'payment.expired' || in_array($status, ['expired', 'failed'], true),
            orderNumber: $reference,
            amount: $amount,
            eventId: (string) ($payload['id'] ?? "{$reference}:{$eventType}"),
            rawPayload: $payload,
        );
    }
}
