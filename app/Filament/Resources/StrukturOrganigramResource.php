<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StrukturOrganigramResource\Pages\ManageStrukturOrganigrams;
use App\Models\Gtk;
use App\Models\StrukturOrganigram;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class StrukturOrganigramResource extends Resource
{
    protected static ?string $model = StrukturOrganigram::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Kepegawaian';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Struktur Organigram';

    protected static ?string $pluralModelLabel = 'Struktur Organigram';

    protected static ?string $slug = 'struktur-organigram';

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $user->hasAnyRole(['super_admin', 'operator', 'kepala_madrasah', 'tata_usaha']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('tingkat')
                    ->label('Level Hierarki')
                    ->options([
                        1 => 'Level 1 — Pimpinan Tertinggi (Kepala Madrasah)',
                        2 => 'Level 2 — Unsur Pimpinan & Tata Usaha',
                        3 => 'Level 3 — Koordinator / Unit Pelaksana',
                    ])
                    ->default(2)
                    ->required(),
                TextInput::make('jabatan')
                    ->label('Nama Jabatan')
                    ->placeholder('Contoh: Wakil Bidang Kurikulum')
                    ->required()
                    ->maxLength(150),
                Select::make('gtk_id')
                    ->label('Pilih GTK')
                    ->options(fn (): array => Gtk::query()->aktif()->orderBy('nama')->pluck('nama', 'id')->all())
                    ->searchable()
                    ->nullable()
                    ->helperText('Kosongkan jika ingin mengisi nama secara manual di bawah.'),
                TextInput::make('nama_manual')
                    ->label('Nama Manual (jika bukan dari GTK)')
                    ->maxLength(150),
                TextInput::make('keterangan')
                    ->label('Keterangan Tambahan')
                    ->placeholder('Contoh: NIP / Unit Kerja')
                    ->maxLength(255),
                TextInput::make('urutan')
                    ->label('Urutan Tampil')
                    ->numeric()
                    ->integer()
                    ->default(1)
                    ->minValue(1)
                    ->required(),
                Toggle::make('is_aktif')
                    ->label('Tampilkan di Organigram')
                    ->default(true),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tingkat')
            ->reorderable('urutan')
            ->columns([
                TextColumn::make('tingkat')
                    ->label('Level')
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => "Level {$state}")
                    ->sortable(),
                TextColumn::make('jabatan')
                    ->label('Jabatan')
                    ->searchable()
                    ->weight('bold'),
                TextColumn::make('nama_tampil')
                    ->label('Pejabat')
                    ->state(fn (StrukturOrganigram $record): string => $record->namaTampil()),
                TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->placeholder('-'),
                TextColumn::make('urutan')
                    ->label('Urutan')
                    ->sortable(),
                ToggleColumn::make('is_aktif')
                    ->label('Aktif'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStrukturOrganigrams::route('/'),
        ];
    }
}
