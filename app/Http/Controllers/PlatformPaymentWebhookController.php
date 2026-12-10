<?php

namespace App\Http\Controllers;

use App\Models\PlatformPaymentGateway;
use App\Models\TenantInvoice;
use App\Models\TenantPaymentGateway;
use App\Services\PlatformPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlatformPaymentWebhookController extends Controller
{
    public function ping(string $provider): JsonResponse
    {
        if (! array_key_exists($provider, TenantPaymentGateway::providerOptions())) {
            return response()->json(['message' => 'Unknown payment provider'], 404);
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'Platform webhook endpoint ready. Send payment notifications via HTTP POST.',
            'provider' => $provider,
        ]);
    }

    public function handle(
        Request $request,
        string $provider,
        PlatformPaymentService $service,
    ): JsonResponse {
        if (! array_key_exists($provider, TenantPaymentGateway::providerOptions())) {
            return response()->json(['message' => 'Unknown payment provider'], 404);
        }

        $config = PlatformPaymentGateway::query()
            ->where('provider', $provider)
            ->where('is_active', true)
            ->first();

        if (! $config instanceof PlatformPaymentGateway) {
            return response()->json(['message' => 'Platform payment gateway not active'], 404);
        }

        $result = $service->verifyWebhook($request, $config);

        if (! $result->valid) {
            return response()->json(['message' => $result->errorMessage ?? 'Invalid signature'], 401);
        }

        if ($result->orderNumber === '') {
            return response()->json(['message' => 'Invoice number missing'], 422);
        }

        return DB::transaction(function () use ($result): JsonResponse {
            $invoice = TenantInvoice::query()
                ->where('doku_invoice_number', $result->orderNumber)
                ->lockForUpdate()
                ->first();

            if (! $invoice) {
                return response()->json(['message' => 'Invoice not found'], 404);
            }

            if ($result->amount !== (int) $invoice->total_amount) {
                return response()->json(['message' => 'Amount mismatch'], 422);
            }

            if ($invoice->isPaid()) {
                return response()->json(['status' => 'already_paid']);
            }

            if ($result->paid) {
                $invoice->update([
                    'status' => 'paid',
                    'paid_at' => now(),
                ]);

                return response()->json(['status' => 'paid']);
            }

            return response()->json(['status' => 'ok']);
        });
    }
}
