<?php

namespace App\Filament\Pages;

use App\Enums\JenisPenilaian;
use App\Enums\Semester;
use App\Filament\Actions\BuatCapaianKompetensiAction;
use App\Filament\Resources\Rapors\Schemas\RaporForm;
use App\Models\DetailNilaiSiswa;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\PenilaianMapel;
use App\Models\Rapor;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Kurikulum\KalkulatorNilaiMerdeka;
use App\Services\Kurikulum\SkemaPenilaian;
use App\Services\Nilai\EksporNilaiTemplateRdm;
use App\Services\Nilai\ImporNilaiTemplateRdm;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnitEnum;

/**
 * Enter one subject's grades for a whole class at once, the way teachers fill in their mark sheets. Each
 * student's report card for the semester is created when it does not exist yet.
 *
 * @property-read Schema $form
 */
class InputNilaiKelas extends Page
{
    /**
     * The Shield permission generated for this page.
     */
    public const string IZIN = 'View:InputNilaiKelas';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'Buku Induk';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Input Nilai per Kelas';

    protected static ?string $title = 'Input Nilai per Kelas';

    protected static ?string $slug = 'input-nilai-kelas';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User
            && $user->can(static::IZIN)
            && static::waliKelasGtkId($user) !== null;
    }

    protected static function waliKelasGtkId(mixed $user): ?int
    {
        if (! $user instanceof User || $user->gtk === null || ! $user->gtk->is_aktif) {
            return null;
        }

        $gtkId = $user->gtk->id;

        return Kelas::query()->aktif()->where('wali_kelas_id', $gtkId)->exists() ? $gtkId : null;
    }

    /**
     * The class a link opens the page on (?kelas=..&mapel=..), with that subject's grade sheet loaded.
     */
    #[Url]
    public ?int $kelas = null;

    #[Url]
    public ?int $mapel = null;

    public function mount(): void
    {
        $this->form->fill();

        if ($this->kelas !== null && $this->mapel !== null) {
            $this->data['kelas_id'] = $this->kelas;
            $this->data['mata_pelajaran_id'] = $this->mapel;
            $this->form->callAfterStateUpdated('data.mata_pelajaran_id');
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedSchema::make('form'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $muatUlang = fn (Get $get, Set $set) => static::muatNilai($get, $set);

        return $schema
            ->statePath('data')
            ->components([
                Section::make('Kelas & Mata Pelajaran')
                    ->columns(['default' => 1, 'md' => 2, 'xl' => 5])
                    ->schema([
                        Select::make('tahun_ajaran_id')
                            ->label('Tahun Ajaran')
                            ->options(fn (): array => static::opsiTahunAjaran())
                            ->default(fn (): ?int => TahunAjaran::query()->where('is_aktif', true)->value('id'))
                            ->live()
                            ->afterStateUpdated($muatUlang)
                            ->required(),
                        Select::make('semester')
                            ->options(Semester::class)
                            ->default(fn (): Semester => Semester::berdasarkanTanggal(now()))
                            ->live()
                            ->afterStateUpdated($muatUlang)
                            ->required(),
                        Select::make('kelas_id')
                            ->label('Kelas')
                            ->options(fn (Get $get): array => static::opsiKelas($get->integer('tahun_ajaran_id', isNullable: true)))
                            ->live()
                            ->afterStateUpdated($muatUlang)
                            ->required(),
                        Select::make('mata_pelajaran_id')
                            ->label('Mata Pelajaran')
                            ->options(fn (Get $get): array => static::opsiMataPelajaran($get->integer('tahun_ajaran_id', isNullable: true), $get->integer('kelas_id', isNullable: true)))
                            ->searchable()
                            ->live()
                            ->afterStateUpdated($muatUlang)
                            ->required(),
                        Group::make(fn (Get $get): array => [static::fieldKkm(RaporForm::skemaDari($get))]),
                    ]),
                Section::make('Daftar Nilai')
                    ->key('daftarNilai')
                    ->description(fn (Get $get): string => (RaporForm::skemaDari($get)->pakaiPredikat() ? 'Predikat dihitung otomatis dari nilai dan KKM. ' : '').'Baris yang dibiarkan kosong tidak dibuatkan rapor.')
                    ->visible(fn (Get $get): bool => $get->filled('kelas_id') && $get->filled('mata_pelajaran_id') && ! RaporForm::skemaDari($get)->pakaiSumatifSas())
                    ->headerActions([BuatCapaianKompetensiAction::make('nilai', mapelPerBaris: false)])
                    ->schema([
                        Text::make('Belum ada siswa di kelas ini pada tahun ajaran tersebut.')
                            ->visible(fn (Get $get): bool => $get->blank('nilai')),
                        Repeater::make('nilai')
                            ->hiddenLabel()
                            ->table(fn (Get $get): array => static::kolomTabel(RaporForm::skemaDari($get)))
                            ->schema(fn (Get $get): array => static::fieldBaris(RaporForm::skemaDari($get)))
                            ->addable(false)
                            ->deletable(false)
                            ->reorderable(false)
                            ->compact()
                            ->visible(fn (Get $get): bool => $get->filled('nilai')),
                    ]),
                Tabs::make('PenilaianMerdeka')
                    ->visible(fn (Get $get): bool => $get->filled('kelas_id') && $get->filled('mata_pelajaran_id') && RaporForm::skemaDari($get)->pakaiSumatifSas())
                    ->tabs([
                        Tab::make('Sumatif (SUM 1–15)')
                            ->schema([
                                Group::make([
                                    Select::make('sumatif_nomor')
                                        ->label('Pilih Sumatif')
                                        ->options(fn (Get $get): array => static::opsiSumatif($get))
                                        ->default(1)
                                        ->live()
                                        ->afterStateUpdated(fn (Get $get, Set $set) => static::muatSlotSumatif($get, $set))
                                        ->required(),
                                    TextInput::make('sumatif_materi')
                                        ->label('Materi Sumatif')
                                        ->placeholder('Contoh: Operasi bilangan bulat')
                                        ->columnSpan(2),
                                    TextInput::make('sumatif_kktp')
                                        ->label('KKTP Sumatif')
                                        ->numeric()
                                        ->integer()
                                        ->minValue(0)
                                        ->maxValue(100),
                                ])->columns(['default' => 1, 'md' => 4]),
                                Text::make('Belum ada siswa di kelas ini pada tahun ajaran tersebut.')
                                    ->visible(fn (Get $get): bool => $get->blank('sumatif_nilai')),
                                Repeater::make('sumatif_nilai')
                                    ->hiddenLabel()
                                    ->table([
                                        TableColumn::make('Siswa'),
                                        TableColumn::make('Nilai Sumatif')->width('24%'),
                                    ])
                                    ->schema([
                                        Hidden::make('siswa_id'),
                                        Hidden::make('terkunci'),
                                        TextEntry::make('nama')->hiddenLabel(),
                                        TextInput::make('nilai')
                                            ->hiddenLabel()
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->disabled(fn (Get $get): bool => (bool) $get('terkunci')),
                                    ])
                                    ->addable(false)
                                    ->deletable(false)
                                    ->reorderable(false)
                                    ->compact()
                                    ->visible(fn (Get $get): bool => $get->filled('sumatif_nilai')),
                            ]),
                        Tab::make('SAS (SAS 1)')
                            ->schema([
                                TextInput::make('sas_materi')
                                    ->label('Materi SAS')
                                    ->placeholder('Contoh: Materi semester berjalan'),
                                Text::make('Belum ada siswa di kelas ini pada tahun ajaran tersebut.')
                                    ->visible(fn (Get $get): bool => $get->blank('sas_nilai')),
                                Repeater::make('sas_nilai')
                                    ->hiddenLabel()
                                    ->table([
                                        TableColumn::make('Siswa'),
                                        TableColumn::make('Nilai SAS')->width('24%'),
                                    ])
                                    ->schema([
                                        Hidden::make('siswa_id'),
                                        Hidden::make('terkunci'),
                                        TextEntry::make('nama')->hiddenLabel(),
                                        TextInput::make('nilai')
                                            ->hiddenLabel()
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->maxValue(100)
                                            ->disabled(fn (Get $get): bool => (bool) $get('terkunci')),
                                    ])
                                    ->addable(false)
                                    ->deletable(false)
                                    ->reorderable(false)
                                    ->compact()
                                    ->visible(fn (Get $get): bool => $get->filled('sas_nilai')),
                            ]),
                        Tab::make('Rekap & Nilai Akhir')
                            ->schema([
                                Section::make('Rekap Nilai & Capaian Kompetensi')
                                    ->description(fn (): string => static::bolehOverrideNilaiAkhir()
                                        ? 'Nilai Akhir dihitung otomatis dari Sumatif & SAS, dan dapat diubah manual oleh Admin.'
                                        : 'Nilai Akhir dihitung otomatis dari rata-rata Sumatif & SAS.')
                                    ->headerActions([BuatCapaianKompetensiAction::make('nilai', mapelPerBaris: false)])
                                    ->schema([
                                        Text::make('Belum ada siswa di kelas ini pada tahun ajaran tersebut.')
                                            ->visible(fn (Get $get): bool => $get->blank('nilai')),
                                        Repeater::make('nilai')
                                            ->hiddenLabel()
                                            ->table(fn (Get $get): array => static::kolomTabel(RaporForm::skemaDari($get)))
                                            ->schema(fn (Get $get): array => static::fieldBaris(RaporForm::skemaDari($get)))
                                            ->addable(false)
                                            ->deletable(false)
                                            ->reorderable(false)
                                            ->compact()
                                            ->visible(fn (Get $get): bool => $get->filled('nilai')),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getHeaderActions(): array
    {
        $siapSumatifSas = function (): bool {
            $tahunAjaranId = (int) ($this->data['tahun_ajaran_id'] ?? 0);
            $kelasId = (int) ($this->data['kelas_id'] ?? 0);
            $mapelId = (int) ($this->data['mata_pelajaran_id'] ?? 0);
            if ($tahunAjaranId <= 0 || $kelasId <= 0 || $mapelId <= 0) {
                return false;
            }

            return TahunAjaran::skemaUntuk($tahunAjaranId)->pakaiSumatifSas();
        };

        return [
            ActionGroup::make([
                Action::make('unduhTemplateSumatif')
                    ->label('Export Nilai Sumatif ke RDM (.xlsx)')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (): BinaryFileResponse => $this->unduhTemplate(JenisPenilaian::Sumatif)),
                Action::make('unduhTemplateSas')
                    ->label('Export Nilai SAS ke RDM (.xlsx)')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn (): BinaryFileResponse => $this->unduhTemplate(JenisPenilaian::Sas)),
            ])
                ->label('Export ke RDM')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->color('gray')
                ->button()
                ->visible($siapSumatifSas),
            Action::make('imporExcel')
                ->label('Import dari RDM')
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('info')
                ->visible($siapSumatifSas)
                ->modalHeading('Import Nilai / Template dari RDM')
                ->modalDescription('Unggah file Excel format RDM (Template Nilai Sumatif SUM 1–15 atau Template SAS 1). Nilai otomatis masuk ke sistem sekaligus menyinkronkan ID Siswa & NIS dari RDM.')
                ->schema([
                    FileUpload::make('file')
                        ->label('File Excel RDM (.xlsx)')
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->storeFiles(false)
                        ->required(),
                ])
                ->action(function (array $data, ImporNilaiTemplateRdm $importer): void {
                    $file = $data['file'] ?? null;
                    $path = $file instanceof TemporaryUploadedFile ? $file->getRealPath() : null;
                    if (! is_string($path) || $path === '') {
                        Notification::make()->danger()->title('File tidak valid')->send();

                        return;
                    }

                    $tahunAjaranId = (int) $this->data['tahun_ajaran_id'];
                    $semesterRaw = $this->data['semester'];
                    $semester = $semesterRaw instanceof Semester ? $semesterRaw : Semester::from((int) $semesterRaw);
                    $kelasId = (int) $this->data['kelas_id'];
                    $mataPelajaranId = (int) $this->data['mata_pelajaran_id'];

                    abort_unless(static::bolehMengisi($tahunAjaranId, $kelasId, $mataPelajaranId), 403);

                    $hasil = $importer->impor($path, $tahunAjaranId, $semester, $kelasId, $mataPelajaranId);

                    $this->form->callAfterStateUpdated('data.mata_pelajaran_id');

                    $pesan = "{$hasil['sheet_diproses']} sheet diproses, {$hasil['nilai_tersimpan']} nilai disimpan, {$hasil['nilai_akhir_diperbarui']} Nilai Akhir diperbarui.";
                    if ($hasil['rdm_id_disinkronkan'] > 0) {
                        $pesan .= " {$hasil['rdm_id_disinkronkan']} ID Siswa RDM disinkronkan.";
                    }
                    if ($hasil['siswa_tidak_ditemukan'] !== []) {
                        $pesan .= ' Siswa tidak cocok: '.implode(', ', array_slice($hasil['siswa_tidak_ditemukan'], 0, 5));
                    }

                    Notification::make()
                        ->success()
                        ->title('Import RDM selesai')
                        ->body($pesan)
                        ->send();
                }),
            Action::make('simpanNilai')
                ->label('Simpan Nilai')
                ->icon(Heroicon::OutlinedCheck)
                ->keyBindings(['mod+s'])
                ->disabled(fn (): bool => blank($this->data['nilai'] ?? null))
                ->action(fn () => $this->simpan()),
        ];
    }

    public function unduhTemplate(JenisPenilaian $jenis): BinaryFileResponse
    {
        $tahunAjaranId = (int) $this->data['tahun_ajaran_id'];
        $semesterRaw = $this->data['semester'];
        $semester = $semesterRaw instanceof Semester ? $semesterRaw : Semester::from((int) $semesterRaw);
        $kelasId = (int) $this->data['kelas_id'];
        $mataPelajaranId = (int) $this->data['mata_pelajaran_id'];

        abort_unless(static::bolehMengisi($tahunAjaranId, $kelasId, $mataPelajaranId), 403);

        $file = app(EksporNilaiTemplateRdm::class)->ekspor($tahunAjaranId, $semester, $kelasId, $mataPelajaranId, $jenis);

        return response()->download($file['path'], $file['filename'])->deleteFileAfterSend(true);
    }

    public function simpan(): void
    {
        $data = $this->form->getState();

        $tahunAjaranId = (int) $data['tahun_ajaran_id'];
        $semester = $data['semester'] instanceof Semester ? $data['semester'] : Semester::from((int) $data['semester']);
        $skema = TahunAjaran::skemaUntuk($tahunAjaranId);
        $kolom = static::kolomTersimpan($skema);
        $kelasId = (int) $data['kelas_id'];
        $mataPelajaranId = (int) $data['mata_pelajaran_id'];
        $kkm = (int) $data['kkm'];

        abort_unless(static::bolehMengisi($tahunAjaranId, $kelasId, $mataPelajaranId), 403);

        $anggota = Siswa::query()->anggotaKelas($kelasId, $tahunAjaranId)->pluck('id')->flip();
        $tersimpan = 0;

        DB::transaction(function () use ($data, $anggota, $tahunAjaranId, $semester, $kelasId, $mataPelajaranId, $kkm, $kolom, $skema, &$tersimpan): void {
            if ($skema->pakaiSumatifSas()) {
                $this->simpanSumatifDanSas($data, $anggota->keys()->all(), $tahunAjaranId, $semester, $kelasId, $mataPelajaranId, $kkm);
            }

            $kalkulasi = $skema->pakaiSumatifSas()
                ? app(KalkulatorNilaiMerdeka::class)->hitungUntukKelas($tahunAjaranId, $semester, $kelasId, $mataPelajaranId, $anggota->keys()->all())
                : [];

            foreach (static::barisDari($data) as $baris) {
                $siswaId = (int) ($baris['siswa_id'] ?? 0);
                $nilai = collect($kolom)
                    ->mapWithKeys(fn (string $jenis, string $nama): array => [$nama => match (true) {
                        blank($baris[$nama] ?? null) => null,
                        $jenis === 'angka' => (int) $baris[$nama],
                        default => (string) $baris[$nama],
                    }])
                    ->all();

                if ($skema->pakaiSumatifSas() && ! static::bolehOverrideNilaiAkhir()) {
                    $nilai['nilai_akhir'] = $kalkulasi[$siswaId]['nilai_akhir'] ?? ($nilai['nilai_akhir'] ?? null);
                } elseif ($skema->pakaiSumatifSas() && ($nilai['nilai_akhir'] ?? null) === null && isset($kalkulasi[$siswaId]['nilai_akhir'])) {
                    $nilai['nilai_akhir'] = $kalkulasi[$siswaId]['nilai_akhir'];
                }

                if (! $anggota->has($siswaId)) {
                    continue;
                }

                $rapor = Rapor::query()
                    ->withTrashed()
                    ->where('siswa_id', $siswaId)
                    ->where('tahun_ajaran_id', $tahunAjaranId)
                    ->where('semester', $semester)
                    ->first();

                if ($rapor?->trashed()) {
                    continue;
                }

                $nilaiLama = $rapor?->nilaiRapor()->where('mata_pelajaran_id', $mataPelajaranId)->first();

                if ($nilaiLama === null && array_filter($nilai, filled(...)) === []) {
                    continue;
                }

                $rapor ??= Rapor::query()->create([
                    'siswa_id' => $siswaId,
                    'tahun_ajaran_id' => $tahunAjaranId,
                    'semester' => $semester,
                    'kelas_id' => $kelasId,
                ]);

                NilaiRapor::query()->updateOrCreate(
                    ['rapor_id' => $rapor->id, 'mata_pelajaran_id' => $mataPelajaranId],
                    ['kkm' => $kkm, ...$nilai],
                );

                $tersimpan++;
            }
        });

        if ($skema->pakaiSumatifSas()) {
            $this->form->callAfterStateUpdated('data.mata_pelajaran_id');
        }

        Notification::make()
            ->success()
            ->title('Nilai tersimpan')
            ->body("{$tersimpan} siswa diperbarui.")
            ->send();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, int>  $anggotaIds
     */
    private function simpanSumatifDanSas(
        array $data,
        array $anggotaIds,
        int $tahunAjaranId,
        Semester $semester,
        int $kelasId,
        int $mataPelajaranId,
        int $kkm,
    ): void {
        $anggotaFlip = array_flip($anggotaIds);

        // Simpan slot Sumatif aktif jika ada isi
        $sumatifNomor = max(1, min(PenilaianMapel::MAX_SUMATIF, (int) ($data['sumatif_nomor'] ?? 1)));
        $sumatifMateri = filled($data['sumatif_materi'] ?? null) ? trim((string) $data['sumatif_materi']) : null;
        $sumatifKktp = filled($data['sumatif_kktp'] ?? null) ? (int) $data['sumatif_kktp'] : $kkm;
        $sumatifBaris = is_array($data['sumatif_nilai'] ?? null) ? $data['sumatif_nilai'] : [];

        $adaNilaiSumatif = collect($sumatifBaris)->contains(fn (mixed $r): bool => is_array($r) && filled($r['nilai'] ?? null));
        if ($sumatifMateri !== null || $adaNilaiSumatif) {
            $penilaianSumatif = PenilaianMapel::query()->updateOrCreate(
                [
                    'tahun_ajaran_id' => $tahunAjaranId,
                    'semester' => $semester,
                    'kelas_id' => $kelasId,
                    'mata_pelajaran_id' => $mataPelajaranId,
                    'jenis' => JenisPenilaian::Sumatif,
                    'nomor' => $sumatifNomor,
                ],
                [
                    'materi' => $sumatifMateri,
                    'kktp' => $sumatifKktp,
                ],
            );

            foreach ($sumatifBaris as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $siswaId = (int) ($row['siswa_id'] ?? 0);
                if (! isset($anggotaFlip[$siswaId])) {
                    continue;
                }
                $nilai = filled($row['nilai'] ?? null) ? (int) $row['nilai'] : null;
                if ($nilai === null) {
                    DetailNilaiSiswa::query()
                        ->where('penilaian_mapel_id', $penilaianSumatif->id)
                        ->where('siswa_id', $siswaId)
                        ->delete();
                } else {
                    DetailNilaiSiswa::query()->updateOrCreate(
                        ['penilaian_mapel_id' => $penilaianSumatif->id, 'siswa_id' => $siswaId],
                        ['nilai' => $nilai],
                    );
                }
            }
        }

        // Simpan SAS 1 jika ada isi
        $sasMateri = filled($data['sas_materi'] ?? null) ? trim((string) $data['sas_materi']) : null;
        $sasBaris = is_array($data['sas_nilai'] ?? null) ? $data['sas_nilai'] : [];
        $adaNilaiSas = collect($sasBaris)->contains(fn (mixed $r): bool => is_array($r) && filled($r['nilai'] ?? null));

        if ($sasMateri !== null || $adaNilaiSas) {
            $penilaianSas = PenilaianMapel::query()->updateOrCreate(
                [
                    'tahun_ajaran_id' => $tahunAjaranId,
                    'semester' => $semester,
                    'kelas_id' => $kelasId,
                    'mata_pelajaran_id' => $mataPelajaranId,
                    'jenis' => JenisPenilaian::Sas,
                    'nomor' => 1,
                ],
                [
                    'materi' => $sasMateri,
                    'kktp' => null,
                ],
            );

            foreach ($sasBaris as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $siswaId = (int) ($row['siswa_id'] ?? 0);
                if (! isset($anggotaFlip[$siswaId])) {
                    continue;
                }
                $nilai = filled($row['nilai'] ?? null) ? (int) $row['nilai'] : null;
                if ($nilai === null) {
                    DetailNilaiSiswa::query()
                        ->where('penilaian_mapel_id', $penilaianSas->id)
                        ->where('siswa_id', $siswaId)
                        ->delete();
                } else {
                    DetailNilaiSiswa::query()->updateOrCreate(
                        ['penilaian_mapel_id' => $penilaianSas->id, 'siswa_id' => $siswaId],
                        ['nilai' => $nilai],
                    );
                }
            }
        }
    }

    /**
     * @return array<int, string>
     */
    protected static function opsiTahunAjaran(): array
    {
        return TahunAjaran::query()->orderByDesc('nama')->pluck('nama', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    protected static function opsiKelas(?int $tahunAjaranId): array
    {
        $gtkId = static::waliKelasGtkId(Filament::auth()->user());

        return Kelas::query()
            ->aktif()
            ->where('wali_kelas_id', $gtkId ?? 0)
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->pluck('nama', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected static function opsiMataPelajaran(?int $tahunAjaranId, ?int $kelasId): array
    {
        return MataPelajaran::query()->aktifBerurutan()->pluck('nama', 'id')->all();
    }

    /**
     * Whether the signed-in user may enter this subject's grades for the class; the teacher panel narrows it to the
     * subjects the teacher is assigned.
     */
    protected static function bolehMengisi(int $tahunAjaranId, int $kelasId, int $mataPelajaranId): bool
    {
        $gtkId = static::waliKelasGtkId(Filament::auth()->user());

        return $gtkId !== null
            && Kelas::query()->aktif()->whereKey($kelasId)->where('wali_kelas_id', $gtkId)->exists();
    }

    protected static function muatNilai(Get $get, Set $set): void
    {
        $tahunAjaranId = $get->integer('tahun_ajaran_id', isNullable: true);
        $kelasId = $get->integer('kelas_id', isNullable: true);
        $mataPelajaranId = $get->integer('mata_pelajaran_id', isNullable: true);
        $semester = $get('semester');
        $semester = $semester instanceof Semester ? $semester : Semester::tryFrom((int) $semester);

        if ($tahunAjaranId === null || $kelasId === null || $mataPelajaranId === null || $semester === null || ! static::bolehMengisi($tahunAjaranId, $kelasId, $mataPelajaranId)) {
            $set('nilai', []);
            $set('sumatif_nilai', []);
            $set('sas_nilai', []);

            return;
        }

        $skema = TahunAjaran::skemaUntuk($tahunAjaranId);
        $daftarSiswa = Siswa::query()->anggotaKelas($kelasId, $tahunAjaranId)->orderBy('nama_lengkap')->get();

        $daftarRapor = Rapor::query()
            ->withTrashed()
            ->whereIn('siswa_id', $daftarSiswa->modelKeys())
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->with(['nilaiRapor' => fn ($query) => $query->where('mata_pelajaran_id', $mataPelajaranId)])
            ->get()
            ->keyBy('siswa_id');

        $kkmTersimpan = $daftarRapor->flatMap(fn (Rapor $rapor) => $rapor->nilaiRapor)->pluck('kkm')->first();
        $kkmDefault = $kkmTersimpan ?? MataPelajaran::query()->whereKey($mataPelajaranId)->value('kkm');

        $set('kkm', $kkmDefault);

        $kalkulasi = $skema->pakaiSumatifSas()
            ? app(KalkulatorNilaiMerdeka::class)->hitungUntukKelas($tahunAjaranId, $semester, $kelasId, $mataPelajaranId, $daftarSiswa)
            : [];

        $set('nilai', $daftarSiswa
            ->mapWithKeys(function (Siswa $siswa) use ($daftarRapor, $kalkulasi): array {
                /** @var Rapor|null $rapor */
                $rapor = $daftarRapor->get($siswa->id);
                $nilai = $rapor?->nilaiRapor->first();
                $terkunci = $rapor?->trashed() ?? false;
                $ringkas = $kalkulasi[$siswa->id] ?? ['rata_sumatif' => null, 'nilai_sas' => null, 'nilai_akhir' => null];

                return [(string) Str::uuid() => [
                    'siswa_id' => $siswa->id,
                    'terkunci' => $terkunci,
                    'nama' => $siswa->labelPilihan().($terkunci ? ' (rapor ada di Data terhapus)' : ''),
                    'rata_sumatif' => $ringkas['rata_sumatif'] !== null ? number_format($ringkas['rata_sumatif'], 1) : '-',
                    'nilai_sas' => $ringkas['nilai_sas'] ?? '-',
                    'nilai_pengetahuan' => $nilai?->nilai_pengetahuan,
                    'nilai_keterampilan' => $nilai?->nilai_keterampilan,
                    'nilai_akhir' => $nilai->nilai_akhir ?? $ringkas['nilai_akhir'],
                    'sikap' => $nilai?->sikap,
                    'capaian_kompetensi' => $nilai?->capaian_kompetensi,
                ]];
            })
            ->all());

        if ($skema->pakaiSumatifSas()) {
            if (! $get('sumatif_nomor')) {
                $set('sumatif_nomor', 1);
            }
            static::muatSlotSumatif($get, $set, $daftarSiswa, $daftarRapor, $kkmDefault);
            static::muatSas($get, $set, $daftarSiswa, $daftarRapor);
        } else {
            $set('sumatif_nilai', []);
            $set('sas_nilai', []);
        }
    }

    /**
     * @return array<int, string>
     */
    protected static function opsiSumatif(Get $get): array
    {
        $tahunAjaranId = $get->integer('tahun_ajaran_id', isNullable: true);
        $kelasId = $get->integer('kelas_id', isNullable: true);
        $mataPelajaranId = $get->integer('mata_pelajaran_id', isNullable: true);
        $semester = $get('semester');
        $semester = $semester instanceof Semester ? $semester : Semester::tryFrom((int) $semester);

        $terisi = collect();
        if ($tahunAjaranId !== null && $kelasId !== null && $mataPelajaranId !== null && $semester !== null) {
            $terisi = PenilaianMapel::query()
                ->where('tahun_ajaran_id', $tahunAjaranId)
                ->where('semester', $semester)
                ->where('kelas_id', $kelasId)
                ->where('mata_pelajaran_id', $mataPelajaranId)
                ->where('jenis', JenisPenilaian::Sumatif)
                ->withCount(['detailNilai' => fn ($q) => $q->whereNotNull('nilai')])
                ->get()
                ->keyBy('nomor');
        }

        $opsi = [];
        for ($i = 1; $i <= PenilaianMapel::MAX_SUMATIF; $i++) {
            /** @var PenilaianMapel|null $item */
            $item = $terisi->get($i);
            $count = $item ? (int) $item->detail_nilai_count : 0;
            $opsi[$i] = $count > 0 ? "SUM {$i} ({$count} nilai)" : "SUM {$i}";
        }

        return $opsi;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Siswa>|null  $daftarSiswa
     * @param  Collection<int, Rapor>|null  $daftarRapor
     */
    protected static function muatSlotSumatif(
        Get $get,
        Set $set,
        mixed $daftarSiswa = null,
        mixed $daftarRapor = null,
        ?int $kkmDefault = null,
    ): void {
        $tahunAjaranId = $get->integer('tahun_ajaran_id', isNullable: true);
        $kelasId = $get->integer('kelas_id', isNullable: true);
        $mataPelajaranId = $get->integer('mata_pelajaran_id', isNullable: true);
        $semester = $get('semester');
        $semester = $semester instanceof Semester ? $semester : Semester::tryFrom((int) $semester);
        $nomor = max(1, min(PenilaianMapel::MAX_SUMATIF, (int) ($get('sumatif_nomor') ?? 1)));

        if ($tahunAjaranId === null || $kelasId === null || $mataPelajaranId === null || $semester === null) {
            $set('sumatif_nilai', []);

            return;
        }

        $daftarSiswa ??= Siswa::query()->anggotaKelas($kelasId, $tahunAjaranId)->orderBy('nama_lengkap')->get();
        $daftarRapor ??= Rapor::query()
            ->withTrashed()
            ->whereIn('siswa_id', $daftarSiswa->modelKeys())
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->get()
            ->keyBy('siswa_id');

        $penilaian = PenilaianMapel::query()
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->where('kelas_id', $kelasId)
            ->where('mata_pelajaran_id', $mataPelajaranId)
            ->where('jenis', JenisPenilaian::Sumatif)
            ->where('nomor', $nomor)
            ->with('detailNilai')
            ->first();

        $nilaiMap = $penilaian?->detailNilai->pluck('nilai', 'siswa_id')->all() ?? [];
        $set('sumatif_materi', $penilaian->materi ?? '');
        $set('sumatif_kktp', $penilaian->kktp ?? $kkmDefault ?? ($get->integer('kkm', isNullable: true) ?? 75));

        $set('sumatif_nilai', $daftarSiswa
            ->mapWithKeys(function (Siswa $siswa) use ($daftarRapor, $nilaiMap): array {
                /** @var Rapor|null $rapor */
                $rapor = $daftarRapor->get($siswa->id);
                $terkunci = $rapor?->trashed() ?? false;

                return [(string) Str::uuid() => [
                    'siswa_id' => $siswa->id,
                    'terkunci' => $terkunci,
                    'nama' => $siswa->labelPilihan(),
                    'nilai' => $nilaiMap[$siswa->id] ?? null,
                ]];
            })
            ->all());
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Siswa>  $daftarSiswa
     * @param  Collection<int, Rapor>  $daftarRapor
     */
    protected static function muatSas(Get $get, Set $set, mixed $daftarSiswa, mixed $daftarRapor): void
    {
        $tahunAjaranId = $get->integer('tahun_ajaran_id', isNullable: true);
        $kelasId = $get->integer('kelas_id', isNullable: true);
        $mataPelajaranId = $get->integer('mata_pelajaran_id', isNullable: true);
        $semester = $get('semester');
        $semester = $semester instanceof Semester ? $semester : Semester::tryFrom((int) $semester);

        if ($tahunAjaranId === null || $kelasId === null || $mataPelajaranId === null || $semester === null) {
            $set('sas_nilai', []);

            return;
        }

        $penilaian = PenilaianMapel::query()
            ->where('tahun_ajaran_id', $tahunAjaranId)
            ->where('semester', $semester)
            ->where('kelas_id', $kelasId)
            ->where('mata_pelajaran_id', $mataPelajaranId)
            ->where('jenis', JenisPenilaian::Sas)
            ->where('nomor', 1)
            ->with('detailNilai')
            ->first();

        $nilaiMap = $penilaian?->detailNilai->pluck('nilai', 'siswa_id')->all() ?? [];
        $set('sas_materi', $penilaian->materi ?? '');

        $set('sas_nilai', $daftarSiswa
            ->mapWithKeys(function (Siswa $siswa) use ($daftarRapor, $nilaiMap): array {
                /** @var Rapor|null $rapor */
                $rapor = $daftarRapor->get($siswa->id);
                $terkunci = $rapor?->trashed() ?? false;

                return [(string) Str::uuid() => [
                    'siswa_id' => $siswa->id,
                    'terkunci' => $terkunci,
                    'nama' => $siswa->labelPilihan(),
                    'nilai' => $nilaiMap[$siswa->id] ?? null,
                ]];
            })
            ->all());
    }

    protected static function bolehOverrideNilaiAkhir(): bool
    {
        return true;
    }

    /**
     * The read-only KKM/KKTP of the chosen subject, changed through its modal for the whole class.
     */
    protected static function fieldKkm(SkemaPenilaian $skema): TextInput
    {
        $label = $skema->labelKkm();

        return TextInput::make('kkm')
            ->label($label)
            ->numeric()
            ->integer()
            ->minValue(1)
            ->maxValue(100)
            ->readOnly()
            ->suffixAction(RaporForm::aksiUbahKkm(
                "{$label} ini dipakai untuk semua siswa kelas ini pada mata pelajaran dan semester yang dipilih. {$label} bawaan mata pelajaran diubah di menu Mata Pelajaran.",
                $label,
            ))
            ->required();
    }

    /**
     * @return array<int, TableColumn>
     */
    protected static function kolomTabel(SkemaPenilaian $skema): array
    {
        return [
            TableColumn::make('Siswa'),
            ...($skema->pakaiSumatifSas() ? [
                TableColumn::make('Rata Sumatif')->width('12%'),
                TableColumn::make('SAS')->width('10%'),
            ] : []),
            ...array_map(fn (string $kolom): TableColumn => TableColumn::make($skema->labelKolomNilai($kolom))->width('14%'), array_keys($skema->kolomNilai())),
            ...($skema->pakaiSikapMapel() ? [TableColumn::make('Sikap')->width('16%')] : []),
            ...($skema->pakaiCapaianKompetensi() ? [TableColumn::make('Capaian Kompetensi')->width('42%')] : []),
        ];
    }

    /**
     * @return array<int, Component>
     */
    protected static function fieldBaris(SkemaPenilaian $skema): array
    {
        $terkunci = fn (Get $get): bool => (bool) $get('terkunci');
        $kunciNilaiAkhir = $skema->pakaiSumatifSas() && ! static::bolehOverrideNilaiAkhir();

        return [
            Hidden::make('siswa_id'),
            Hidden::make('terkunci'),
            TextEntry::make('nama')->hiddenLabel(),
            ...($skema->pakaiSumatifSas() ? [
                TextEntry::make('rata_sumatif')->hiddenLabel(),
                TextEntry::make('nilai_sas')->hiddenLabel(),
            ] : []),
            ...array_map(
                fn (string $kolom): TextInput => TextInput::make($kolom)
                    ->hiddenLabel()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->disabled(fn (Get $get): bool => $terkunci($get) || ($kolom === 'nilai_akhir' && $kunciNilaiAkhir)),
                array_keys($skema->kolomNilai()),
            ),
            ...($skema->pakaiSikapMapel() ? [
                Select::make('sikap')
                    ->hiddenLabel()
                    ->options(array_combine(array_keys(RaporForm::PREDIKAT_SIKAP), array_keys(RaporForm::PREDIKAT_SIKAP)))
                    ->disabled($terkunci),
            ] : []),
            ...($skema->pakaiCapaianKompetensi() ? [
                Textarea::make('capaian_kompetensi')
                    ->hiddenLabel()
                    ->rows(1)
                    ->autosize()
                    ->disabled($terkunci),
            ] : []),
        ];
    }

    /**
     * The grade columns this curriculum saves, column => "angka" (score) or "teks".
     *
     * @return array<string, string>
     */
    protected static function kolomTersimpan(SkemaPenilaian $skema): array
    {
        return [
            ...array_fill_keys(array_keys($skema->kolomNilai()), 'angka'),
            ...($skema->pakaiSikapMapel() ? ['sikap' => 'teks'] : []),
            ...($skema->pakaiCapaianKompetensi() ? ['capaian_kompetensi' => 'teks'] : []),
        ];
    }

    /**
     * The grade rows of the form state.
     *
     * @param  array<string, mixed>  $data
     * @return array<array-key, array<string, mixed>>
     */
    protected static function barisDari(array $data): array
    {
        return is_array($data['nilai'] ?? null) ? array_filter($data['nilai'], is_array(...)) : [];
    }
}
