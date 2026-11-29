<?php

namespace App\Filament\Pages;

use App\Enums\Semester;
use App\Filament\Actions\BuatCapaianKompetensiAction;
use App\Filament\Resources\Rapors\Schemas\RaporForm;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\Rapor;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Kurikulum\SkemaPenilaian;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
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
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;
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
                    ->visible(fn (Get $get): bool => $get->filled('kelas_id') && $get->filled('mata_pelajaran_id'))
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
            ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('simpanNilai')
                ->label('Simpan Nilai')
                ->icon(Heroicon::OutlinedCheck)
                ->keyBindings(['mod+s'])
                ->disabled(fn (): bool => blank($this->data['nilai'] ?? null))
                ->action(fn () => $this->simpan()),
        ];
    }

    public function simpan(): void
    {
        $data = $this->form->getState();

        $tahunAjaranId = (int) $data['tahun_ajaran_id'];
        $semester = $data['semester'] instanceof Semester ? $data['semester'] : Semester::from((int) $data['semester']);
        $kolom = static::kolomTersimpan(TahunAjaran::skemaUntuk($tahunAjaranId));
        $kelasId = (int) $data['kelas_id'];
        $mataPelajaranId = (int) $data['mata_pelajaran_id'];
        $kkm = (int) $data['kkm'];

        abort_unless(static::bolehMengisi($tahunAjaranId, $kelasId, $mataPelajaranId), 403);

        $anggota = Siswa::query()->anggotaKelas($kelasId, $tahunAjaranId)->pluck('id')->flip();
        $tersimpan = 0;

        DB::transaction(function () use ($data, $anggota, $tahunAjaranId, $semester, $kelasId, $mataPelajaranId, $kkm, $kolom, &$tersimpan): void {
            foreach (static::barisDari($data) as $baris) {
                $siswaId = (int) ($baris['siswa_id'] ?? 0);
                $nilai = collect($kolom)
                    ->mapWithKeys(fn (string $jenis, string $nama): array => [$nama => match (true) {
                        blank($baris[$nama] ?? null) => null,
                        $jenis === 'angka' => (int) $baris[$nama],
                        default => (string) $baris[$nama],
                    }])
                    ->all();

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

        Notification::make()
            ->success()
            ->title('Nilai tersimpan')
            ->body("{$tersimpan} siswa diperbarui.")
            ->send();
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

            return;
        }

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

        $set('kkm', $kkmTersimpan ?? MataPelajaran::query()->whereKey($mataPelajaranId)->value('kkm'));

        $set('nilai', $daftarSiswa
            ->mapWithKeys(function (Siswa $siswa) use ($daftarRapor): array {
                /** @var Rapor|null $rapor */
                $rapor = $daftarRapor->get($siswa->id);
                $nilai = $rapor?->nilaiRapor->first();
                $terkunci = $rapor?->trashed() ?? false;

                return [(string) Str::uuid() => [
                    'siswa_id' => $siswa->id,
                    'terkunci' => $terkunci,
                    'nama' => "{$siswa->nis} - {$siswa->nama_lengkap}".($terkunci ? ' (rapor ada di Data terhapus)' : ''),
                    'nilai_pengetahuan' => $nilai?->nilai_pengetahuan,
                    'nilai_keterampilan' => $nilai?->nilai_keterampilan,
                    'nilai_akhir' => $nilai?->nilai_akhir,
                    'sikap' => $nilai?->sikap,
                    'capaian_kompetensi' => $nilai?->capaian_kompetensi,
                ]];
            })
            ->all());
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
            ...array_map(fn (string $kolom): TableColumn => TableColumn::make($skema->labelKolomNilai($kolom))->width('16%'), array_keys($skema->kolomNilai())),
            ...($skema->pakaiSikapMapel() ? [TableColumn::make('Sikap')->width('16%')] : []),
            ...($skema->pakaiCapaianKompetensi() ? [TableColumn::make('Capaian Kompetensi')->width('45%')] : []),
        ];
    }

    /**
     * @return array<int, Component>
     */
    protected static function fieldBaris(SkemaPenilaian $skema): array
    {
        $terkunci = fn (Get $get): bool => (bool) $get('terkunci');

        return [
            Hidden::make('siswa_id'),
            Hidden::make('terkunci'),
            TextEntry::make('nama')->hiddenLabel(),
            ...array_map(
                fn (string $kolom): TextInput => TextInput::make($kolom)
                    ->hiddenLabel()
                    ->numeric()
                    ->integer()
                    ->minValue(0)
                    ->maxValue(100)
                    ->disabled($terkunci),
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
