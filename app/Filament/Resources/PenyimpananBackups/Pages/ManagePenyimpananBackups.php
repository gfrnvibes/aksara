<?php

namespace App\Filament\Resources\PenyimpananBackups\Pages;

use App\Filament\Pages\BackupData;
use App\Filament\Resources\PenyimpananBackups\PenyimpananBackupResource;
use App\Services\PenyimpananBackupManager;
use App\Support\PemantauanBackup;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManagePenyimpananBackups extends ManageRecords
{
    protected static string $resource = PenyimpananBackupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('kembali')
                ->label('Kembali ke Backup Data')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(fn (): string => BackupData::getUrl()),
            CreateAction::make()
                ->label('Tambah Penyimpanan')
                ->modalWidth('2xl')
                ->after(function (): void {
                    PenyimpananBackupManager::terapkanKeKonfigurasi();
                    PemantauanBackup::clearBackupDestinationCaches();
                }),
        ];
    }
}
