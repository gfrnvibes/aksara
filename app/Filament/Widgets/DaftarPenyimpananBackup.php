<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\BackupData;
use App\Filament\Resources\PenyimpananBackups\PenyimpananBackupResource;
use App\Models\PenyimpananBackup;
use App\Services\PenyimpananBackupManager;
use App\Support\PemantauanBackup;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class DaftarPenyimpananBackup extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return ! config('app.demo') && BackupData::canAccess();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Penyimpanan Eksternal')
            ->description('Kelola Cloudflare R2, Google Drive, atau penyimpanan S3-compatible lainnya untuk salinan backup di luar server.')
            ->query(PenyimpananBackup::query()->orderBy('id'))
            ->paginated(false)
            ->headerActions([
                Action::make('imporEnv')
                    ->label('Impor dari .env')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('gray')
                    ->visible(fn (): bool => PenyimpananBackupManager::adaKonfigurasiEnvBelumDiimpor())
                    ->action(function (): void {
                        $jumlah = PenyimpananBackupManager::imporDariEnv();
                        PemantauanBackup::clearBackupDestinationCaches();

                        Notification::make()
                            ->title("{$jumlah} penyimpanan dari .env berhasil diimpor")
                            ->success()
                            ->send();
                    }),
                CreateAction::make()
                    ->label('Tambah Penyimpanan')
                    ->icon(Heroicon::Plus)
                    ->modalHeading('Tambah Penyimpanan Eksternal')
                    ->modalWidth('2xl')
                    ->schema(fn (Schema $schema): Schema => PenyimpananBackupResource::form($schema))
                    ->after(function (): void {
                        PenyimpananBackupManager::terapkanKeKonfigurasi();
                        PemantauanBackup::clearBackupDestinationCaches();
                    }),
            ])
            ->columns([
                TextColumn::make('nama')
                    ->label('Penyimpanan')
                    ->description(fn (PenyimpananBackup $record): string => $record->labelDriver().' · '.$record->ringkasanTujuan())
                    ->weight('medium'),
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
                    ->schema(fn (Schema $schema): Schema => PenyimpananBackupResource::form($schema))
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
            ->emptyStateDescription('Klik "Tambah Penyimpanan" untuk menghubungkan Cloudflare R2, Google Drive, atau penyimpanan S3-compatible lainnya.');
    }
}
