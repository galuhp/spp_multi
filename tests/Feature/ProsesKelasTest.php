<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\EntriPembayaranKasir;
use App\Filament\Pages\KelulusanSiswa;
use App\Filament\Pages\KenaikanKelas;
use App\Filament\Pages\TagihanSiswa;
use App\Filament\Resources\Siswas\Pages\ListSiswas;
use App\Models\Jurusan;
use App\Models\Kelas;
use App\Models\Pembayaran;
use App\Models\ProsesKelasBatch;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Models\Spp;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Support\KenaikanKelas\ProsesKelasService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProsesKelasTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Jurusan $jurusan;

    private TahunAjaran $asal;

    private TahunAjaran $tujuan;

    private Spp $spp;

    private ProsesKelasService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => UserRole::Admin]);
        $this->setUpTenant($this->admin);
        $this->jurusan = Jurusan::query()->create([
            'kode' => 'RPL',
            'nama' => 'Rekayasa Perangkat Lunak',
        ]);

        $this->asal = TahunAjaran::query()->create([
            'nama' => '2027/2028',
            'tanggal_mulai' => '2027-07-01',
            'tanggal_selesai' => '2028-06-30',
            'aktif' => true,
        ]);

        $this->tujuan = TahunAjaran::query()->create([
            'nama' => '2028/2029',
            'tanggal_mulai' => '2028-07-01',
            'tanggal_selesai' => '2029-06-30',
            'aktif' => false,
        ]);

        $this->spp = Spp::query()->create([
            'kategori' => Spp::KATEGORI_SPP,
            'tipe' => Spp::TIPE_BULANAN,
            'nama' => 'SPP',
            'tahun' => 2027,
            'tahun_ajaran' => '2027/2028',
            'nominal' => 250000,
        ]);

        $this->service = app(ProsesKelasService::class);
        $this->actingAs($this->admin);
    }

    public function test_naik_kelas_dua_kali_tidak_menggandakan_riwayat(): void
    {
        $kelasAsal = $this->buatKelas('10', $this->asal, 'X RPL 1');
        $kelasTujuan = $this->buatKelas('11', $this->tujuan, 'XI RPL 1');
        $siswa = $this->buatSiswa($kelasAsal);

        RiwayatKelas::query()->updateOrCreate(
            [
                'siswa_id' => $siswa->id,
                'tahun_ajaran_id' => $this->asal->id,
            ],
            [
                'kelas_id' => $kelasAsal->id,
                'status' => RiwayatKelas::STATUS_AKTIF,
            ]
        );

        $keputusan = [
            $siswa->id => [
                'status' => RiwayatKelas::STATUS_NAIK,
                'kelas_tujuan_id' => $kelasTujuan->id,
            ],
        ];

        $pertama = $this->service->naikKelas(
            $this->asal->id,
            $this->tujuan->id,
            $kelasAsal->id,
            $keputusan,
            $this->admin->id,
        );

        $this->assertSame(1, $pertama['diproses']);
        $this->assertDatabaseHas('riwayat_kelas', [
            'siswa_id' => $siswa->id,
            'tahun_ajaran_id' => $this->tujuan->id,
            'status' => RiwayatKelas::STATUS_AKTIF,
        ]);
        $this->assertSame($kelasTujuan->id, $siswa->fresh()->kelas_id);

        $kedua = $this->service->naikKelas(
            $this->asal->id,
            $this->tujuan->id,
            $kelasAsal->id,
            $keputusan,
            $this->admin->id,
        );

        $this->assertSame(0, $kedua['diproses']);
        $this->assertNotEmpty($kedua['dilewati']);
        $this->assertSame(1, RiwayatKelas::query()
            ->where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $this->tujuan->id)
            ->count());
    }

    public function test_siswa_tingkat_akhir_tidak_bisa_naik_kelas(): void
    {
        $kelasAsal = $this->buatKelas('12', $this->asal, 'XII RPL 1');
        $kelasTujuan = $this->buatKelas('12', $this->tujuan, 'XII RPL 1');
        $siswa = $this->buatSiswa($kelasAsal);

        $hasil = $this->service->naikKelas(
            $this->asal->id,
            $this->tujuan->id,
            $kelasAsal->id,
            [
                $siswa->id => [
                    'status' => RiwayatKelas::STATUS_NAIK,
                    'kelas_tujuan_id' => $kelasTujuan->id,
                ],
            ],
            $this->admin->id,
        );

        $this->assertSame(0, $hasil['diproses']);
        $this->assertNotEmpty($hasil['pesan']);
        $this->assertDatabaseMissing('riwayat_kelas', [
            'siswa_id' => $siswa->id,
            'tahun_ajaran_id' => $this->tujuan->id,
        ]);
    }

    public function test_kelulusan_dengan_tunggakan_tetap_diarsipkan_dan_tunggakan_tercatat(): void
    {
        Carbon::setTestNow('2028-06-30');
        $kelas = $this->buatKelas('12', $this->asal, 'XII RPL 1');
        $siswa = $this->buatSiswa($kelas, ['tanggal_masuk' => '2027-07-01']);

        RiwayatKelas::query()->updateOrCreate(
            [
                'siswa_id' => $siswa->id,
                'tahun_ajaran_id' => $this->asal->id,
            ],
            [
                'kelas_id' => $kelas->id,
                'status' => RiwayatKelas::STATUS_AKTIF,
            ]
        );

        $tunggakan = $this->service->tunggakan($siswa->fresh());
        $this->assertSame(12, $tunggakan['jumlah_bulan']);
        $this->assertSame(3000000, $tunggakan['nominal']);

        // Siswa dengan tunggakan tidak dapat diluluskan
        $hasilTolak = $this->service->luluskan(
            $this->asal->id,
            $kelas->id,
            [$siswa->id],
            '2028-06-20',
            $this->admin->id,
        );
        $this->assertSame(0, $hasilTolak['diproses']);
        $this->assertNotEmpty($hasilTolak['dilewati']);

        // Setelah seluruh tunggakan dilunasi
        foreach (Pembayaran::TAHUN_AJARAN_BULAN_LIST as $bln) {
            $thn = in_array($bln, ['Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'], true) ? 2027 : 2028;
            Pembayaran::query()->create([
                'kode_transaksi' => 'SPP-'.uniqid(),
                'siswa_id' => $siswa->id,
                'spp_id' => $this->spp->id,
                'user_id' => $this->admin->id,
                'jumlah_bayar' => 250000,
                'bulan_dibayar' => $bln,
                'tahun_dibayar' => $thn,
                'tgl_bayar' => '2028-06-19',
                'metode_pembayaran' => 'Tunai',
            ]);
        }

        $hasil = $this->service->luluskan(
            $this->asal->id,
            $kelas->id,
            [$siswa->id],
            '2028-06-20',
            $this->admin->id,
        );

        $this->assertSame(1, $hasil['diproses']);

        $siswa->refresh();
        $this->assertTrue($siswa->is_archived);
        $this->assertSame('lulus', $siswa->status);
        $this->assertSame('2028-06-20', $siswa->tanggal_lulus?->format('Y-m-d'));
        $this->assertNotNull($siswa->archived_at);

        $this->assertDatabaseHas('riwayat_kelas', [
            'siswa_id' => $siswa->id,
            'tahun_ajaran_id' => $this->asal->id,
            'status' => RiwayatKelas::STATUS_LULUS,
        ]);

        $this->assertDatabaseHas('proses_kelas_batch', [
            'id' => $hasil['batch']?->id,
            'jenis' => ProsesKelasBatch::JENIS_KELULUSAN,
            'jumlah_siswa' => 1,
        ]);
    }

    public function test_loket_menyembunyikan_arsip_dan_menampilkannya_dengan_opsi_sertakan_arsip(): void
    {
        $kelas = $this->buatKelas('12', $this->asal, 'XII RPL 1');

        $aktif = $this->buatSiswa($kelas, ['nama' => 'Siswa Aktif', 'nisn' => '1111111111', 'nis' => '11111111']);
        $arsip = $this->buatSiswa($kelas, [
            'nama' => 'Alumni Arsip',
            'nisn' => '2222222222',
            'nis' => '22222222',
            'status' => 'lulus',
            'is_archived' => true,
            'archived_at' => now(),
            'tanggal_lulus' => '2028-06-20',
        ]);

        Livewire::test(EntriPembayaranKasir::class)
            ->set('cari', 'Siswa')
            ->assertSee($aktif->nama)
            ->assertDontSee($arsip->nama);

        Livewire::test(EntriPembayaranKasir::class)
            ->set('cari', 'Alumni')
            ->assertDontSee($arsip->nama);

        Livewire::test(ListSiswas::class)
            ->filterTable('arsip', 'arsip')
            ->assertCanSeeTableRecords([$arsip])
            ->assertCanNotSeeTableRecords([$aktif]);
    }

    public function test_daftar_siswa_default_menyembunyikan_arsip(): void
    {
        $kelas = $this->buatKelas('12', $this->asal, 'XII RPL 1');

        $aktif = $this->buatSiswa($kelas, ['nama' => 'Siswa Aktif', 'nisn' => '3333333333', 'nis' => '33333333']);
        $arsip = $this->buatSiswa($kelas, [
            'nama' => 'Alumni Arsip',
            'nisn' => '4444444444',
            'nis' => '44444444',
            'status' => 'lulus',
            'is_archived' => true,
            'archived_at' => now(),
            'tanggal_lulus' => '2028-06-20',
        ]);

        Livewire::test(ListSiswas::class)
            ->assertCanSeeTableRecords([$aktif])
            ->assertCanNotSeeTableRecords([$arsip]);
    }

    public function test_halaman_kenaikan_dan_kelulusan_dapat_dibuka_admin(): void
    {
        $this->get(KenaikanKelas::getUrl())->assertOk();
        $this->get(KelulusanSiswa::getUrl())->assertOk();
    }

    public function test_tahun_ajaran_tujuan_tidak_boleh_sama_dengan_tahun_ajaran_asal(): void
    {
        Livewire::test(KenaikanKelas::class)
            ->set('tahun_ajaran_asal_id', $this->asal->id)
            ->assertSet('tahun_ajaran_tujuan_id', $this->tujuan->id)
            ->set('tahun_ajaran_tujuan_id', $this->asal->id)
            ->assertSet('tahun_ajaran_tujuan_id', null)
            ->assertSet('galat', 'Tahun ajaran tujuan tidak boleh sama dengan tahun ajaran asal.');
    }

    public function test_opsi_tahun_ajaran_tujuan_tidak_memuat_tahun_ajaran_asal(): void
    {
        $tahunSebelumnya = TahunAjaran::query()->firstOrCreate(
            ['nama' => '2026/2027'],
            [
                'tanggal_mulai' => '2026-07-01',
                'tanggal_selesai' => '2027-06-30',
                'aktif' => false,
            ]
        );

        $component = Livewire::test(KenaikanKelas::class)
            ->set('tahun_ajaran_asal_id', $this->asal->id);

        $options = $component->instance()->getTahunAjaranTujuanOptionsProperty();

        $this->assertArrayNotHasKey($this->asal->id, $options);
        $this->assertArrayNotHasKey($tahunSebelumnya->id, $options);
        $this->assertArrayHasKey($this->tujuan->id, $options);

        // Memilih tahun ajaran tujuan yang lebih kecil dari asal harus ditolak
        $component->set('tahun_ajaran_tujuan_id', $tahunSebelumnya->id)
            ->assertSet('tahun_ajaran_tujuan_id', null)
            ->assertSet('galat', 'Tahun ajaran tujuan harus lebih besar dari tahun ajaran asal.');
    }

    public function test_tagihan_siswa_mendukung_pencarian_nama_dan_filter_kelas(): void
    {
        $kelas = $this->buatKelas('12', $this->asal, 'XII RPL 1');

        $siswa = $this->buatSiswa($kelas, [
            'nama' => 'Budi Santoso',
            'nisn' => '5555555555',
            'nis' => '55555555',
        ]);

        $this->buatSiswa($kelas, [
            'nama' => 'Alumni Arsip',
            'nisn' => '6666666666',
            'nis' => '66666666',
            'status' => 'lulus',
            'is_archived' => true,
            'archived_at' => now(),
            'tanggal_lulus' => '2028-06-20',
        ]);

        Livewire::test(TagihanSiswa::class)
            ->assertSet('cara_pilih', 'cari')
            ->set('cari', 'Budi')
            ->assertSee('Budi Santoso')
            ->set('cari', 'Alumni')
            ->assertDontSee('Alumni Arsip')
            ->set('cara_pilih', 'kelas')
            ->set('kelas_id', $kelas->id)
            ->assertSet('selectedSiswaId', $siswa->id)
            ->assertSee('Budi Santoso');
    }

    public function test_petugas_dapat_menjalankan_kenaikan_kelas(): void
    {
        $petugas = User::factory()->create(['role' => UserRole::Petugas]);
        $this->actingAs($petugas);

        $kelasAsal = $this->buatKelas('10', $this->asal, 'X RPL 1');
        $kelasTujuan = $this->buatKelas('11', $this->tujuan, 'XI RPL 1');
        $siswa = $this->buatSiswa($kelasAsal);

        $hasil = $this->service->naikKelas(
            $this->asal->id,
            $this->tujuan->id,
            $kelasAsal->id,
            [
                $siswa->id => [
                    'status' => RiwayatKelas::STATUS_NAIK,
                    'kelas_tujuan_id' => $kelasTujuan->id,
                ],
            ],
            $petugas->id,
        );

        $this->assertSame(1, $hasil['diproses']);
    }

    public function test_batalkan_batch_ditolak_jika_sudah_ada_pembayaran(): void
    {
        $kelasAsal = $this->buatKelas('10', $this->asal, 'X RPL 1');
        $kelasTujuan = $this->buatKelas('11', $this->tujuan, 'XI RPL 1');
        $siswa = $this->buatSiswa($kelasAsal);

        RiwayatKelas::query()->updateOrCreate(
            [
                'siswa_id' => $siswa->id,
                'tahun_ajaran_id' => $this->asal->id,
            ],
            [
                'kelas_id' => $kelasAsal->id,
                'status' => RiwayatKelas::STATUS_AKTIF,
            ]
        );

        $hasil = $this->service->naikKelas(
            $this->asal->id,
            $this->tujuan->id,
            $kelasAsal->id,
            [
                $siswa->id => [
                    'status' => RiwayatKelas::STATUS_NAIK,
                    'kelas_tujuan_id' => $kelasTujuan->id,
                ],
            ],
            $this->admin->id,
        );

        Pembayaran::query()->create([
            'kode_transaksi' => 'SPP-TEST-0001',
            'user_id' => $this->admin->id,
            'siswa_id' => $siswa->id,
            'spp_id' => $this->spp->id,
            'tgl_bayar' => '2028-07-10',
            'bulan_dibayar' => 'Juli',
            'tahun_dibayar' => 2028,
            'jumlah_bayar' => 250000,
            'metode_pembayaran' => 'Tunai',
        ]);

        $batal = $this->service->batalkan($hasil['batch']);

        $this->assertFalse($batal['berhasil']);
        $this->assertNotNull($batal['alasan']);
        $this->assertSame(ProsesKelasBatch::STATUS_SELESAI, $hasil['batch']->fresh()->status);
    }

    public function test_batch_kenaikan_kelas_otomatis_mengisi_tujuan_dan_mendukung_override_lintas_kelas(): void
    {
        // Kasus SMK: X RPL 1 & X RPL 2 -> otomatis memilih XI RPL 1 untuk kelas asal X RPL 1
        $kelasAsalSmk = $this->buatKelas('10', $this->asal, 'X RPL 1');
        $kelasTujuanSmk1 = $this->buatKelas('11', $this->tujuan, 'XI RPL 1');
        $kelasTujuanSmk2 = $this->buatKelas('11', $this->tujuan, 'XI RPL 2');

        $siswaA = $this->buatSiswa($kelasAsalSmk, ['nama' => 'Andi', 'nisn' => '1000000001', 'nis' => '10000001']);
        $siswaB = $this->buatSiswa($kelasAsalSmk, ['nama' => 'Budi', 'nisn' => '1000000002', 'nis' => '10000002']);

        $component = Livewire::test(KenaikanKelas::class)
            ->set('tahun_ajaran_asal_id', $this->asal->id)
            ->set('tahun_ajaran_tujuan_id', $this->tujuan->id)
            ->set('kelas_asal_id', $kelasAsalSmk->id)
            ->assertSet('kelas_tujuan_batch_id', $kelasTujuanSmk1->id)
            ->assertSet("keputusan.{$siswaA->id}.kelas_tujuan_id", $kelasTujuanSmk1->id)
            ->assertSet("keputusan.{$siswaB->id}.kelas_tujuan_id", $kelasTujuanSmk1->id);

        // Ubah Kelas Tujuan Batch ke XI RPL 2 -> semua siswa naik otomatis ikut berubah ke XI RPL 2
        $component->set('kelas_tujuan_batch_id', $kelasTujuanSmk2->id)
            ->assertSet("keputusan.{$siswaA->id}.kelas_tujuan_id", $kelasTujuanSmk2->id)
            ->assertSet("keputusan.{$siswaB->id}.kelas_tujuan_id", $kelasTujuanSmk2->id);

        // User tetap bisa manual pilih kelas tujuan berbeda untuk 1 siswa (misal Siswa B pindah ke XI RPL 1)
        $component->set("keputusan.{$siswaB->id}.kelas_tujuan_id", $kelasTujuanSmk1->id)
            ->call('pratinjau')
            ->assertSet('pratinjau', true)
            ->call('eksekusi');

        $this->assertSame($kelasTujuanSmk2->id, $siswaA->fresh()->kelas_id);
        $this->assertSame($kelasTujuanSmk1->id, $siswaB->fresh()->kelas_id);
    }

    public function test_kenaikan_kelas_sd_lintas_nama_kelas_dan_tingkat(): void
    {
        $jurusanUmum = Jurusan::query()->create(['kode' => 'UMUM', 'nama' => 'Umum']);

        $kelas1A = Kelas::query()->create([
            'tahun_ajaran_id' => $this->asal->id,
            'jurusan_id' => $jurusanUmum->id,
            'nama_kelas' => 'Kelas 1A',
            'tingkat' => '1',
        ]);

        $kelas2B = Kelas::query()->create([
            'tahun_ajaran_id' => $this->tujuan->id,
            'jurusan_id' => $this->jurusan->id, // bahkan jika berbeda/lintas pengelompokan
            'nama_kelas' => 'Kelas 2B - Unggulan',
            'tingkat' => '2',
        ]);

        $siswaSd = $this->buatSiswa($kelas1A, ['nama' => 'Citra SD', 'nisn' => '2000000001', 'nis' => '20000001']);

        Livewire::test(KenaikanKelas::class)
            ->set('tahun_ajaran_asal_id', $this->asal->id)
            ->set('tahun_ajaran_tujuan_id', $this->tujuan->id)
            ->set('kelas_asal_id', $kelas1A->id)
            ->assertSet('kelas_tujuan_batch_id', $kelas2B->id)
            ->assertSet("keputusan.{$siswaSd->id}.kelas_tujuan_id", $kelas2B->id)
            ->call('pratinjau')
            ->call('eksekusi');

        $this->assertSame($kelas2B->id, $siswaSd->fresh()->kelas_id);
    }

    public function test_siswa_masuk_2026_kelas_9_naik_ke_kelas_10_di_tahun_depan_dengan_master_kelas(): void
    {
        TahunAjaran::query()->update(['aktif' => false]);
        $ta2627 = TahunAjaran::query()->firstOrCreate(['nama' => '2026/2027'], ['aktif' => true]);
        $ta2627->update(['aktif' => true]);
        $ta2728 = TahunAjaran::query()->firstOrCreate(['nama' => '2027/2028'], ['aktif' => false]);
        $ta2728->update(['aktif' => false]);

        $spp2627 = Spp::query()->create([
            'nama' => 'SPP',
            'tipe' => Spp::TIPE_BULANAN,
            'tahun_ajaran' => '2026/2027',
            'tingkat' => '9',
            'kategori' => Spp::KATEGORI_SPP,
            'tahun' => 2026,
            'nominal' => 250000,
        ]);

        $spp2728 = Spp::query()->create([
            'nama' => 'SPP',
            'tipe' => Spp::TIPE_BULANAN,
            'tahun_ajaran' => '2027/2028',
            'tingkat' => '10',
            'kategori' => Spp::KATEGORI_SPP,
            'tahun' => 2027,
            'nominal' => 300000,
        ]);

        // Master Kelas lintas tahun ajaran (tahun_ajaran_id = null)
        $kelas9 = Kelas::query()->create([
            'tahun_ajaran_id' => null,
            'jurusan_id' => $this->jurusan->id,
            'nama_kelas' => 'IX RPL 1',
            'tingkat' => '9',
        ]);

        $kelas10 = Kelas::query()->create([
            'tahun_ajaran_id' => null,
            'jurusan_id' => $this->jurusan->id,
            'nama_kelas' => 'X RPL 1',
            'tingkat' => '10',
        ]);

        // Siswa A masuk tahun 2026 di kelas 9 pada TA 2026/2027
        $siswaA = Siswa::query()->create([
            'kelas_id' => $kelas9->id,
            'spp_id' => $spp2627->id,
            'tahun_masuk' => 2026,
            'nisn' => '2026000001',
            'nis' => '20260001',
            'nama' => 'Siswa A Angkatan 2026',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ]);

        RiwayatKelas::query()->updateOrCreate(
            [
                'siswa_id' => $siswaA->id,
                'tahun_ajaran_id' => $ta2627->id,
            ],
            [
                'kelas_id' => $kelas9->id,
                'spp_id' => $spp2627->id,
                'status' => 'aktif',
            ]
        );

        // Pastikan riwayat awal di TA 2026/2027 tercatat di Kelas 9
        $riwayatAwal = RiwayatKelas::query()
            ->where('siswa_id', $siswaA->id)
            ->where('tahun_ajaran_id', $ta2627->id)
            ->first();
        $this->assertNotNull($riwayatAwal);
        $this->assertSame($kelas9->id, $riwayatAwal->kelas_id);
        $this->assertSame($spp2627->id, $riwayatAwal->spp_id);

        $comp = Livewire::test(KenaikanKelas::class)
            ->set('tahun_ajaran_asal_id', $ta2627->id)
            ->set('tahun_ajaran_tujuan_id', $ta2728->id)
            ->set('kelas_asal_id', $kelas9->id)
            ->assertSet('kelas_tujuan_batch_id', $kelas10->id)
            ->assertSet("keputusan.{$siswaA->id}.kelas_tujuan_id", $kelas10->id)
            ->call('pratinjau')
            ->call('eksekusi');

        $siswaA->refresh();
        $this->assertSame(2026, $siswaA->tahun_masuk);
        $this->assertSame($kelas10->id, $siswaA->kelas_id);
        $this->assertSame($spp2728->id, $siswaA->spp_id);

        // Riwayat di TA 2027/2028 tercatat di Kelas 10 dengan tarif SPP 2027/2028
        $riwayat2728 = RiwayatKelas::query()
            ->where('siswa_id', $siswaA->id)
            ->where('tahun_ajaran_id', $ta2728->id)
            ->first();
        $this->assertNotNull($riwayat2728);
        $this->assertSame($kelas10->id, $riwayat2728->kelas_id);
        $this->assertSame($spp2728->id, $riwayat2728->spp_id);
    }

    public function test_opsi_kelas_tujuan_hanya_menampilkan_tingkat_yang_lebih_besar_dari_kelas_asal(): void
    {
        $kelasAsal10 = $this->buatKelas('10', $this->asal, 'X RPL 1');

        $kelasTujuan9 = $this->buatKelas('9', $this->tujuan, 'IX SMP');
        $kelasTujuan10 = $this->buatKelas('10', $this->tujuan, 'X RPL 2');
        $kelasTujuan11 = $this->buatKelas('11', $this->tujuan, 'XI RPL 1');
        $kelasTujuan12 = $this->buatKelas('12', $this->tujuan, 'XII RPL 1');

        $this->buatSiswa($kelasAsal10, ['nama' => 'Siswa Test Level']);

        $component = Livewire::test(KenaikanKelas::class)
            ->set('tahun_ajaran_asal_id', $this->asal->id)
            ->set('tahun_ajaran_tujuan_id', $this->tujuan->id)
            ->set('kelas_asal_id', $kelasAsal10->id);

        $opsiTujuan = $component->get('kelasTujuanOptions');
        $this->assertArrayNotHasKey($kelasTujuan9->id, $opsiTujuan, 'Kelas tingkat 9 tidak boleh ada di pilihan naik kelas');
        $this->assertArrayNotHasKey($kelasTujuan10->id, $opsiTujuan, 'Kelas tingkat 10 (sama) tidak boleh ada di pilihan naik kelas');
        $this->assertArrayHasKey($kelasTujuan11->id, $opsiTujuan, 'Kelas tingkat 11 harus ada di pilihan naik kelas');
        $this->assertArrayHasKey($kelasTujuan12->id, $opsiTujuan, 'Kelas tingkat 12 harus ada di pilihan naik kelas');

        $opsiTinggal = $component->get('kelasTinggalOptions');
        $this->assertArrayHasKey($kelasTujuan10->id, $opsiTinggal, 'Kelas tingkat 10 harus ada di pilihan tinggal kelas');
        $this->assertArrayNotHasKey($kelasTujuan11->id, $opsiTinggal, 'Kelas tingkat 11 tidak boleh ada di pilihan tinggal kelas');
    }

    public function test_kenaikan_kelas_menolak_tingkat_tujuan_yang_sama_atau_lebih_rendah(): void
    {
        $kelasAsal = $this->buatKelas('10', $this->asal, 'X RPL 1');
        $kelasSama = $this->buatKelas('10', $this->tujuan, 'X RPL 2');
        $kelasTurun = $this->buatKelas('9', $this->tujuan, 'IX RPL');
        $kelasNaik = $this->buatKelas('11', $this->tujuan, 'XI RPL 1');

        $siswa = $this->buatSiswa($kelasAsal, ['nama' => 'Siswa Uji Validasi']);

        $component = Livewire::test(KenaikanKelas::class)
            ->set('tahun_ajaran_asal_id', $this->asal->id)
            ->set('tahun_ajaran_tujuan_id', $this->tujuan->id)
            ->set('kelas_asal_id', $kelasAsal->id);

        // Uji coba set batch ke kelas tingkat sama
        $component->set('kelas_tujuan_batch_id', $kelasSama->id)
            ->assertSet('kelas_tujuan_batch_id', null)
            ->assertSet('galat', 'Tingkatan tujuan harus lebih besar dari tingkatan asal.');

        // Uji coba set per-siswa ke kelas tingkat sama
        $component->set("keputusan.{$siswa->id}.kelas_tujuan_id", $kelasSama->id)
            ->assertSet("keputusan.{$siswa->id}.kelas_tujuan_id", null)
            ->assertSet('galat', 'Tingkatan tujuan harus lebih besar dari tingkatan asal.');

        // Uji coba set per-siswa ke kelas tingkat lebih rendah
        $component->set("keputusan.{$siswa->id}.kelas_tujuan_id", $kelasTurun->id)
            ->assertSet("keputusan.{$siswa->id}.kelas_tujuan_id", null)
            ->assertSet('galat', 'Tingkatan tujuan harus lebih besar dari tingkatan asal.');

        // Set ke kelas tingkat lebih besar harus berhasil
        $component->set("keputusan.{$siswa->id}.kelas_tujuan_id", $kelasNaik->id)
            ->assertSet("keputusan.{$siswa->id}.kelas_tujuan_id", $kelasNaik->id);
    }

    public function test_service_naik_kelas_melewati_siswa_jika_tingkat_tujuan_tidak_lebih_besar(): void
    {
        $kelasAsal = $this->buatKelas('10', $this->asal, 'X RPL 1');
        $kelasSama = $this->buatKelas('10', $this->tujuan, 'X RPL 2');
        $siswa = $this->buatSiswa($kelasAsal, ['nama' => 'Siswa Coba Service']);

        RiwayatKelas::query()->updateOrCreate(
            [
                'siswa_id' => $siswa->id,
                'tahun_ajaran_id' => $this->asal->id,
            ],
            [
                'kelas_id' => $kelasAsal->id,
                'status' => RiwayatKelas::STATUS_AKTIF,
            ]
        );

        $hasil = $this->service->naikKelas(
            $this->asal->id,
            $this->tujuan->id,
            $kelasAsal->id,
            [
                $siswa->id => [
                    'status' => RiwayatKelas::STATUS_NAIK,
                    'kelas_tujuan_id' => $kelasSama->id,
                ],
            ],
            $this->admin->id,
        );

        $this->assertSame(0, $hasil['diproses']);
        $this->assertCount(1, $hasil['dilewati']);
        $this->assertStringContainsString('harus lebih besar dari tingkatan asal', $hasil['dilewati'][0]);
    }

    private function buatKelas(string $tingkat, TahunAjaran $tahunAjaran, string $nama): Kelas
    {
        return Kelas::query()->create([
            'tahun_ajaran_id' => $tahunAjaran->id,
            'jurusan_id' => $this->jurusan->id,
            'nama_kelas' => $nama,
            'tingkat' => $tingkat,
        ]);
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatSiswa(Kelas $kelas, array $atribut = []): Siswa
    {
        return Siswa::query()->create(array_merge([
            'kelas_id' => $kelas->id,
            'spp_id' => $this->spp->id,
            'nisn' => '0012345678',
            'nis' => '12345678',
            'nama' => 'Budi Santoso',
            'jenis_kelamin' => 'L',
            'status' => 'aktif',
        ], $atribut));
    }
}
