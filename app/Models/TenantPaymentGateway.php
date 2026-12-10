<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'tenant_id',
    'provider',
    'is_active',
    'is_production',
    'credentials',
    'webhook_token',
])]
class TenantPaymentGateway extends Model
{
    use BelongsToTenant;

    public const PROVIDER_DOIT = 'doit';

    public const PROVIDER_SUMOPOD = 'sumopod';

    /**
     * @return array<string, string>
     */
    public static function providerOptions(): array
    {
        return [
            self::PROVIDER_DOIT => 'doit.id',
            self::PROVIDER_SUMOPOD => 'SumoPod Pay',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_production' => 'boolean',
            'credentials' => 'encrypted:array',
        ];
    }

    public function credential(string $key, string $default = ''): string
    {
        return (string) data_get($this->credentials ?? [], $key, $default);
    }

    public function providerLabel(): string
    {
        return self::providerOptions()[$this->provider] ?? strtoupper($this->provider);
    }
}
