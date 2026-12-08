<?php

namespace App\Filament\Resources\Spps\Schemas;

use App\Models\ProfilSekolah;
use App\Models\Spp;
use App\Support\TenantContext;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class SppForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('kategori')
                    ->label('Kategori / Pos Tarif')
                    ->options([
                        'SPP' => 'SPP (Iuran Bulanan)',
                        'Uang Gedung' => 'Uang Gedung',
                        'Uang Seragam' => 'Uang Seragam',
                        'Biaya Praktik' => 'Biaya Praktik',
                        'Biaya Ujian' => 'Biaya Ujian',
                        'Lain-lain' => 'Lain-lain',
                    ])
                    ->searchable()
                    ->createOptionUsing(fn (string $custom): string => trim($custom))
                    ->required()
                    ->default('SPP')
                    ->live()
                    ->afterStateUpdated(function (string $state, callable $set): void {
                        if ($state === 'SPP') {
                            $set('tipe', 'bulanan');
                        } else {
                            $set('tipe', 'sekali_bayar');
                        }
                    }),

                Radio::make('tipe')
                    ->label('Tipe Pembayaran')
                    ->options([
                        'bulanan' => 'Bulanan (12 Bulan / TA)',
                        'sekali_bayar' => 'Sekali Bayar / Bebas (Bisa dicicil)',
                    ])
                    ->required()
                    ->default('bulanan'),

                TextInput::make('nama')
                    ->label('Nama / Label Khusus (Opsional)')
                    ->placeholder('Contoh: Uang Gedung Angkatan 2026 atau Seragam Lengkap 4 Stel'),

                TextInput::make('tahun')
                    ->label('Tahun')
                    ->numeric()
                    ->default(date('Y'))
                    ->required(),

                TextInput::make('tahun_ajaran')
                    ->label('Tahun Ajaran')
                    ->placeholder('Contoh: 2026/2027')
                    ->default(date('Y').'/'.(date('Y') + 1))
                    ->required(),

                Select::make('tingkat')
                    ->label('Tingkat Berlaku')
                    ->placeholder('Semua Tingkat (Berlaku untuk seluruh tingkat)')
                    ->options(fn (): array => ProfilSekolah::tingkatSppOptions())
                    ->nullable()
                    ->helperText('Kosongkan jika tarif ini berlaku untuk semua tingkat siswa.')
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: function (Unique $rule, Get $get): Unique {
                            $kategori = $get('kategori');
                            $tingkat = $get('tingkat');
                            $nama = trim((string) ($get('nama') ?? ''));

                            if ($kategori !== Spp::KATEGORI_SPP && blank($tingkat)) {
                                return $rule->where('kategori', '__non_spp__');
                            }

                            return $rule
                                ->where('tenant_id', TenantContext::id())
                                ->where('kategori', $kategori)
                                ->where('tahun_ajaran', $get('tahun_ajaran'))
                                ->where(function ($query) use ($nama): void {
                                    if ($nama === '') {
                                        $query->whereNull('nama')->orWhere('nama', '');
                                    } else {
                                        $query->where('nama', $nama);
                                    }
                                });
                        },
                    )
                    ->validationMessages([
                        'unique' => 'Tarif untuk kategori dan tingkat ini sudah ada pada tahun ajaran tersebut.',
                    ])
                    ->helperText('Wajib untuk SPP. Untuk biaya lain, isi jika hanya berlaku untuk tingkat tertentu; kosongkan untuk semua tingkat.'),

                TextInput::make('nominal')
                    ->label('Besaran Nominal Tarif')
                    ->prefix('Rp')
                    ->numeric()
                    ->minValue(1000)
                    ->step(1000)
                    ->required()
                    ->helperText('Untuk tarif bulanan (SPP, Tabungan, dll.): nominal per bulan. Untuk sekali bayar: total tagihan.'),

                Textarea::make('keterangan')
                    ->label('Keterangan')
                    ->placeholder('Catatan atau keterangan pos tarif ini')
                    ->columnSpanFull(),
            ]);
    }
}
