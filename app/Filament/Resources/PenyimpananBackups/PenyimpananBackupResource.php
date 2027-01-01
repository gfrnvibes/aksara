<?php

namespace App\Filament\Resources\PenyimpananBackups;

use App\Filament\Pages\BackupData;
use App\Filament\Resources\PenyimpananBackups\Pages\ManagePenyimpananBackups;
use App\Models\PenyimpananBackup;
use App\Services\PenyimpananBackupManager;
use App\Support\PemantauanBackup;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

class PenyimpananBackupResource extends Resource
{
    protected static ?string $model = PenyimpananBackup::class;

    protected static ?string $slug = 'penyimpanan-backup';

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCloudArrowUp;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Penyimpanan Backup';

    protected static ?string $pluralModelLabel = 'Penyimpanan Backup';

    public static function canAccess(): bool
    {
        return ! config('app.demo') && BackupData::canAccess();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Grid::make(2)
                    ->schema([
                        TextInput::make('nama')
                            ->label('Nama Penyimpanan')
                            ->placeholder('Contoh: Cloudflare R2 Sekolah / Google Drive Utama')
                            ->required()
                            ->maxLength(100),
                        Select::make('driver')
                            ->label('Jenis Penyimpanan')
                            ->options(PenyimpananBackup::opsiDriver())
                            ->default(PenyimpananBackup::DRIVER_R2)
                            ->selectablePlaceholder(false)
                            ->live()
                            ->required(),
                    ]),
                Section::make('Kredensial Cloudflare R2')
                    ->visible(fn (Get $get): bool => $get('driver') === PenyimpananBackup::DRIVER_R2)
                    ->columns(2)
                    ->schema([
                        TextInput::make('konfigurasi.access_key_id')
                            ->label('Access Key ID')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->maxLength(255),
                        TextInput::make('konfigurasi.secret_access_key')
                            ->label('Secret Access Key')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->helperText('Disimpan terenkripsi. Saat ubah data, kosongkan jika tidak ingin mengganti secret.'),
                        TextInput::make('konfigurasi.bucket')
                            ->label('Nama Bucket')
                            ->placeholder('aksara-backup')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('konfigurasi.endpoint')
                            ->label('Endpoint R2')
                            ->placeholder('https://<account-id>.r2.cloudflarestorage.com')
                            ->url()
                            ->required()
                            ->maxLength(255),
                    ]),
                Section::make('Kredensial Google Drive (OAuth2)')
                    ->visible(fn (Get $get): bool => $get('driver') === PenyimpananBackup::DRIVER_GOOGLE)
                    ->columns(2)
                    ->schema([
                        TextInput::make('konfigurasi.client_id')
                            ->label('Client ID')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->maxLength(255),
                        TextInput::make('konfigurasi.client_secret')
                            ->label('Client Secret')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->helperText('Disimpan terenkripsi. Kosongkan saat ubah jika tetap memakai secret lama.'),
                        TextInput::make('konfigurasi.refresh_token')
                            ->label('Refresh Token')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->helperText('Disimpan terenkripsi. Kosongkan saat ubah jika tetap memakai token lama.')
                            ->columnSpanFull(),
                        TextInput::make('konfigurasi.folder')
                            ->label('Nama Folder di Google Drive')
                            ->placeholder('Backup Aksara')
                            ->default('Backup Aksara')
                            ->maxLength(120)
                            ->columnSpanFull(),
                    ]),
                Section::make('Kredensial S3-Compatible (AWS S3 / Backblaze B2 / MinIO / Wasabi)')
                    ->visible(fn (Get $get): bool => $get('driver') === PenyimpananBackup::DRIVER_S3)
                    ->columns(2)
                    ->schema([
                        TextInput::make('konfigurasi.access_key_id')
                            ->label('Access Key ID')
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->maxLength(255),
                        TextInput::make('konfigurasi.secret_access_key')
                            ->label('Secret Access Key')
                            ->password()
                            ->revealable()
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->helperText('Disimpan terenkripsi. Kosongkan saat ubah jika tidak ingin mengganti secret.'),
                        TextInput::make('konfigurasi.region')
                            ->label('Region')
                            ->placeholder('ap-southeast-1 / us-west-004')
                            ->default('us-east-1')
                            ->required()
                            ->maxLength(80),
                        TextInput::make('konfigurasi.bucket')
                            ->label('Nama Bucket')
                            ->required()
                            ->maxLength(120),
                        TextInput::make('konfigurasi.endpoint')
                            ->label('Endpoint URL (opsional untuk AWS S3)')
                            ->placeholder('https://s3.us-west-004.backblazeb2.com')
                            ->url()
                            ->maxLength(255),
                        Toggle::make('konfigurasi.use_path_style_endpoint')
                            ->label('Gunakan Path-Style Endpoint')
                            ->helperText('Aktifkan untuk MinIO / penyimpanan self-hosted.')
                            ->default(false)
                            ->inline(false),
                    ]),
                Toggle::make('is_aktif')
                    ->label('Aktif sebagai tujuan backup otomatis & manual')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('nama')
                    ->label('Penyimpanan')
                    ->description(fn (PenyimpananBackup $record): string => $record->labelDriver().' · '.$record->ringkasanTujuan())
                    ->weight('medium')
                    ->searchable(),
                TextColumn::make('kode_disk')
                    ->label('Kode Disk')
                    ->badge()
                    ->color('gray'),
                ToggleColumn::make('is_aktif')
                    ->label('Aktif')
                    ->afterStateUpdated(function (): void {
                        PenyimpananBackupManager::terapkanKeKonfigurasi();
                        PemantauanBackup::clearBackupDestinationCaches();
                    }),
                TextColumn::make('status_uji')
                    ->label('Status Koneksi')
                    ->badge()
                    ->placeholder('Belum diuji')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'berhasil' => 'Terhubung',
                        'gagal' => 'Gagal',
                        default => 'Belum diuji',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'berhasil' => 'success',
                        'gagal' => 'danger',
                        default => 'gray',
                    })
                    ->description(fn (PenyimpananBackup $record): ?string => $record->terakhir_diuji_at?->diffForHumans())
                    ->tooltip(fn (PenyimpananBackup $record): ?string => $record->pesan_uji),
            ])
            ->recordActions([
                Action::make('uji')
                    ->label('Uji Koneksi')
                    ->icon(Heroicon::OutlinedSignal)
                    ->color('info')
                    ->action(function (PenyimpananBackup $record): void {
                        $hasil = PenyimpananBackupManager::ujiKoneksi($record);
                        PemantauanBackup::clearBackupDestinationCaches();

                        Notification::make()
                            ->title($hasil['ok'] ? 'Koneksi berhasil' : 'Koneksi gagal')
                            ->body($hasil['pesan'])
                            ->status($hasil['ok'] ? 'success' : 'danger')
                            ->send();
                    }),
                EditAction::make()
                    ->modalWidth('2xl')
                    ->mutateRecordDataUsing(function (array $data): array {
                        $cfg = is_array($data['konfigurasi'] ?? null) ? $data['konfigurasi'] : [];
                        foreach (['secret_access_key', 'client_secret', 'refresh_token'] as $rahasia) {
                            $cfg[$rahasia] = null;
                        }
                        $data['konfigurasi'] = $cfg;

                        return $data;
                    })
                    ->mutateDataUsing(function (PenyimpananBackup $record, array $data): array {
                        $lama = $record->konfigurasi;
                        $baru = is_array($data['konfigurasi'] ?? null) ? $data['konfigurasi'] : [];

                        foreach (['secret_access_key', 'client_secret', 'refresh_token'] as $rahasia) {
                            if (blank($baru[$rahasia] ?? null) && filled($lama[$rahasia] ?? null)) {
                                $baru[$rahasia] = $lama[$rahasia];
                            }
                        }
                        $data['konfigurasi'] = $baru;

                        return $data;
                    })
                    ->after(function (): void {
                        PenyimpananBackupManager::terapkanKeKonfigurasi();
                        PemantauanBackup::clearBackupDestinationCaches();
                    }),
                DeleteAction::make()
                    ->after(function (): void {
                        PenyimpananBackupManager::resetCache();
                        PenyimpananBackupManager::terapkanKeKonfigurasi();
                        PemantauanBackup::clearBackupDestinationCaches();
                    }),
            ])
            ->emptyStateHeading('Belum ada penyimpanan eksternal')
            ->emptyStateDescription('Tambahkan Cloudflare R2, Google Drive, atau penyimpanan S3-compatible lainnya agar backup otomatis tersalin ke luar server.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePenyimpananBackups::route('/'),
        ];
    }
}
