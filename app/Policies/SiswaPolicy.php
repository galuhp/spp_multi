<?php

namespace App\Policies;

use App\Models\Siswa;
use App\Models\User;
use App\Support\TenantContext;

class SiswaPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isPetugas();
    }

    public function view(User $user, Siswa $siswa): bool
    {
        if (! $this->belongsToActiveTenant($siswa)) {
            return false;
        }

        if ($user->isAdmin() || $user->isPetugas()) {
            return true;
        }

        return $user->isSiswa() && $siswa->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isPetugas();
    }

    public function update(User $user, Siswa $siswa): bool
    {
        return $this->belongsToActiveTenant($siswa) && ($user->isAdmin() || $user->isPetugas());
    }

    public function delete(User $user, Siswa $siswa): bool
    {
        return $this->belongsToActiveTenant($siswa) && $user->isAdmin();
    }

    private function belongsToActiveTenant(Siswa $siswa): bool
    {
        $tenantId = TenantContext::id();

        return $tenantId === null || (int) $siswa->tenant_id === (int) $tenantId;
    }
}
