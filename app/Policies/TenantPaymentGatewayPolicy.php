<?php

namespace App\Policies;

use App\Models\TenantPaymentGateway;
use App\Models\User;
use App\Support\TenantContext;

class TenantPaymentGatewayPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, TenantPaymentGateway $gateway): bool
    {
        return $this->belongsToActiveTenant($gateway) && $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, TenantPaymentGateway $gateway): bool
    {
        return $this->belongsToActiveTenant($gateway) && $user->isAdmin();
    }

    public function delete(User $user, TenantPaymentGateway $gateway): bool
    {
        return $this->belongsToActiveTenant($gateway) && $user->isAdmin();
    }

    private function belongsToActiveTenant(TenantPaymentGateway $gateway): bool
    {
        $tenantId = TenantContext::id();

        return $tenantId === null || (int) $gateway->tenant_id === (int) $tenantId;
    }
}
