<?php

namespace App\Services;

use App\Models\PlatformPaymentGateway;
use App\Models\TenantInvoice;
use App\Models\TenantPaymentGateway;
use App\Services\PaymentGateway\PaymentGatewayManager;
use App\Services\PaymentGateway\WebhookPaymentResult;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class PlatformPaymentService
{
    public function __construct(
        protected PaymentGatewayManager $manager,
    ) {}

    public function activeGateway(): ?PlatformPaymentGateway
    {
        return PlatformPaymentGateway::query()
            ->where('is_active', true)
            ->whereIn('provider', array_keys(TenantPaymentGateway::providerOptions()))
            ->orderBy('id')
            ->first();
    }

    public function createCheckoutPayment(TenantInvoice $invoice, string $returnUrl): string
    {
        $gateway = $this->activeGateway();

        if (! $gateway instanceof PlatformPaymentGateway) {
            throw new RuntimeException('Payment gateway platform belum diaktifkan. Hubungi administrator platform.');
        }

        $invoiceNumber = $invoice->doku_invoice_number ?: sprintf(
            'INV-%d-%s-%s',
            $invoice->tenant_id,
            $invoice->period,
            Str::upper(Str::random(4)),
        );

        $paymentUrl = match ($gateway->provider) {
            TenantPaymentGateway::PROVIDER_DOIT => $this->createDoitCheckout($invoice, $gateway, $invoiceNumber, $returnUrl),
            TenantPaymentGateway::PROVIDER_SUMOPOD => $this->createSumopodCheckout($invoice, $gateway, $invoiceNumber),
            default => throw new RuntimeException("Provider payment gateway platform tidak didukung: {$gateway->provider}"),
        };

        $invoice->update([
            'doku_invoice_number' => $invoiceNumber,
            'payment_url' => $paymentUrl,
        ]);

        return $paymentUrl;
    }

    public function verifyWebhook(Request $request, PlatformPaymentGateway $config): WebhookPaymentResult
    {
        $transientConfig = new TenantPaymentGateway([
            'provider' => $config->provider,
            'is_production' => $config->is_production,
            'credentials' => $config->credentials ?? [],
        ]);

        return $this->manager->driver($config->provider)->verifyWebhook($request, $transientConfig);
    }

    protected function createDoitCheckout(
        TenantInvoice $invoice,
        PlatformPaymentGateway $gateway,
        string $invoiceNumber,
        string $returnUrl,
    ): string {
        $apiKey = $gateway->credential('api_key');

        if ($apiKey === '') {
            throw new RuntimeException('Kredensial doit.id platform (API Key) belum lengkap.');
        }

        $payload = [
            'amount' => (int) $invoice->total_amount,
            'rail' => 'any',
            'reference' => $invoiceNumber,
            'return_url' => $returnUrl,
            'customer' => [
                'name' => $invoice->tenant?->name ?? 'Sekolah',
            ],
        ];

        $response = Http::withToken($apiKey)
            ->withHeaders([
                'Idempotency-Key' => $invoiceNumber,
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

        return $hostedUrl;
    }

    protected function createSumopodCheckout(
        TenantInvoice $invoice,
        PlatformPaymentGateway $gateway,
        string $invoiceNumber,
    ): string {
        $apiKey = $gateway->credential('api_key');

        if ($apiKey === '') {
            throw new RuntimeException('Kredensial SumoPod Pay platform (API Key) belum lengkap.');
        }

        $baseUrl = $gateway->is_production
            ? 'https://api-pay.sumopod.com/api/v1'
            : 'https://api-pay-sandbox.sumopod.com/api/v1';

        $response = Http::withHeaders([
            'X-Api-Key' => $apiKey,
        ])
            ->acceptJson()
            ->timeout(20)
            ->post("{$baseUrl}/payments", [
                'order_id' => $invoiceNumber,
                'amount' => (int) $invoice->total_amount,
                'currency' => 'IDR',
                'payment_method_type_code' => 'QRIS',
            ]);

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

        return $paymentUrl;
    }
}
