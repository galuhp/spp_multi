<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'provider',
    'is_active',
    'is_production',
    'credentials',
])]
class PlatformPaymentGateway extends Model
{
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
}
