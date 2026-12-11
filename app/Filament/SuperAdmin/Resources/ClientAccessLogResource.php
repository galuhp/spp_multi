<?php

namespace App\Filament\SuperAdmin\Resources;

use App\Filament\SuperAdmin\Resources\ClientAccessLogResource\Pages;
use App\Models\ClientAccessLog;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ClientAccessLogResource extends Resource
{
    protected static ?string $model = ClientAccessLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan Platform';

    protected static ?string $navigationLabel = 'Log Akses Client';

    protected static ?string $modelLabel = 'Log Akses Client';

    protected static ?string $pluralModelLabel = 'Log Akses Client';

    protected static ?int $navigationSort = 20;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['user', 'tenant']);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d M Y H:i:s'),

                TextEntry::make('event')
                    ->label('Aktivitas')
                    ->badge()
                    ->formatStateUsing(fn (ClientAccessLog $record): string => $record->eventLabel())
                    ->color(fn (ClientAccessLog $record): string => $record->eventColor()),

                TextEntry::make('ip_address')
                    ->label('IP Client')
                    ->copyable(),

                TextEntry::make('user.name')
                    ->label('Pengguna')
                    ->placeholder('Guest / Sistem'),

                TextEntry::make('tenant.name')
                    ->label('Sekolah (Tenant)')
                    ->placeholder('Platform / Non-Tenant'),

                TextEntry::make('status_code')
                    ->label('Status HTTP')
                    ->badge(),

                TextEntry::make('method')
                    ->label('HTTP Method'),

                TextEntry::make('path')
                    ->label('Endpoint'),

                TextEntry::make('browser')
                    ->label('Browser'),

                TextEntry::make('platform')
                    ->label('Sistem Operasi'),

                TextEntry::make('user_agent')
                    ->label('User-Agent Lengkap')
                    ->placeholder('-')
                    ->columnSpanFull(),

                KeyValueEntry::make('metadata')
                    ->label('Metadata Tambahan')
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime('d/m/Y H:i:s')
                    ->sortable(),

                TextColumn::make('event')
                    ->label('Aktivitas')
                    ->badge()
                    ->formatStateUsing(fn (ClientAccessLog $record): string => $record->eventLabel())
                    ->color(fn (ClientAccessLog $record): string => $record->eventColor()),

                TextColumn::make('ip_address')
                    ->label('IP Client')
                    ->fontFamily('mono')
                    ->copyable()
                    ->searchable(),

                TextColumn::make('user.name')
                    ->label('Pengguna')
                    ->placeholder(fn (ClientAccessLog $record): string => (string) ($record->metadata['username'] ?? 'Guest / Sistem'))
                    ->searchable(),

                TextColumn::make('tenant.name')
                    ->label('Sekolah')
                    ->badge()
                    ->color('gray')
                    ->placeholder('Platform')
                    ->toggleable(),

                TextColumn::make('browser')
                    ->label('Perangkat')
                    ->formatStateUsing(fn (ClientAccessLog $record): string => trim(($record->browser ?? '-').' · '.($record->platform ?? '-')))
                    ->toggleable(),

                TextColumn::make('path')
                    ->label('Endpoint')
                    ->formatStateUsing(fn (ClientAccessLog $record): string => trim(($record->method ?? '').' '.($record->path ?? '-')))
                    ->limit(40)
                    ->tooltip(fn (ClientAccessLog $record): ?string => $record->path)
                    ->searchable(),

                TextColumn::make('status_code')
                    ->label('HTTP')
                    ->badge()
                    ->color(fn (?int $state): string => $state !== null && $state >= 400 ? 'danger' : 'success')
                    ->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('event')
                    ->label('Aktivitas')
                    ->options(ClientAccessLog::EVENT_LABELS),

                SelectFilter::make('tenant_id')
                    ->label('Sekolah')
                    ->relationship('tenant', 'name')
                    ->searchable()
                    ->preload(),

                Filter::make('tanggal')
                    ->form([
                        DatePicker::make('dari')->label('Dari Tanggal'),
                        DatePicker::make('sampai')->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '>=', $date))
                            ->when($data['sampai'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('created_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                ViewAction::make()->label('Detail'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListClientAccessLogs::route('/'),
        ];
    }
}
