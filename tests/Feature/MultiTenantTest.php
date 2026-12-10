<?php

namespace Tests\Feature;

use App\Models\Jurusan;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MultiTenantTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    public function test_tenant_scope_isolates_records_between_tenants(): void
    {
        $tenantA = Tenant::create(['name' => 'SMK Negeri 1', 'slug' => 'smkn-1', 'is_active' => true]);
        $tenantB = Tenant::create(['name' => 'SMK Negeri 2', 'slug' => 'smkn-2', 'is_active' => true]);

        TenantContext::set($tenantA);
        $jurusanA = Jurusan::create(['nama' => 'RPL', 'kode' => 'RPL']);

        TenantContext::set($tenantB);
        $jurusanB = Jurusan::create(['nama' => 'TKJ', 'kode' => 'TKJ']);

        $this->assertSame($tenantA->id, $jurusanA->tenant_id);
        $this->assertSame($tenantB->id, $jurusanB->tenant_id);

        TenantContext::set($tenantA);
        $this->assertCount(1, Jurusan::all());
        $this->assertSame('RPL', Jurusan::first()->nama);

        TenantContext::set($tenantB);
        $this->assertCount(1, Jurusan::all());
        $this->assertSame('TKJ', Jurusan::first()->nama);
    }

    public function test_regular_user_can_only_access_assigned_active_tenants_and_super_admin_cannot_access_tenant_panel(): void
    {
        $tenantA = Tenant::create(['name' => 'SMK Negeri 1', 'slug' => 'smkn-1', 'is_active' => true]);
        $tenantB = Tenant::create(['name' => 'SMK Negeri 2', 'slug' => 'smkn-2', 'is_active' => true]);
        $inactiveTenant = Tenant::create(['name' => 'SMK Nonaktif', 'slug' => 'smk-off', 'is_active' => false]);

        $regularUser = User::factory()->create(['is_super_admin' => false]);
        $regularUser->tenants()->attach([$tenantA->id, $inactiveTenant->id]);

        $superAdmin = User::factory()->create(['is_super_admin' => true]);

        $adminPanel = Filament::getPanel('admin');
        $superAdminPanel = Filament::getPanel('super-admin');

        $this->assertTrue($regularUser->canAccessPanel($adminPanel));
        $this->assertTrue($regularUser->canAccessTenant($tenantA));
        $this->assertFalse($regularUser->canAccessTenant($tenantB));
        $this->assertFalse($regularUser->canAccessTenant($inactiveTenant));
        $this->assertCount(1, $regularUser->getTenants($adminPanel));

        $this->assertTrue($superAdmin->canAccessPanel($superAdminPanel));
        $this->assertFalse($superAdmin->canAccessPanel($adminPanel));
        $this->assertFalse($superAdmin->canAccessTenant($tenantA));
        $this->assertFalse($superAdmin->canAccessTenant($tenantB));
        $this->assertCount(0, $superAdmin->getTenants($adminPanel));

        $this->actingAs($superAdmin)
            ->get('/')
            ->assertRedirect('/super-admin');

        $this->actingAs($superAdmin)
            ->get("/admin/{$tenantA->slug}")
            ->assertForbidden();
    }
}
