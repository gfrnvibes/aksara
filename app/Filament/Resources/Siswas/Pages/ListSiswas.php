<?php

namespace App\Filament\Resources\Siswas\Pages;

use App\Enums\StatusSiswa;
use App\Filament\Actions\EksporBukuIndukActions;
use App\Filament\Actions\ImportBukuIndukActions;
use App\Filament\Pages\SinkronisasiEmis;
use App\Filament\Resources\Siswas\SiswaResource;
use App\Models\Siswa;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;

class ListSiswas extends ListRecords
{
    protected static string $resource = SiswaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sinkronisasiEmis')
                ->label('Sinkronisasi EMIS')
                ->icon(Heroicon::OutlinedArrowPathRoundedSquare)
                ->color('info')
                ->url(fn (): string => SinkronisasiEmis::getUrl(['tab' => 'siswa']))
                ->visible(fn (): bool => SinkronisasiEmis::canAccess()),
            Action::make('generateNisOtomatis')
                ->label('Generate NIS Otomatis')
                ->icon(Heroicon::OutlinedHashtag)
                ->color('gray')
                ->visible(fn (): bool => (auth()->user()?->can('update', new Siswa) ?? false)
                    && Siswa::query()->where('status', StatusSiswa::Aktif)->whereNull('nis')->exists())
                ->modalHeading('Generate NIS Otomatis per Angkatan')
                ->modalDescription('Otomatis menentukan awalan 2 digit tahun masuk berdasarkan tingkat (Kelas VII = tahun dasar, VIII = -1 tahun, IX = -2 tahun; siswa pindahan memakai tahun diterima). Siswa yang sudah punya NIS tidak diubah.')
                ->schema([
                    TextInput::make('tahun_ajaran_awal')
                        ->label('Tahun Awal Tahun Ajaran Aktif (untuk Kelas VII)')
                        ->integer()
                        ->minValue(2000)
                        ->maxValue(2099)
                        ->default(fn (): int => Siswa::tahunAwalAjaranAktif())
                        ->helperText('Contoh: isi 2026 untuk Tahun Ajaran 2026/2027 → VII awalan 26, VIII awalan 25, IX awalan 24.')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $tahunDasar = (int) $data['tahun_ajaran_awal'];
                    $dibuat = 0;

                    DB::transaction(function () use ($tahunDasar, &$dibuat): void {
                        $tanpaNis = Siswa::query()
                            ->with('kelas')
                            ->where('status', StatusSiswa::Aktif)
                            ->whereNull('nis')
                            ->orderBy('nama_lengkap')
                            ->get()
                            ->sortBy([
                                fn (Siswa $s): int => $s->tahunAngkatanUntukNis($tahunDasar),
                                fn (Siswa $s): string => mb_strtolower($s->nama_lengkap),
                            ]);

                        foreach ($tanpaNis as $siswa) {
                            $tahunMasuk = $siswa->tahunAngkatanUntukNis($tahunDasar);
                            $siswa->update(['nis' => Siswa::generateNisBerikutnya($tahunMasuk)]);
                            $dibuat++;
                        }
                    });

                    Notification::make()
                        ->success()
                        ->title("{$dibuat} NIS berhasil dibuat")
                        ->send();
                }),
            ImportBukuIndukActions::group(),
            EksporBukuIndukActions::exportSiswa(),
            EksporBukuIndukActions::cetakSiswa(),
            CreateAction::make(),
        ];
    }
}
