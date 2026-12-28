<?php

namespace App\Filament\Resources\Gtks\Pages;

use App\Filament\Actions\ImportBukuIndukActions;
use App\Filament\Pages\SinkronisasiEmis;
use App\Filament\Resources\Gtks\GtkResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ManageGtks extends ListRecords
{
    protected static string $resource = GtkResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sinkronisasiEmisGtk')
                ->label('Sinkronisasi EMIS')
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->color('info')
                ->url(fn (): string => SinkronisasiEmis::getUrl(['tab' => 'gtk']))
                ->visible(fn (): bool => SinkronisasiEmis::canAccess()),
            ImportBukuIndukActions::gtk(),
            CreateAction::make(),
        ];
    }
}
