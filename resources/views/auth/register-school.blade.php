<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Sekolah Baru — E-SPP</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 py-10 px-4 text-slate-800 antialiased">
    <div class="mx-auto max-w-xl rounded-2xl border border-slate-200 bg-white p-8 shadow-sm">
        <div class="mb-6">
            <h1 class="text-2xl font-bold text-slate-900">Pendaftaran Sekolah Baru</h1>
            <p class="mt-1 text-sm text-slate-600">
                Daftarkan sekolah Anda untuk menggunakan sistem E-SPP Multi-Tenant. Link verifikasi akan dikirim ke email admin.
            </p>
        </div>

        @if (session('status'))
            <div role="status" class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('school.register.submit') }}" class="space-y-5">
            @csrf

            <div class="border-b border-slate-200 pb-4">
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Data Sekolah</h2>
                <div class="mt-3 space-y-4">
                    <div>
                        <label for="nama_sekolah" class="block text-sm font-medium text-slate-700">Nama Sekolah *</label>
                        <input id="nama_sekolah" type="text" name="nama_sekolah" value="{{ old('nama_sekolah') }}" required
                            placeholder="Contoh: SMK Negeri 1 Bandung"
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="jenjang" class="block text-sm font-medium text-slate-700">Jenjang *</label>
                            <select id="jenjang" name="jenjang" required
                                class="mt-1 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                                @foreach (['SD', 'SMP', 'SMA', 'SMK'] as $jenjang)
                                    <option value="{{ $jenjang }}" @selected(old('jenjang', 'SMK') === $jenjang)>{{ $jenjang }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="npsn" class="block text-sm font-medium text-slate-700">NPSN (Opsional)</label>
                            <input id="npsn" type="text" name="npsn" value="{{ old('npsn') }}"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="kota" class="block text-sm font-medium text-slate-700">Kota *</label>
                            <input id="kota" type="text" name="kota" value="{{ old('kota') }}" required
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        </div>
                        <div>
                            <label for="no_telp" class="block text-sm font-medium text-slate-700">No. Telepon Sekolah</label>
                            <input id="no_telp" type="text" name="no_telp" value="{{ old('no_telp') }}"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        </div>
                    </div>
                </div>
            </div>

            <div>
                <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-500">Data Akun Admin</h2>
                <div class="mt-3 space-y-4">
                    <div>
                        <label for="admin_name" class="block text-sm font-medium text-slate-700">Nama Lengkap Admin *</label>
                        <input id="admin_name" type="text" name="name" value="{{ old('name') }}" required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                    </div>

                    <div>
                        <label for="admin_email" class="block text-sm font-medium text-slate-700">Email Admin *</label>
                        <input id="admin_email" type="email" name="email" value="{{ old('email') }}" required
                            class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label for="admin_password" class="block text-sm font-medium text-slate-700">Password *</label>
                            <input id="admin_password" type="password" name="password" required minlength="8"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        </div>
                        <div>
                            <label for="admin_password_confirmation" class="block text-sm font-medium text-slate-700">Konfirmasi Password *</label>
                            <input id="admin_password_confirmation" type="password" name="password_confirmation" required minlength="8"
                                class="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-primary-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500">
                        </div>
                    </div>
                </div>
            </div>

            <button type="submit"
                class="w-full cursor-pointer rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-primary-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2">
                Daftar &amp; Kirim Link Verifikasi
            </button>
        </form>
    </div>
</body>
</html>
