<?php

namespace App\Filament\Ujian\Resources\Ujians\Pages;

use App\Filament\Resources\Kelas\KelasResource;
use App\Filament\Ujian\Resources\Ujians\UjianResource;
use App\Models\Ujian;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListUjians extends ListRecords
{
    protected static string $resource = UjianResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Buat Ujian Baru'),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = [
            'semua' => Tab::make('Semua')
                ->badge(fn (): int => Ujian::query()->count()),
        ];

        foreach (KelasResource::getTingkatOptions() as $tingkat => $label) {
            $tabs["kelas_{$tingkat}"] = Tab::make("Kelas {$label}")
                ->badge(fn (): int => Ujian::query()->where('tingkat', $tingkat)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('tingkat', $tingkat));
        }

        return $tabs;
    }
}
