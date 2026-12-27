<?php

namespace App\Filament\Resources\Ppdbs\Pages;

use App\Enums\StatusPpdb;
use App\Filament\Actions\ImportPpdbAction;
use App\Filament\Resources\Ppdbs\PpdbResource;
use App\Filament\Resources\TahunAjarans\TahunAjaranResource;
use App\Models\Ppdb;
use App\Services\Ppdb\PembuatTemplateFormulirSpmb;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ListPpdbs extends ListRecords
{
    protected static string $resource = PpdbResource::class;

    public function getSubheading(): ?string
    {
        return 'SPMB — Sistem Penerimaan Murid Baru';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('periode')
                ->label('Periode Pendaftaran')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->color('gray')
                ->url(TahunAjaranResource::getUrl())
                ->tooltip('Tanggal buka dan tutup formulir SPMB diatur per tahun ajaran.')
                ->visible(fn (): bool => TahunAjaranResource::canViewAny()),
            ActionGroup::make([
                Action::make('unduhFormulirPdf')
                    ->label('Template PDF')
                    ->icon(Heroicon::OutlinedDocumentArrowDown)
                    ->action(function (PembuatTemplateFormulirSpmb $pembuat) {
                        $isi = $pembuat->pdf();

                        return response()->streamDownload(function () use ($isi): void {
                            echo $isi;
                        }, $pembuat->namaFile('pdf'), ['Content-Type' => 'application/pdf']);
                    }),
                Action::make('unduhFormulirWord')
                    ->label('Template Word (.docx)')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->action(function (PembuatTemplateFormulirSpmb $pembuat) {
                        $isi = $pembuat->docx();

                        return response()->streamDownload(function () use ($isi): void {
                            echo $isi;
                        }, $pembuat->namaFile('docx'), [
                            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        ]);
                    }),
            ])
                ->label('Unduh Formulir')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button(),
            ImportPpdbAction::make(),
            CreateAction::make(),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $jumlah = Ppdb::query()
            ->when($this->tableFilters['tahun_ajaran_id']['value'] ?? null, fn (Builder $query, int|string $tahunAjaranId) => $query->where('tahun_ajaran_id', $tahunAjaranId))
            ->toBase()
            ->selectRaw('status, count(*) as jumlah')
            ->groupBy('status')
            ->pluck('jumlah', 'status');

        $tabs = ['semua' => Tab::make('Semua')->badge($jumlah->sum() ?: null)];

        foreach (StatusPpdb::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->getLabel())
                ->badge($jumlah->get($status->value) ?: null)
                ->badgeColor($status->getColor())
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));
        }

        return $tabs;
    }
}
