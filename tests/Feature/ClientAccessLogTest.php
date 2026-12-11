<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ClientAccessLog;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Pembayaran;
use App\Models\Siswa;
use App\Models\Spp;
use App\Models\TenantPaymentGateway;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientAccessLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_logout_and_failed_login_record_client_access_logs_with_real_ip(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin_akses',
            'password' => bcrypt('rahasia123'),
            'role' => UserRole::Admin,
        ]);
        $tenant = $this->setUpTenant($admin);
        auth()->logout();

        $headers = [
            'CF-Connecting-IP' => '110.139.23.14',
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36',
        ];

        $this->withHeaders($headers)->post('/login', [
            'login' => 'admin_akses',
            'password' => 'salah-password',
        ]);

        $failedLog = ClientAccessLog::query()->where('event', ClientAccessLog::EVENT_LOGIN_FAILED)->first();
        $this->assertNotNull($failedLog);
        $this->assertSame('110.139.23.14', $failedLog->ip_address);
        $this->assertSame('Chrome', $failedLog->browser);
        $this->assertSame('Windows', $failedLog->platform);
        $this->assertSame('admin_akses', $failedLog->metadata['username'] ?? null);

        $this->withHeaders($headers)->post('/login', [
            'login' => 'admin_akses',
            'password' => 'rahasia123',
        ])->assertRedirect();

        $loginLog = ClientAccessLog::query()->where('event', ClientAccessLog::EVENT_LOGIN)->first();
        $this->assertNotNull($loginLog);
        $this->assertSame($admin->id, $loginLog->user_id);
        $this->assertSame($tenant->id, $loginLog->tenant_id);
        $this->assertSame('110.139.23.14', $loginLog->ip_address);

        $this->withHeaders($headers)->post('/logout')->assertRedirect('/login');

        $logoutLog = ClientAccessLog::query()->where('event', ClientAccessLog::EVENT_LOGOUT)->latest('id')->first();
        $this->assertNotNull($logoutLog);
        $this->assertSame($admin->id, $logoutLog->user_id);
        $this->assertSame('110.139.23.14', $logoutLog->ip_address);
    }

    public function test_print_and_webhook_routes_record_client_access_logs(): void
    {
        $admin = User::factory()->create(['role' => UserRole::Admin]);
        $tenant = $this->setUpTenant($admin, 'SMA Demo Log', 'sma-demo-log');

        $jurusan = Jurusan::create(['kode' => 'RPL', 'nama' => 'Rekayasa Perangkat Lunak']);
        $kelas = Kelas::create(['nama_kelas' => 'X RPL 1', 'tingkat' => '10', 'jurusan_id' => $jurusan->id]);
        $spp = Spp::create([
            'kategori' => Spp::KATEGORI_SPP,
            'tipe' => Spp::TIPE_BULANAN,
            'tahun' => 2026,
            'tahun_ajaran' => '2026/2027',
            'nominal' => 250000,
        ]);
        $siswa = Siswa::create([
            'kelas_id' => $kelas->id,
            'spp_id' => $spp->id,
            'nisn' => '0099887766',
            'nis' => '2026999',
            'nama' => 'Rina Sari',
            'jenis_kelamin' => 'P',
        ]);
        $pembayaran = Pembayaran::create([
            'kode_transaksi' => 'SPP-20261211-0001',
            'user_id' => $admin->id,
            'siswa_id' => $siswa->id,
            'spp_id' => $spp->id,
            'tgl_bayar' => '2026-12-11',
            'bulan_dibayar' => 'Juli',
            'tahun_dibayar' => 2026,
            'jumlah_bayar' => 250000,
            'metode_pembayaran' => 'Tunai',
        ]);

        $this->actingAs($admin)
            ->withHeaders(['X-Forwarded-For' => '203.0.113.55, 10.0.0.1'])
            ->get(route('pembayaran.cetak', $pembayaran))
            ->assertOk();

        $printLog = ClientAccessLog::query()->where('event', ClientAccessLog::EVENT_PRINT)->first();
        $this->assertNotNull($printLog);
        $this->assertSame('203.0.113.55', $printLog->ip_address);
        $this->assertSame($tenant->id, $printLog->tenant_id);
        $this->assertSame($admin->id, $printLog->user_id);
        $this->assertSame(200, $printLog->status_code);
        $this->assertSame('pembayaran.cetak', $printLog->metadata['route'] ?? null);

        auth()->logout();

        $this->withHeaders(['CF-Connecting-IP' => '198.51.100.77'])
            ->postJson('/webhooks/tenant-payment/'.TenantPaymentGateway::PROVIDER_DOIT."/{$tenant->slug}", [])
            ->assertNotFound();

        $webhookLog = ClientAccessLog::query()->where('event', ClientAccessLog::EVENT_WEBHOOK_PAYMENT)->first();
        $this->assertNotNull($webhookLog);
        $this->assertSame('198.51.100.77', $webhookLog->ip_address);
        $this->assertSame($tenant->id, $webhookLog->tenant_id);
        $this->assertSame(404, $webhookLog->status_code);
        $this->assertSame(TenantPaymentGateway::PROVIDER_DOIT, $webhookLog->metadata['provider'] ?? null);
    }

    public function test_only_super_admin_can_access_client_access_logs_page(): void
    {
        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $schoolAdmin = User::factory()->create(['is_super_admin' => false, 'role' => UserRole::Admin]);
        $tenant = $this->setUpTenant($schoolAdmin);

        ClientAccessLog::create([
            'user_id' => $schoolAdmin->id,
            'tenant_id' => $tenant->id,
            'event' => ClientAccessLog::EVENT_LOGIN,
            'ip_address' => '114.10.20.30',
            'method' => 'POST',
            'path' => '/login',
            'status_code' => 200,
            'browser' => 'Chrome',
            'platform' => 'Windows',
            'created_at' => now(),
        ]);

        $this->actingAs($schoolAdmin)
            ->get('/super-admin/client-access-logs')
            ->assertForbidden();

        $this->actingAs($superAdmin);
        Filament::setCurrentPanel(Filament::getPanel('super-admin'));

        $this->get('/super-admin/client-access-logs')
            ->assertOk()
            ->assertSee('Log Akses Client')
            ->assertSee('114.10.20.30')
            ->assertSee('Login Berhasil');
    }
}
