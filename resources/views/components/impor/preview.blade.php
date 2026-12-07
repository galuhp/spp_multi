@props([
    'preview',
])

@if ($preview)
    <div class="mt-4 space-y-3">
        @if (! ($preview['valid'] ?? false))
            <div role="alert" class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs text-rose-800 dark:border-rose-900/60 dark:bg-rose-950/40 dark:text-rose-300">
                <p class="font-semibold">Validasi Kolom Gagal</p>
                <p class="mt-0.5">{{ $preview['error'] ?? 'Format kolom tidak sesuai dengan template.' }}</p>
            </div>
        @else
            <div class="rounded-xl border border-emerald-200 bg-emerald-50/70 px-4 py-2.5 text-xs text-emerald-800 dark:border-emerald-900/60 dark:bg-emerald-950/30 dark:text-emerald-300">
                Kolom sesuai template. Menampilkan {{ count($preview['rows'] ?? []) }} dari {{ $preview['total_rows'] ?? 0 }} baris data sebelum impor.
            </div>
        @endif

        @if (! empty($preview['headers']) && ! empty($preview['rows']))
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-white/10">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 uppercase tracking-wide text-slate-500 dark:bg-white/5 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-2 font-semibold">Baris</th>
                            @foreach ($preview['headers'] as $header)
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">{{ $header }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white dark:divide-white/10 dark:bg-gray-900">
                        @foreach ($preview['rows'] as $row)
                            <tr>
                                <td class="px-3 py-2 font-mono text-slate-500 dark:text-gray-400">{{ $row['_line'] ?? $loop->iteration }}</td>
                                @foreach ($preview['headers'] as $header)
                                    <td class="px-3 py-2 text-slate-700 dark:text-gray-300 whitespace-nowrap">{{ $row[$header] ?? '-' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endif
