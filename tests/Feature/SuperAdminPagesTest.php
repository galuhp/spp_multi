<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\TenantAnnouncement;
use App\Models\TenantInvoice;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_guest_auth_pages_are_accessible(): void
    {
        $this->get('/super-admin/login')->assertOk();
        $this->get('/super-admin/password-reset/request')->assertOk();
    }

    public function test_guest_is_redirected_to_super_admin_login(): void
    {
        $this->get('/super-admin')->assertRedirect('/super-admin/login');
        $this->get('/super-admin/tenants')->assertRedirect('/super-admin/login');
        $this->get('/super-admin/tenant-invoices')->assertRedirect('/super-admin/login');
        $this->get('/super-admin/tenant-announcements')->assertRedirect('/super-admin/login');
        $this->get('/super-admin/system-health-monitor')->assertRedirect('/super-admin/login');
        $this->get('/super-admin/super-admin-payment-gateway-settings')->assertRedirect('/super-admin/login');
    }

    public function test_non_super_admin_cannot_access_super_admin_pages(): void
    {
        $tenant = Tenant::create([
            'name' => 'SMK Negeri 1',
            'slug' => 'smkn-1',
            'is_active' => true,
        ]);

        foreach ([UserRole::Admin, UserRole::Petugas, UserRole::Siswa] as $role) {
            $user = User::factory()->create([
                'is_super_admin' => false,
                'role' => $role,
            ]);
            $tenant->users()->attach($user->id, ['role' => $role->value]);

            $this->actingAs($user)
                ->get('/super-admin')
                ->assertForbidden();

            $this->actingAs($user)
                ->get('/super-admin/tenants')
                ->assertForbidden();
        }
    }

    public function test_super_admin_can_access_all_super_admin_pages(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $tenant = Tenant::create([
            'name' => 'SMK Demo SuperAdmin',
            'slug' => 'smk-demo-sa',
            'fee_per_transaction' => 1500,
            'is_active' => true,
        ]);

        $schoolAdmin = User::factory()->create([
            'is_super_admin' => false,
            'role' => UserRole::Admin,
        ]);
        $tenant->users()->attach($schoolAdmin->id, ['role' => UserRole::Admin->value]);

        $invoice = TenantInvoice::create([
            'tenant_id' => $tenant->id,
            'period' => '2026-12',
            'transaction_count' => 10,
            'fee_per_transaction' => 1500,
            'total_amount' => 15000,
            'status' => 'unpaid',
            'doku_invoice_number' => 'INV-SA-001',
            'due_date' => now()->addDays(7)->toDateString(),
        ]);

        $announcement = TenantAnnouncement::create([
            'title' => 'Pengumuman Uji',
            'message' => 'Isi pengumuman uji superadmin.',
            'type' => 'info',
            'target_type' => 'all',
            'is_active' => true,
        ]);

        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));

        $urls = [
            '/super-admin',
            '/super-admin/super-admin-payment-gateway-settings',
            '/super-admin/system-health-monitor',
            '/super-admin/tenants',
            '/super-admin/tenants/create',
            "/super-admin/tenants/{$tenant->id}/edit",
            '/super-admin/tenant-invoices',
            '/super-admin/tenant-invoices/create',
            "/super-admin/tenant-invoices/{$invoice->id}/edit",
            '/super-admin/tenant-announcements',
            '/super-admin/tenant-announcements/create',
            "/super-admin/tenant-announcements/{$announcement->id}/edit",
            '/super-admin/client-access-logs',
        ];

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }
    }
}
