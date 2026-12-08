<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Support\ImporSiswa\PembacaNilai;
use App\Support\Pembayaran\SubsidiSiswaService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

#[Fillable([
    'user_id',
    'kelas_id',
    'spp_id',
    'nisn',
    'nik',
    'nis',
    'nama',
    'tempat_lahir',
    'tanggal_lahir',
    'agama',
    'jenis_kelamin',
    'alamat',
    'tanggal_masuk',
    'tahun_masuk',
    'status',
    'no_telp',
    'is_archived',
    'archived_at',
    'tanggal_lulus',
])]
class Siswa extends Model
{
    use BelongsToTenant;
    use HasFactory;

    /**
     * Auto-fill tahun_masuk, sync initial RiwayatKelas, and prevent deleting a student with payment history.
     */
    protected static function booted(): void
    {
        static::saving(function (Siswa $siswa): void {
            if (filled($siswa->no_telp)) {
                $siswa->no_telp = PembacaNilai::normalisasiHp((string) $siswa->no_telp) ?? trim((string) $siswa->no_telp);
            }

            if ($siswa->kelas_id && (blank($siswa->spp_id) || ($siswa->exists && $siswa->isDirty('kelas_id') && ! $siswa->isDirty('spp_id')))) {
                $kelas = $siswa->relationLoaded('kelas') ? $siswa->kelas : Kelas::with('tahunAjaran')->find($siswa->kelas_id);
                if ($kelas) {
                    $tarif = Spp::untukKelas($kelas);
                    if ($tarif) {
                        $siswa->spp_id = $tarif->id;
                    }
                }
            }
        });

        static::creating(function (Siswa $siswa): void {
            if (filled($siswa->tahun_masuk)) {
                return;
            }

            if ($siswa->tanggal_masuk) {
                $siswa->tahun_masuk = (int) $siswa->tanggal_masuk->format('Y');

                return;
            }

            $tahunKelas = null;

            if ($siswa->kelas_id) {
                $kelas = $siswa->relationLoaded('kelas')
                    ? $siswa->kelas
                    : Kelas::with('tahunAjaran')->find($siswa->kelas_id);

                $namaTahunAjaran = $kelas?->tahunAjaran?->nama;

                if ($namaTahunAjaran !== null && preg_match('/^(\d{4})/', $namaTahunAjaran, $m)) {
                    $tahunKelas = (int) $m[1];
                }
            }

            // Tahun ajaran kelas adalah acuan utama untuk siswa baru.
            // Tarif SPP bisa saja masih menunjuk tahun ajaran lama.
            if ($tahunKelas !== null) {
                $siswa->tahun_masuk = $tahunKelas;

                return;
            }

            if ($siswa->spp_id && ($spp = Spp::find($siswa->spp_id))) {
                $siswa->tahun_masuk = Pembayaran::tahunMulaiTarif($spp);

                return;
            }

            $siswa->tahun_masuk = (int) now()->year;
        });

        static::created(function (Siswa $siswa): void {
            if (! $siswa->kelas_id) {
                return;
            }

            $kelas = Kelas::find($siswa->kelas_id);
            $tahunAjaranId = $kelas?->tahun_ajaran_id
                ?: TahunAjaran::query()->where('aktif', true)->value('id')
                ?: TahunAjaran::query()->orderByDesc('nama')->value('id');

            if ($tahunAjaranId) {
                RiwayatKelas::query()->firstOrCreate(
                    [
                        'siswa_id' => $siswa->id,
                        'tahun_ajaran_id' => $tahunAjaranId,
                    ],
                    [
                        'kelas_id' => $siswa->kelas_id,
                        'spp_id' => $siswa->spp_id,
                        'status' => $siswa->status === 'lulus'
                            ? RiwayatKelas::STATUS_LULUS
                            : RiwayatKelas::STATUS_AKTIF,
                    ],
                );
            }
        });

        static::deleting(function (Siswa $siswa): void {
            if ($siswa->pembayarans()->exists()) {
                throw new RuntimeException('Siswa dengan riwayat pembayaran tidak dapat dihapus. Arsipkan data siswa.');
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tanggal_lahir' => 'date',
            'tanggal_masuk' => 'date',
            'tahun_masuk' => 'integer',
            'is_archived' => 'boolean',
            'archived_at' => 'datetime',
            'tanggal_lulus' => 'date',
        ];
    }

    /**
     * Only students that are active and not archived.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_archived', false)->where('status', 'aktif');
    }

    /**
     * Exclude archived students.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeTanpaArsip(Builder $query): Builder
    {
        return $query->where('is_archived', false);
    }

    /**
     * Only archived students.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeArsip(Builder $query): Builder
    {
        return $query->where('is_archived', true);
    }

    /**
     * Determine whether this student is archived.
     */
    public function isArchived(): bool
    {
        return (bool) $this->is_archived;
    }

    /**
     * User account associated with this student (optional login).
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Class that this student belongs to.
     */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /**
     * SPP tariff assigned to this student.
     */
    public function spp(): BelongsTo
    {
        return $this->belongsTo(Spp::class);
    }

    /**
     * Payment records for this student.
     */
    public function pembayarans(): HasMany
    {
        return $this->hasMany(Pembayaran::class);
    }

    /**
     * Government-covered fee markers for this student.
     */
    public function tanggunganPemerintah(): HasMany
    {
        return $this->hasMany(SiswaTanggunganPemerintah::class);
    }

    /**
     * Subsidies / fee discounts assigned to this student.
     */
    public function subsidies(): HasMany
    {
        return $this->hasMany(SiswaSubsidi::class);
    }

    /**
     * Get active subsidy for a specific tariff and period.
     */
    public function subsidiUntukTarif(?Spp $spp, ?string $bulan = null, ?int $tahun = null, ?TahunAjaran $tahunAjaran = null): ?SiswaSubsidi
    {
        return app(SubsidiSiswaService::class)->subsidiUntuk($this, $spp, $bulan, $tahun, $tahunAjaran);
    }

    /**
     * Get effective obligation amount payable by student after subsidy.
     */
    public function kewajibanBayar(?Spp $spp, ?string $bulan = null, ?int $tahun = null, ?TahunAjaran $tahunAjaran = null): int
    {
        return app(SubsidiSiswaService::class)->kewajibanSiswa($this, $spp, $bulan, $tahun, $tahunAjaran);
    }

    /**
     * Guardian data of this student.
     */
    public function wali(): HasOne
    {
        return $this->hasOne(Wali::class);
    }

    /**
     * Class history of this student per academic year.
     */
    public function riwayatKelas(): HasMany
    {
        return $this->hasMany(RiwayatKelas::class);
    }

    /**
     * Total amount paid by this student.
     */
    public function totalDibayar(): int
    {
        return (int) $this->pembayarans()->whereNull('void_at')->sum('jumlah_bayar');
    }

    /**
     * Check if a specific month and year has been fully paid.
     */
    public function sudahBayar(string $bulan, int $tahun): bool
    {
        $nominal = (int) ($this->spp?->nominal ?? 0);

        if ($nominal <= 0) {
            return false;
        }

        return (int) $this->pembayarans()
            ->whereNull('void_at')
            ->where('spp_id', $this->spp_id)
            ->where('bulan_dibayar', $bulan)
            ->where('tahun_dibayar', $tahun)
            ->sum('jumlah_bayar') >= $nominal;
    }

    /**
     * Resolves the student's admission year (e.g. 2026).
     */
    public function tahunMasuk(): int
    {
        if (filled($this->tahun_masuk) && (int) $this->tahun_masuk > 2000) {
            return (int) $this->tahun_masuk;
        }

        if ($this->tanggal_masuk) {
            return (int) Carbon::parse($this->tanggal_masuk)->format('Y');
        }

        $taNama = $this->riwayatKelas()
            ->with('tahunAjaran')
            ->get()
            ->sortBy(fn ($r) => $r->tahunAjaran?->tanggal_mulai ?? $r->tahunAjaran?->nama)
            ->first()
            ?->tahunAjaran?->nama;

        if ($taNama && preg_match('/(\d{4})/', $taNama, $m)) {
            return (int) $m[1];
        }

        if ($this->kelas?->tahunAjaran?->nama && preg_match('/(\d{4})/', $this->kelas->tahunAjaran->nama, $m)) {
            return (int) $m[1];
        }

        if ($this->spp_id && ($spp = $this->spp ?? Spp::find($this->spp_id))) {
            return Pembayaran::tahunMulaiTarif($spp);
        }

        return (int) now()->year;
    }

    /**
     * Determine if a given billing period (month + calendar year) is during or after the student's admission.
     */
    public function sudahMasukPadaPeriode(string $bulan, int $tahun): bool
    {
        $tahunMasuk = $this->tahunMasuk();

        if ($this->tanggal_masuk) {
            $bulanMap = [
                'Januari' => 1, 'Februari' => 2, 'Maret' => 3, 'April' => 4,
                'Mei' => 5, 'Juni' => 6, 'Juli' => 7, 'Agustus' => 8,
                'September' => 9, 'Oktober' => 10, 'November' => 11, 'Desember' => 12,
            ];

            $monthNum = $bulanMap[$bulan] ?? 7;
            $endOfBulan = Carbon::createFromDate($tahun, $monthNum, 1)->endOfMonth();
            $tglMasuk = Carbon::parse($this->tanggal_masuk)->startOfMonth();

            return ! $endOfBulan->lt($tglMasuk);
        }

        // Jika hanya ada tahun masuk (misal 2026):
        // Periode tahun ajaran 2026/2027 mencakup Juli 2026 s.d. Juni 2027.
        // Periode kalender sebelum Juli 2026 (yaitu tahun < 2026, atau tahun == 2026 tapi bulan Jan-Jun) adalah tahun ajaran sebelumnya.
        if ($tahun < $tahunMasuk) {
            return false;
        }

        if ($tahun === $tahunMasuk && in_array($bulan, ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni'], true)) {
            return false;
        }

        return true;
    }

    /**
     * Hitung ulang dan sinkronkan tanggal_masuk dan tahun_masuk untuk seluruh siswa yang sudah ada di database.
     *
     * Tahun masuk yang sudah valid tidak diturunkan agar siswa baru di tingkat atas
     * tidak tiba-tiba memiliki tunggakan dari tahun ajaran sebelum mereka masuk.
     *
     * @return array{total: int, diperbarui: int}
     */
    public static function sinkronkanDataMasuk(bool $force = false): array
    {
        try {
            if (! Schema::hasColumn('siswas', 'tanggal_masuk') ||
                ! Schema::hasColumn('siswas', 'tahun_masuk')) {
                return ['total' => 0, 'diperbarui' => 0];
            }

            $siswas = static::with(['kelas.tahunAjaran', 'riwayatKelas.tahunAjaran', 'spp'])->get();
            $diperbarui = 0;

            $tahunAktifNama = null;
            if (Schema::hasTable('tahun_ajarans')) {
                $tahunAktifNama = DB::table('tahun_ajarans')
                    ->where('aktif', true)
                    ->value('nama')
                    ?? DB::table('tahun_ajarans')->orderByDesc('nama')->value('nama');
            }

            $tahunAktifInt = 2026;
            if ($tahunAktifNama && preg_match('/^(\d{4})/', $tahunAktifNama, $m)) {
                $tahunAktifInt = (int) $m[1];
            }

            foreach ($siswas as $siswa) {
                $taYear = $tahunAktifInt;
                if ($siswa->kelas?->tahunAjaran?->nama && preg_match('/^(\d{4})/', $siswa->kelas->tahunAjaran->nama, $m)) {
                    $taYear = (int) $m[1];
                }

                $tingkatRaw = $siswa->kelas?->tingkat;
                $tingkat = (int) (Spp::normalisasiTingkat($tingkatRaw) ?? 10);
                $selisih = 0;
                if ($tingkat >= 10 && $tingkat <= 13) {
                    $selisih = $tingkat - 10;
                } elseif ($tingkat >= 7 && $tingkat <= 9) {
                    $selisih = $tingkat - 7;
                } elseif ($tingkat >= 1 && $tingkat <= 6) {
                    $selisih = $tingkat - 1;
                }

                $tahunMasukKalkulasi = max(2000, $taYear - $selisih);

                // Cek riwayat kelas paling awal jika ada
                $tahunRiwayatAwal = null;
                if ($siswa->riwayatKelas->isNotEmpty()) {
                    $riwayatAwal = $siswa->riwayatKelas
                        ->sortBy(fn ($r) => $r->tahunAjaran?->tanggal_mulai ?? $r->tahunAjaran?->nama)
                        ->first();

                    if ($riwayatAwal?->tahunAjaran?->nama && preg_match('/^(\d{4})/', $riwayatAwal->tahunAjaran->nama, $m)) {
                        $tahunRiwayatAwal = (int) $m[1];
                        if ($tahunRiwayatAwal < $tahunMasukKalkulasi) {
                            $tahunMasukKalkulasi = $tahunRiwayatAwal;
                        }
                    }
                }

                // Siswa yang pertama kali tercatat pada tahun ajaran kelasnya
                // saat ini adalah siswa baru/angkatan tahun tersebut, walaupun
                // ditempatkan di tingkat yang lebih tinggi. Jangan turunkan
                // tahun masuknya karena akan memunculkan tunggakan fiktif.
                $tahunDibuat = $siswa->created_at?->year;
                $siswaBaruPadaTahunKelas = $tahunDibuat !== null
                    && $tahunDibuat >= $taYear
                    && $siswa->riwayatKelas->count() <= 1
                    && ($tahunRiwayatAwal === null || $tahunRiwayatAwal >= $taYear);

                if ($siswaBaruPadaTahunKelas) {
                    $tahunMasukKalkulasi = max($tahunMasukKalkulasi, $taYear);
                }

                $needsUpdate = false;
                $tglMasuk = $siswa->tanggal_masuk ? Carbon::parse($siswa->tanggal_masuk) : null;
                $thnMasuk = $siswa->tahun_masuk ? (int) $siswa->tahun_masuk : null;
                $tahunTanggal = $tglMasuk?->year;

                $tahunTercatatValid = $thnMasuk !== null && $thnMasuk >= 2000 && $thnMasuk <= $taYear;
                $tahunTanggalValid = $tahunTanggal !== null && $tahunTanggal >= 2000 && $tahunTanggal <= $taYear;

                if ($tahunTercatatValid) {
                    // Tahun masuk yang sudah valid dipertahankan. Nilai hanya
                    // dinaikkan bila ada bukti siswa baru di tingkat atas atau
                    // tanggal masuk menunjukkan tahun yang lebih baru.
                    $tahunMasukKalkulasi = $siswaBaruPadaTahunKelas
                        ? max($tahunMasukKalkulasi, $taYear, $thnMasuk, $tahunTanggalValid ? $tahunTanggal : 0)
                        : max($thnMasuk, $tahunTanggalValid ? $tahunTanggal : $thnMasuk);
                } elseif ($tahunTanggalValid) {
                    $tahunMasukKalkulasi = max($tahunMasukKalkulasi, $tahunTanggal);
                }

                if ((int) $siswa->tahun_masuk !== $tahunMasukKalkulasi) {
                    $siswa->tahun_masuk = $tahunMasukKalkulasi;
                    $needsUpdate = true;
                }

                $targetTgl = "{$siswa->tahun_masuk}-07-01";
                if ($tglMasuk === null || $tglMasuk->year !== (int) $siswa->tahun_masuk) {
                    if ($siswa->tanggal_masuk?->format('Y-m-d') !== $targetTgl) {
                        $siswa->tanggal_masuk = $targetTgl;
                        $needsUpdate = true;
                    }
                }

                if ($needsUpdate) {
                    $siswa->saveQuietly();
                    $diperbarui++;
                }
            }

            return [
                'total' => $siswas->count(),
                'diperbarui' => $diperbarui,
            ];
        } catch (\Throwable $e) {
            Log::warning('Gagal sinkronkanDataMasuk: '.$e->getMessage());

            return [
                'total' => 0,
                'diperbarui' => 0,
            ];
        }
    }
}
