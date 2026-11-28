<?php

namespace App\Filament\Resources\TahunAjarans;

use App\Enums\Kurikulum;
use App\Filament\Actions\HapusMasterDataActions;
use App\Filament\Resources\TahunAjarans\Pages\ManageTahunAjarans;
use App\Models\Gtk;
use App\Models\TahunAjaran;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class TahunAjaranResource extends Resource
{
    protected static ?string $model = TahunAjaran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Master Data';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Tahun Ajaran';

    protected static ?string $pluralModelLabel = 'Tahun Ajaran';

    protected static ?string $recordTitleAttribute = 'nama';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('nama')
                    ->label('Tahun Ajaran')
                    ->placeholder('2025/2026')
                    ->required()
                    ->regex('/^\d{4}\/\d{4}$/')
                    ->validationMessages(['regex' => 'Format tahun ajaran harus seperti 2025/2026.'])
                    ->unique(ignoreRecord: true),
                Select::make('kurikulum')
                    ->options(Kurikulum::class)
                    ->default(Kurikulum::bawaan())
                    ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Menentukan format penilaian dan cetak rapor tahun ajaran ini. Tahun ajaran lama tetap memakai kurikulumnya sendiri.')
                    ->selectablePlaceholder(false)
                    ->required(),
                Select::make('kepala_gtk_id')
                    ->label('Kepala Madrasah (dari GTK)')
                    ->placeholder('Pilih dari data GTK (opsional)')
                    ->options(fn (): array => Gtk::query()->aktif()->orderBy('nama')->pluck('nama', 'id')->all())
                    ->searchable()
                    ->live()
                    ->dehydrated(false)
                    ->columnSpanFull()
                    ->afterStateHydrated(function (Select $component, ?TahunAjaran $record): void {
                        if ($record === null || blank($record->kepala_madrasah)) {
                            return;
                        }
                        $gtkId = Gtk::query()->where('nama', $record->kepala_madrasah)->value('id');
                        if ($gtkId !== null) {
                            $component->state($gtkId);
                        }
                    })
                    ->afterStateUpdated(function (?int $state, Set $set): void {
                        if ($state === null) {
                            return;
                        }
                        $gtk = Gtk::query()->find($state);
                        if ($gtk !== null) {
                            $set('kepala_madrasah', $gtk->nama);
                            $set('nip_kepala_madrasah', $gtk->nip);
                        }
                    })
                    ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Memilih GTK akan mengisi otomatis nama dan NIP Kepala Madrasah.'),
                TextInput::make('kepala_madrasah')
                    ->label('Nama Kepala Madrasah')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Penanda tangan rapor tahun ajaran ini, beserta gelarnya.')
                    ->maxLength(255),
                TextInput::make('nip_kepala_madrasah')
                    ->label('NIP Kepala Madrasah')
                    ->maxLength(30),
                Toggle::make('is_aktif')
                    ->label('Tahun ajaran aktif')
                    ->columnSpanFull()
                    ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Hanya satu tahun ajaran yang dapat aktif.'),
                Fieldset::make('Periode Pendaftaran SPMB')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        DatePicker::make('ppdb_dibuka')
                            ->label('Dibuka')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Formulir SPMB di halaman publik hanya menerima pendaftaran pada rentang tanggal ini, untuk calon siswa tahun ajaran ini.'),
                        DatePicker::make('ppdb_ditutup')
                            ->label('Ditutup')
                            ->afterOrEqual('ppdb_dibuka')
                            ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Kosongkan bila belum ditentukan.'),
                    ]),

            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('nama', 'desc')
            ->columns([
                TextColumn::make('nama')
                    ->label('Tahun Ajaran')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('kurikulum')
                    ->badge(),
                IconColumn::make('is_aktif')
                    ->label('Aktif')
                    ->boolean(),
                TextColumn::make('kepala_madrasah')
                    ->label('Kepala Madrasah')
                    ->placeholder('Belum diisi'),
                TextColumn::make('ppdb_dibuka')
                    ->label('Periode SPMB')
                    ->formatStateUsing(fn (TahunAjaran $record): string => $record->ppdb_dibuka->format('d-m-Y').' s.d. '.($record->ppdb_ditutup?->format('d-m-Y') ?? 'belum ditentukan'))
                    ->placeholder('-'),
                TextColumn::make('rapor_count')
                    ->label('Jumlah Rapor')
                    ->counts('rapor'),
            ])
            ->recordActions([
                EditAction::make(),
                HapusMasterDataActions::hapus(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    HapusMasterDataActions::hapusMassal(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageTahunAjarans::route('/'),
        ];
    }
}
