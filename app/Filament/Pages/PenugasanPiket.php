<?php

namespace App\Filament\Pages;

use App\Enums\Hari;
use App\Enums\JenisAgenda;
use App\Enums\Semester;
use App\Filament\Guru\Pages\RekapHarian;
use App\Models\Gtk;
use App\Models\JadwalPiketMingguan;
use App\Models\KalenderAkademik;
use App\Models\PenugasanPiket as Penugasan;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Harian\AksesHarian;
use App\Services\Harian\GeneratorPenugasanPiket;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

class PenugasanPiket extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Kepegawaian';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Penugasan Piket';

    public int $bulan;

    public int $tahun;

    public function mount(): void
    {
        $hariIni = Carbon::parse(AksesHarian::hariIni(), 'Asia/Jakarta');
        $this->bulan = $hariIni->month;
        $this->tahun = $hariIni->year;
    }

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && AksesHarian::pengelola($user);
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
        $hariIni = Carbon::parse(AksesHarian::hariIni(), 'Asia/Jakarta');
        $this->bulan = $hariIni->month;
        $this->tahun = $hariIni->year;
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.pages.penugasan-piket')
                ->viewData(fn (): array => $this->dataKalender()),
        ]);
    }

    public function ubahTanggalAction(): Action
    {
        return Action::make('ubahTanggal')
            ->modalHeading(fn (array $arguments): string => 'Ubah Piket — '.Carbon::parse((string) ($arguments['tanggal'] ?? AksesHarian::hariIni()), 'Asia/Jakarta')->translatedFormat('l, d F Y'))
            ->modalWidth('md')
            ->fillForm(function (array $arguments): array {
                $tanggal = (string) ($arguments['tanggal'] ?? AksesHarian::hariIni());
                $existing = Penugasan::query()->whereDate('tanggal', $tanggal)->get();

                return [
                    'tanggal' => $tanggal,
                    'gtk_ids' => $existing->pluck('gtk_id')->all(),
                    'catatan' => $existing->first()?->catatan,
                ];
            })
            ->schema([
                DatePicker::make('tanggal')
                    ->label('Tanggal')
                    ->disabled()
                    ->dehydrated()
                    ->required(),
                Select::make('gtk_ids')
                    ->label('Petugas Piket')
                    ->options(fn (): array => Gtk::query()->aktif()->orderBy('nama')->pluck('nama', 'id')->all())
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->helperText('Kosongkan jika tidak ada petugas piket di tanggal ini.'),
                TextInput::make('catatan')
                    ->label('Catatan (opsional)')
                    ->maxLength(500),
            ])
            ->action(function (array $data): void {
                abort_unless(static::canAccess(), 403);
                $tanggal = (string) $data['tanggal'];
                $gtkIds = array_values(array_unique(array_map('intval', $data['gtk_ids'] ?? [])));

                DB::transaction(function () use ($tanggal, $gtkIds, $data): void {
                    Penugasan::query()->whereDate('tanggal', $tanggal)->delete();
                    foreach ($gtkIds as $gtkId) {
                        Gtk::query()->aktif()->findOrFail($gtkId);
                        Penugasan::query()->create([
                            'tanggal' => $tanggal,
                            'gtk_id' => $gtkId,
                            'catatan' => filled($data['catatan'] ?? null) ? trim((string) $data['catatan']) : null,
                            'pencatat_id' => Filament::auth()->id(),
                        ]);
                    }
                });

                Notification::make()
                    ->success()
                    ->title('Jadwal piket tanggal '.$tanggal.' diperbarui')
                    ->send();
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('jadwalMingguan')
                ->label('Jadwal Mingguan & Generate')
                ->icon(Heroicon::OutlinedCalendarDays)
                ->modalWidth('3xl')
                ->fillForm(function (): array {
                    $tahunId = TahunAjaran::query()->where('is_aktif', true)->value('id');
                    $hariIni = Carbon::parse(AksesHarian::hariIni(), 'Asia/Jakarta');
                    $akhirSemester = $hariIni->month >= 7
                        ? $hariIni->copy()->endOfYear()
                        : Carbon::create($hariIni->year, 6, 30, 0, 0, 0, 'Asia/Jakarta');

                    $data = [
                        'tahun_ajaran_id' => $tahunId,
                        'semester' => null,
                        'hari_aktif' => array_map(fn (Hari $h): int => $h->value, Hari::cases()),
                        'terapkan_sekarang' => true,
                        'tanggal_mulai' => $hariIni->toDateString(),
                        'tanggal_selesai' => $akhirSemester->toDateString(),
                    ];

                    if ($tahunId !== null) {
                        foreach (static::muatTemplateMingguan((int) $tahunId, null) as $key => $ids) {
                            $data[$key] = $ids;
                        }
                    }

                    return $data;
                })
                ->schema([
                    Section::make('Periode & Hari Aktif')
                        ->columns(2)
                        ->schema([
                            Select::make('tahun_ajaran_id')
                                ->label('Tahun Ajaran')
                                ->options(fn (): array => TahunAjaran::query()->orderByDesc('nama')->pluck('nama', 'id')->all())
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn (Get $get, Set $set) => static::isiTemplateKeForm($get, $set)),
                            Select::make('semester')
                                ->label('Lingkup Semester')
                                ->placeholder('Seluruh Tahun Ajaran (Default)')
                                ->options(Semester::class)
                                ->live()
                                ->afterStateUpdated(fn (Get $get, Set $set) => static::isiTemplateKeForm($get, $set)),
                            CheckboxList::make('hari_aktif')
                                ->label('Hari Aktif Piket')
                                ->options(collect(Hari::cases())->mapWithKeys(fn (Hari $h): array => [$h->value => $h->getLabel()])->all())
                                ->columns(6)
                                ->columnSpanFull()
                                ->required(),
                        ]),
                    Section::make('Petugas Piket per Hari')
                        ->columns(2)
                        ->schema(
                            collect(Hari::cases())
                                ->map(fn (Hari $hari): Select => Select::make("hari_{$hari->value}")
                                    ->label($hari->getLabel())
                                    ->options(fn (): array => Gtk::query()->aktif()->orderBy('nama')->pluck('nama', 'id')->all())
                                    ->multiple()
                                    ->searchable()
                                    ->preload())
                                ->all(),
                        ),
                    Section::make('Terapkan ke Jadwal Harian')
                        ->columns(2)
                        ->schema([
                            Toggle::make('terapkan_sekarang')
                                ->label('Langsung generate ke penugasan harian (riwayat masa lalu tidak diubah)')
                                ->default(true)
                                ->live()
                                ->columnSpanFull(),
                            DatePicker::make('tanggal_mulai')
                                ->label('Mulai Tanggal')
                                ->visible(fn (Get $get): bool => (bool) $get('terapkan_sekarang'))
                                ->required(fn (Get $get): bool => (bool) $get('terapkan_sekarang')),
                            DatePicker::make('tanggal_selesai')
                                ->label('Sampai Tanggal')
                                ->visible(fn (Get $get): bool => (bool) $get('terapkan_sekarang'))
                                ->required(fn (Get $get): bool => (bool) $get('terapkan_sekarang')),
                        ]),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    $tahunAjaran = TahunAjaran::query()->findOrFail((int) $data['tahun_ajaran_id']);
                    $semesterVal = filled($data['semester'] ?? null) ? Semester::tryFrom((int) $data['semester']) : null;
                    $hariAktif = array_map('intval', $data['hari_aktif'] ?? []);

                    DB::transaction(function () use ($tahunAjaran, $semesterVal, $data, $hariAktif): void {
                        JadwalPiketMingguan::query()
                            ->where('tahun_ajaran_id', $tahunAjaran->id)
                            ->when(
                                $semesterVal !== null,
                                fn ($q) => $q->where('semester', $semesterVal->value),
                                fn ($q) => $q->whereNull('semester'),
                            )
                            ->delete();

                        foreach (Hari::cases() as $hari) {
                            $gtkIds = array_map('intval', $data["hari_{$hari->value}"] ?? []);
                            $aktif = in_array($hari->value, $hariAktif, true);

                            foreach (array_unique($gtkIds) as $gtkId) {
                                JadwalPiketMingguan::query()->create([
                                    'tahun_ajaran_id' => $tahunAjaran->id,
                                    'semester' => $semesterVal?->value,
                                    'hari' => $hari->value,
                                    'gtk_id' => $gtkId,
                                    'aktif' => $aktif,
                                ]);
                            }
                        }
                    });

                    if (! empty($data['terapkan_sekarang'])) {
                        $hasil = app(GeneratorPenugasanPiket::class)->generate(
                            $tahunAjaran,
                            $semesterVal,
                            Carbon::parse((string) $data['tanggal_mulai'], 'Asia/Jakarta'),
                            Carbon::parse((string) $data['tanggal_selesai'], 'Asia/Jakarta'),
                            (int) Filament::auth()->id(),
                            $hariAktif,
                            true,
                        );

                        Notification::make()
                            ->success()
                            ->title('Jadwal piket mingguan disimpan & diterapkan')
                            ->body("{$hasil['hari_efektif']} hari efektif diproses, {$hasil['penugasan_dibuat']} penugasan dibuat.")
                            ->send();

                        return;
                    }

                    Notification::make()->success()->title('Jadwal piket mingguan tersimpan')->send();
                }),
            Action::make('rekap')
                ->label('Rekap & Cetak')
                ->color('gray')
                ->url(fn (): string => RekapHarian::getUrl(panel: 'admin')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function dataKalender(): array
    {
        $tahunAktif = TahunAjaran::query()->where('is_aktif', true)->first();
        $template = $tahunAktif !== null
            ? JadwalPiketMingguan::query()
                ->with('gtk:id,nama')
                ->where('tahun_ajaran_id', $tahunAktif->id)
                ->whereNull('semester')
                ->where('aktif', true)
                ->get()
                ->groupBy(fn (JadwalPiketMingguan $item): int => $item->hari->value)
            : collect();

        $rosterMingguan = [];
        foreach (Hari::cases() as $hari) {
            $rosterMingguan[] = [
                'hari' => $hari->getLabel(),
                'petugas' => $template->get($hari->value, collect())
                    ->map(fn (JadwalPiketMingguan $item): string => $item->gtk?->nama ?? '-')
                    ->values()
                    ->all(),
            ];
        }

        $awalBulan = Carbon::create($this->tahun, $this->bulan, 1, 0, 0, 0, 'Asia/Jakarta');
        $akhirBulan = $awalBulan->copy()->endOfMonth();
        $todayStr = AksesHarian::hariIni();

        $penugasanBulan = Penugasan::query()
            ->with('gtk:id,nama')
            ->whereDate('tanggal', '>=', $awalBulan->toDateString())
            ->whereDate('tanggal', '<=', $akhirBulan->toDateString())
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Penugasan $item): string => $item->tanggal->toDateString());

        $liburBulan = $tahunAktif !== null
            ? KalenderAkademik::query()
                ->where('tahun_ajaran_id', $tahunAktif->id)
                ->where('jenis', JenisAgenda::Libur)
                ->whereDate('tanggal_mulai', '<=', $akhirBulan->toDateString())
                ->whereDate('tanggal_selesai', '>=', $awalBulan->toDateString())
                ->get(['nama', 'tanggal_mulai', 'tanggal_selesai'])
            : collect();

        $offsetAwal = $awalBulan->dayOfWeekIso - 1; // Senin = 0 .. Minggu = 6
        $cells = [];
        for ($i = 0; $i < $offsetAwal; $i++) {
            $cells[] = ['tanggal' => null, 'hari' => null, 'is_today' => false, 'is_minggu' => false, 'libur' => null, 'petugas' => []];
        }

        for ($day = 1; $day <= $akhirBulan->day; $day++) {
            $date = Carbon::create($this->tahun, $this->bulan, $day, 0, 0, 0, 'Asia/Jakarta');
            $tanggalStr = $date->toDateString();
            $agendaLibur = $liburBulan->first(
                fn (KalenderAkademik $item): bool => $item->tanggal_mulai->toDateString() <= $tanggalStr
                    && $item->tanggal_selesai->toDateString() >= $tanggalStr,
            );

            $cells[] = [
                'tanggal' => $tanggalStr,
                'hari' => $day,
                'is_today' => $tanggalStr === $todayStr,
                'is_minggu' => $date->dayOfWeekIso === 7,
                'libur' => $agendaLibur?->nama,
                'petugas' => $penugasanBulan->get($tanggalStr, collect())
                    ->map(fn (Penugasan $p): array => [
                        'id' => $p->id,
                        'nama' => $p->gtk?->nama ?? '-',
                        'catatan' => $p->catatan,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        while (count($cells) % 7 !== 0) {
            $cells[] = ['tanggal' => null, 'hari' => null, 'is_today' => false, 'is_minggu' => false, 'libur' => null, 'petugas' => []];
        }

        return [
            'namaTahunAjaran' => $tahunAktif?->nama ?? 'Belum ada tahun ajaran aktif',
            'labelBulan' => $awalBulan->translatedFormat('F Y'),
            'rosterMingguan' => $rosterMingguan,
            'mingguKalender' => array_chunk($cells, 7),
        ];
    }

    /**
     * @return array<string, list<int>>
     */
    protected static function muatTemplateMingguan(int $tahunAjaranId, ?int $semester): array
    {
        $rows = JadwalPiketMingguan::query()
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->when(
                $semester !== null,
                fn ($q) => $q->where('semester', $semester),
                fn ($q) => $q->whereNull('semester'),
            )
            ->get()
            ->groupBy(fn (JadwalPiketMingguan $item): int => $item->hari->value);

        $result = [];
        foreach (Hari::cases() as $hari) {
            $result["hari_{$hari->value}"] = $rows->get($hari->value, collect())->pluck('gtk_id')->all();
        }

        return $result;
    }

    protected static function isiTemplateKeForm(Get $get, Set $set): void
    {
        $tahunId = $get->integer('tahun_ajaran_id', isNullable: true);
        if ($tahunId === null) {
            return;
        }

        $semesterVal = $get->integer('semester', isNullable: true);
        foreach (static::muatTemplateMingguan($tahunId, $semesterVal) as $key => $ids) {
            $set($key, $ids);
        }
    }
}
