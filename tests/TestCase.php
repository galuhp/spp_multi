<?php

namespace Tests;

use App\Models\RolePermission;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\URL;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        TenantContext::clear();
        RolePermission::clearCache();
        if (Filament::auth()->check()) {
            Filament::setTenant(null);
        }
        URL::defaults([]);
        parent::tearDown();
    }

    protected function setUpTenant(
        ?User $user = null,
        string $name = 'SMK Negeri 1',
        string $slug = 'smkn-1',
    ): Tenant {
        $tenant = Tenant::create([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
        ]);

        if ($user !== null) {
            $user->tenants()->syncWithoutDetaching([$tenant->id]);
            $this->actingAs($user);
        }

        TenantContext::set($tenant);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Filament::setTenant($tenant);
        URL::defaults(['tenant' => $tenant->slug]);

        return $tenant;
    }
}
