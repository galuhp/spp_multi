<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\Kelas;
use App\Models\LogAktivitas;
use App\Models\Pembayaran;
use App\Models\Siswa;
use App\Models\Spp;
use App\Models\User;
use App\Support\ImporSiswa\PembacaNilai;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\View\View;

class SiswaController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $kelasId = $request->query('kelas_id');

        $siswas = Siswa::with(['kelas.jurusan', 'spp'])
            ->when($search, function ($query, $term) {
                return $query->where(function ($q) use ($term) {
                    $q->where('nama', 'like', "%{$term}%")
                        ->orWhere('nisn', 'like', "%{$term}%")
                        ->orWhere('nis', 'like', "%{$term}%");
                });
            })
            ->when($kelasId, function ($query, $id) {
                return $query->where('kelas_id', $id);
            })
            ->orderBy('nama')
            ->paginate(10)
            ->withQueryString();

        $kelasList = Kelas::orderBy('nama_kelas')->get();

        return view('siswa.index', [
            'siswas' => $siswas,
            'kelasList' => $kelasList,
            'search' => $search,
            'kelasId' => $kelasId,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        $kelasList = Kelas::with('jurusan')->orderBy('nama_kelas')->get();
        $sppList = Spp::orderByDesc('tahun')->get();

        return view('siswa.create', compact('kelasList', 'sppList'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'nisn' => ['required', 'string', 'max:15', 'unique:siswas,nisn'],
            'nis' => ['required', 'string', 'max:20', 'unique:siswas,nis'],
            'nama' => ['required', 'string', 'max:100'],
            'kelas_id' => ['required', 'exists:kelas,id'],
            'spp_id' => ['required', 'exists:spps,id'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'alamat' => ['nullable', 'string'],
            'no_telp' => ['nullable', 'string', 'max:20', 'regex:/^(?:\+?62|0)?8\d{7,12}$/'],
            'create_user_account' => ['nullable', 'boolean'],
        ], [
            'nisn.required' => 'NISN wajib diisi.',
            'nisn.unique' => 'NISN sudah terdaftar.',
            'nis.required' => 'NIS wajib diisi.',
            'nis.unique' => 'NIS sudah terdaftar.',
            'nama.required' => 'Nama siswa wajib diisi.',
            'kelas_id.required' => 'Kelas wajib dipilih.',
            'spp_id.required' => 'Tarif SPP wajib dipilih.',
            'no_telp.regex' => 'Format nomor HP/WhatsApp tidak valid (gunakan awalan 08 atau 628, 10–15 digit).',
        ]);

        if (! empty($validated['no_telp'])) {
            $validated['no_telp'] = PembacaNilai::normalisasiHp($validated['no_telp']) ?? $validated['no_telp'];
        }

        $userId = null;
        $kataSandiAwal = null;

        if ($request->boolean('create_user_account')) {
            $kataSandiAwal = Str::password(12);

            $user = User::create([
                'name' => $validated['nama'],
                'username' => $validated['nisn'],
                'password' => Hash::make($kataSandiAwal),
                'role' => UserRole::Siswa,
            ]);

            if (($tenantId = TenantContext::id()) !== null) {
                $user->tenants()->syncWithoutDetaching([$tenantId]);
            }

            $userId = $user->id;
        }

        $kelas = Kelas::with('tahunAjaran')->find($validated['kelas_id']);
        $validated['spp_id'] = Spp::untukKelas($kelas)?->id ?? $validated['spp_id'];

        $validated['user_id'] = $userId;
        unset($validated['create_user_account']);

        Siswa::create($validated);

        $pesan = 'Data siswa berhasil ditambahkan.';

        if ($kataSandiAwal !== null) {
            $pesan .= " Akun portal dibuat dengan username {$validated['nisn']} dan kata sandi awal {$kataSandiAwal}. Minta siswa segera mengganti kata sandi.";
        }

        return redirect()->route('siswa.index')->with('success', $pesan);
    }

    /**
     * Display the specified resource.
     */
    public function show(Siswa $siswa): View
    {
        $siswa->load(['kelas.jurusan', 'spp', 'user']);

        $riwayatPembayaran = $siswa->pembayarans()
            ->with(['user', 'spp'])
            ->whereNull('void_at')
            ->latest('tgl_bayar')
            ->get();

        $tahunMulai = Pembayaran::tahunMulaiTarif($siswa->spp);
        $activeTahunAjaran = $siswa->spp?->tahun_ajaran;
        $statusBulan = [];

        foreach (Pembayaran::bulanTahunAjaran($tahunMulai) as $periode) {
            $bulan = $periode['bulan'];
            $tahun = $periode['tahun'];

            $pembayaran = $riwayatPembayaran->first(function ($p) use ($bulan, $siswa) {
                return $p->spp_id === $siswa->spp_id && $p->bulan_dibayar === $bulan;
            });

            $statusBulan[] = [
                'bulan' => $bulan,
                'tahun' => $tahun,
                'lunas' => $pembayaran !== null,
                'pembayaran' => $pembayaran,
            ];
        }

        $nonSppTarifs = Spp::where('kategori', '!=', Spp::KATEGORI_SPP)
            ->where(function ($q) use ($tahunMulai, $activeTahunAjaran) {
                $q->whereIn('tahun', [$tahunMulai, $tahunMulai + 1])
                    ->orWhere('tahun_ajaran', $activeTahunAjaran);
            })
            ->get()
            ->map(function (Spp $tarif) use ($riwayatPembayaran) {
                $dibayar = (int) $riwayatPembayaran
                    ->where('spp_id', $tarif->id)
                    ->sum('jumlah_bayar');
                $sisa = max(0, $tarif->nominal - $dibayar);
                $lunas = $sisa === 0 && $dibayar > 0;

                return [
                    'tarif' => $tarif,
                    'nominal' => $tarif->nominal,
                    'dibayar' => $dibayar,
                    'sisa' => $sisa,
                    'lunas' => $lunas,
                ];
            });

        return view('siswa.show', [
            'siswa' => $siswa,
            'riwayatPembayaran' => $riwayatPembayaran,
            'statusBulan' => $statusBulan,
            'nonSppTarifs' => $nonSppTarifs,
            'activeYear' => $tahunMulai,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Siswa $siswa): View
    {
        $kelasList = Kelas::with('jurusan')->orderBy('nama_kelas')->get();
        $sppList = Spp::orderByDesc('tahun')->get();

        return view('siswa.edit', compact('siswa', 'kelasList', 'sppList'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Siswa $siswa): RedirectResponse
    {
        $validated = $request->validate([
            'nisn' => ['required', 'string', 'max:15', 'unique:siswas,nisn,'.$siswa->id],
            'nis' => ['required', 'string', 'max:20', 'unique:siswas,nis,'.$siswa->id],
            'nama' => ['required', 'string', 'max:100'],
            'kelas_id' => ['required', 'exists:kelas,id'],
            'spp_id' => ['required', 'exists:spps,id'],
            'jenis_kelamin' => ['required', 'in:L,P'],
            'alamat' => ['nullable', 'string'],
            'no_telp' => ['nullable', 'string', 'max:20', 'regex:/^(?:\+?62|0)?8\d{7,12}$/'],
        ], [
            'nisn.required' => 'NISN wajib diisi.',
            'nisn.unique' => 'NISN sudah terdaftar.',
            'nis.required' => 'NIS wajib diisi.',
            'nis.unique' => 'NIS sudah terdaftar.',
            'nama.required' => 'Nama siswa wajib diisi.',
            'kelas_id.required' => 'Kelas wajib dipilih.',
            'spp_id.required' => 'Tarif SPP wajib dipilih.',
            'no_telp.regex' => 'Format nomor HP/WhatsApp tidak valid (gunakan awalan 08 atau 628, 10–15 digit).',
        ]);

        if (! empty($validated['no_telp'])) {
            $validated['no_telp'] = PembacaNilai::normalisasiHp($validated['no_telp']) ?? $validated['no_telp'];
        }

        $kelas = Kelas::with('tahunAjaran')->find($validated['kelas_id']);
        $validated['spp_id'] = Spp::untukKelas($kelas)?->id ?? $validated['spp_id'];

        $siswa->update($validated);

        if ($siswa->user) {
            $siswa->user->update([
                'name' => $validated['nama'],
            ]);
        }

        return redirect()->route('siswa.index')->with('success', 'Data siswa berhasil diperbarui.');
    }

    /**
     * Archive the specified student instead of deleting financial history.
     */
    public function destroy(Siswa $siswa): RedirectResponse
    {
        if ($siswa->isArchived()) {
            return back()->with('error', 'Siswa sudah berada di arsip.');
        }

        $siswa->update([
            'is_archived' => true,
            'archived_at' => now(),
        ]);

        LogAktivitas::catat(
            'siswa.diarsipkan',
            "Siswa {$siswa->nama} dipindahkan ke arsip.",
            $siswa,
            ['alasan' => 'Tindakan hapus data dialihkan menjadi arsip.']
        );

        return redirect()->route('siswa.index')->with('success', 'Data siswa dipindahkan ke arsip. Riwayat pembayaran tetap tersimpan.');
    }
}
