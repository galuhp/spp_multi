<?php

namespace App\Services\PaymentGateway;

use App\Contracts\PaymentGatewayDriver;
use App\Models\TenantPaymentGateway;
use App\Services\PaymentGateway\Drivers\DoitDriver;
use App\Services\PaymentGateway\Drivers\SumopodDriver;
use InvalidArgumentException;

class PaymentGatewayManager
{
    public function driver(string $provider): PaymentGatewayDriver
    {
        return match ($provider) {
            TenantPaymentGateway::PROVIDER_DOIT => app(DoitDriver::class),
            TenantPaymentGateway::PROVIDER_SUMOPOD => app(SumopodDriver::class),
            default => throw new InvalidArgumentException("Provider payment gateway tidak dikenal: {$provider}"),
        };
    }
}
