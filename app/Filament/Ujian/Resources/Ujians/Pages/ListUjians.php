<?php

namespace App\Filament\Ujian\Resources\Ujians\Pages;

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
            CreateAction::make()
                ->label('Buat Ujian Baru')
                ->visible(fn (): bool => UjianResource::bolehKelolaResmi() || $this->activeTab === 'harian'),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return UjianResource::bolehKelolaResmi() ? null : 'harian';
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        if (UjianResource::bolehKelolaResmi()) {
            return [];
        }

        $base = UjianResource::getEloquentQuery();

        return [
            'harian' => Tab::make('Tugas / Ulangan Harian')
                ->badge(fn (): int => (clone $base)->where('kategori', Ujian::KATEGORI_HARIAN)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('kategori', Ujian::KATEGORI_HARIAN)),
            'resmi' => Tab::make('Ujian Resmi')
                ->badge(fn (): int => (clone $base)->where('kategori', Ujian::KATEGORI_RESMI)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('kategori', Ujian::KATEGORI_RESMI)),
        ];
    }
}
