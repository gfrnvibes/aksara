<?php

namespace App\Filament\Resources\KalenderAkademiks\Pages;

use App\Enums\JenisAgenda;
use App\Filament\Resources\KalenderAkademiks\KalenderAkademikResource;
use App\Models\KalenderAkademik;
use App\Models\TahunAjaran;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Carbon;

class ManageKalenderAkademiks extends Page
{
    protected static string $resource = KalenderAkademikResource::class;

    protected static ?string $title = 'Kalender Akademik';

    public int $bulan;

    public int $tahun;

    public string $filterJenis = '';

    public function mount(): void
    {
        $hariIni = Carbon::now('Asia/Jakarta');
        $this->bulan = $hariIni->month;
        $this->tahun = $hariIni->year;
    }

    public function bulanSebelumnya(): void
    {
        $date = Carbon::create($this->tahun, $this->bulan, 1, 0, 0, 0, 'Asia/Jakarta')->subMonth();
        $this->bulan = $date->month;
        $this->tahun = $date->year;
    }

    public function bulanBerikutnya(): void
    {
        $date = Carbon::create($this->tahun, $this->bulan, 1, 0, 0, 0, 'Asia/Jakarta')->addMonth();
        $this->bulan = $date->month;
        $this->tahun = $date->year;
    }

    public function bulanIni(): void
    {
        $hariIni = Carbon::now('Asia/Jakarta');
        $this->bulan = $hariIni->month;
        $this->tahun = $hariIni->year;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('create')
                ->label('Buat Agenda')
                ->visible(fn (): bool => KalenderAkademikResource::canCreate())
                ->modalHeading('Buat Agenda')
                ->modalSubmitActionLabel('Simpan Agenda')
                ->fillForm(fn (): array => [
                    'tahun_ajaran_id' => TahunAjaran::query()->where('is_aktif', true)->value('id'),
                ])
                ->schema(static::skemaAgenda())
                ->action(function (array $data): void {
                    abort_unless(KalenderAkademikResource::canCreate(), 403);

                    KalenderAkademik::query()->create($data);

                    Notification::make()
                        ->success()
                        ->title('Agenda berhasil ditambahkan')
                        ->send();
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.kalender-akademik')
                ->viewData(fn (): array => $this->dataKalender()),
        ]);
    }

    public function buatPadaTanggalAction(): Action
    {
        return Action::make('buatPadaTanggal')
            ->label('Tambah Agenda')
            ->modalHeading(fn (array $arguments): string => 'Tambah Agenda — '.Carbon::parse((string) ($arguments['tanggal'] ?? now()->toDateString()), 'Asia/Jakarta')->translatedFormat('d F Y'))
            ->modalSubmitActionLabel('Simpan Agenda')
            ->fillForm(fn (array $arguments): array => [
                'tahun_ajaran_id' => TahunAjaran::query()->where('is_aktif', true)->value('id'),
                'tanggal_mulai' => (string) ($arguments['tanggal'] ?? now()->toDateString()),
                'tanggal_selesai' => (string) ($arguments['tanggal'] ?? now()->toDateString()),
            ])
            ->schema(static::skemaAgenda())
            ->action(function (array $data): void {
                abort_unless(KalenderAkademikResource::canCreate(), 403);

                KalenderAkademik::query()->create($data);

                Notification::make()
                    ->success()
                    ->title('Agenda berhasil ditambahkan')
                    ->send();
            });
    }

    public function kelolaAgendaAction(): Action
    {
        return Action::make('kelolaAgenda')
            ->label('Ubah Agenda')
            ->modalHeading(fn (array $arguments): string => KalenderAkademik::query()->find((int) ($arguments['id'] ?? 0))->nama ?? 'Detail Agenda')
            ->modalSubmitActionLabel('Simpan Perubahan')
            ->fillForm(function (array $arguments): array {
                $agenda = KalenderAkademik::query()->findOrFail((int) ($arguments['id'] ?? 0));

                return [
                    'tahun_ajaran_id' => $agenda->tahun_ajaran_id,
                    'nama' => $agenda->nama,
                    'jenis' => $agenda->jenis->value,
                    'tanggal_mulai' => $agenda->tanggal_mulai->toDateString(),
                    'tanggal_selesai' => $agenda->tanggal_selesai->toDateString(),
                    'keterangan' => $agenda->keterangan,
                ];
            })
            ->schema(static::skemaAgenda())
            ->extraModalFooterActions([
                Action::make('hapusAgenda')
                    ->label('Hapus')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->cancelParentActions()
                    ->action(function (array $arguments): void {
                        $agenda = KalenderAkademik::query()->findOrFail((int) ($arguments['id'] ?? 0));
                        abort_unless(KalenderAkademikResource::canDelete($agenda), 403);

                        $agenda->delete();

                        Notification::make()
                            ->success()
                            ->title('Agenda dihapus')
                            ->send();
                    }),
            ])
            ->action(function (array $data, array $arguments): void {
                $agenda = KalenderAkademik::query()->findOrFail((int) ($arguments['id'] ?? 0));
                abort_unless(KalenderAkademikResource::canEdit($agenda), 403);

                $agenda->update($data);

                Notification::make()
                    ->success()
                    ->title('Agenda diperbarui')
                    ->send();
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function dataKalender(): array
    {
        $awalBulan = Carbon::create($this->tahun, $this->bulan, 1, 0, 0, 0, 'Asia/Jakarta')->startOfDay();
        $akhirBulan = $awalBulan->copy()->endOfMonth();
        $hariIniStr = Carbon::now('Asia/Jakarta')->toDateString();

        $agendaBulan = KalenderAkademik::query()
            ->whereDate('tanggal_mulai', '<=', $akhirBulan->toDateString())
            ->whereDate('tanggal_selesai', '>=', $awalBulan->toDateString())
            ->when(
                $this->filterJenis !== '',
                fn ($q) => $q->where('jenis', $this->filterJenis),
            )
            ->orderBy('tanggal_mulai')
            ->get();

        $agendaPerTanggal = [];
        foreach ($agendaBulan as $agenda) {
            $mulai = $agenda->tanggal_mulai->copy()->max($awalBulan);
            $selesai = $agenda->tanggal_selesai->copy()->min($akhirBulan);

            for ($cursor = $mulai; $cursor->lte($selesai); $cursor = $cursor->addDay()) {
                $tgl = $cursor->toDateString();
                $agendaPerTanggal[$tgl][] = [
                    'id' => $agenda->id,
                    'nama' => $agenda->nama,
                    'jenis' => $agenda->jenis->value,
                    'label_jenis' => $agenda->jenis->getLabel(),
                    'rentang' => $agenda->rentang(),
                ];
            }
        }

        $offsetAwal = ($awalBulan->dayOfWeekIso - 1);
        $jumlahHari = $awalBulan->daysInMonth;
        $sel = [];

        for ($i = 0; $i < $offsetAwal; $i++) {
            $sel[] = ['tanggal' => null, 'hari' => null, 'is_today' => false, 'is_minggu' => false, 'agenda' => []];
        }

        for ($d = 1; $d <= $jumlahHari; $d++) {
            $tglObj = $awalBulan->copy()->day($d);
            $tglStr = $tglObj->toDateString();

            $sel[] = [
                'tanggal' => $tglStr,
                'hari' => $d,
                'is_today' => $tglStr === $hariIniStr,
                'is_minggu' => $tglObj->dayOfWeekIso === 7,
                'agenda' => $agendaPerTanggal[$tglStr] ?? [],
            ];
        }

        while (count($sel) % 7 !== 0) {
            $sel[] = ['tanggal' => null, 'hari' => null, 'is_today' => false, 'is_minggu' => false, 'agenda' => []];
        }

        return [
            'labelBulan' => $awalBulan->translatedFormat('F Y'),
            'mingguKalender' => array_chunk($sel, 7),
            'jenisKasus' => JenisAgenda::cases(),
        ];
    }

    /**
     * @return array<int, Field>
     */
    protected static function skemaAgenda(): array
    {
        return [
            Select::make('tahun_ajaran_id')
                ->label('Tahun Ajaran')
                ->options(fn (): array => TahunAjaran::query()->orderByDesc('nama')->pluck('nama', 'id')->all())
                ->required(),
            TextInput::make('nama')
                ->label('Nama Agenda')
                ->placeholder('Penilaian Tengah Semester')
                ->required()
                ->maxLength(255),
            Select::make('jenis')
                ->options(JenisAgenda::class)
                ->required(),
            DatePicker::make('tanggal_mulai')
                ->label('Mulai')
                ->live()
                ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => blank($get('tanggal_selesai')) ? $set('tanggal_selesai', $state) : null)
                ->required(),
            DatePicker::make('tanggal_selesai')
                ->label('Selesai')
                ->afterOrEqual('tanggal_mulai')
                ->required(),
            Textarea::make('keterangan')
                ->rows(2),
        ];
    }
}
