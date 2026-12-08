<?php

namespace App\Policies;

use App\Models\Pembayaran;
use App\Models\User;
use App\Support\TenantContext;

class PembayaranPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPetugas();
    }

    public function view(User $user, Pembayaran $pembayaran): bool
    {
        if (! $this->belongsToActiveTenant($pembayaran)) {
            return false;
        }

        if ($user->isAdmin() || $user->isPetugas()) {
            return true;
        }

        return $user->isSiswa() && $pembayaran->siswa?->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isPetugas();
    }

    public function update(User $user, Pembayaran $pembayaran): bool
    {
        return $this->belongsToActiveTenant($pembayaran) && $user->isAdmin();
    }

    public function delete(User $user, Pembayaran $pembayaran): bool
    {
        return $this->belongsToActiveTenant($pembayaran) && $user->isAdmin();
    }

    public function void(User $user, Pembayaran $pembayaran): bool
    {
        return $this->belongsToActiveTenant($pembayaran)
            && $user->isAdmin()
            && $pembayaran->void_at === null;
    }

    public function sendEmail(User $user, Pembayaran $pembayaran): bool
    {
        return $this->belongsToActiveTenant($pembayaran)
            && ($user->isAdmin() || $user->isPetugas())
            && $pembayaran->void_at === null;
    }

    private function belongsToActiveTenant(Pembayaran $pembayaran): bool
    {
        $tenantId = TenantContext::id();

        return $tenantId === null || (int) $pembayaran->tenant_id === (int) $tenantId;
    }
}
