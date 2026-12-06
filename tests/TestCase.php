<?php

namespace Tests;

use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        TenantContext::clear();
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

        return $tenant;
    }
}
