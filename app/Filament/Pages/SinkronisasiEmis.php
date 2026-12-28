<?php

namespace App\Filament\Pages;

use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Emis\SinkronisasiEmisGtk;
use App\Services\Emis\SinkronisasiEmisSiswa;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

class SinkronisasiEmis extends Page
{
    use WithFileUploads;

    protected string $view = 'filament.pages.sinkronisasi-emis';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Buku Induk';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Sinkronisasi EMIS';

    protected static ?string $title = 'Sinkronisasi EMIS';

    protected static ?string $slug = 'sinkronisasi-emis';

    public string $tab = 'siswa';

    /** @var list<TemporaryUploadedFile> */
    public array $fileSiswa = [];

    public bool $cekSemuaSiswaAktif = false;

    /** @var array<string, mixed>|null */
    public ?array $hasilSiswa = null;

    /** @var array<string, array{catat_pindah_masuk: bool, sekolah: string}> */
    public array $opsiBaru = [];

    /** @var array<string, array{aksi: string, sekolah: string, alasan: string}> */
    public array $opsiTidakAktif = [];

    /** @var array<int|string, array{aksi: string, sekolah: string, alasan: string}> */
    public array $opsiHilang = [];

    /** @var array<int|string, bool> */
    public array $opsiReaktivasi = [];

    /** @var array<string, int|string|null> */
    public array $pemetaanKelas = [];

    /** @var array<int, string> */
    public array $daftarKelasAksara = [];

    /** @var list<TemporaryUploadedFile> */
    public array $fileGtk = [];

    /** @var array<string, mixed>|null */
    public ?array $hasilGtk = null;

    public static function canAccess(): bool
    {
        return static::bolehSinkronSiswa() || static::bolehSinkronGtk();
    }

    protected static function bolehSinkronSiswa(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && (
            $user->hasRole(config('filament-shield.super_admin.name'))
            || $user->can('create', Siswa::class)
        );
    }

    protected static function bolehSinkronGtk(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && (
            $user->hasRole(config('filament-shield.super_admin.name'))
            || $user->can('create', Gtk::class)
        );
    }

    public function mount(): void
    {
        $tab = request()->query('tab');
        if (in_array($tab, ['siswa', 'gtk'], true)) {
            $this->tab = $tab;
        }
    }

    public function analisisSiswa(): void
    {
        abort_unless(static::bolehSinkronSiswa(), 403);

        $this->validate([
            'fileSiswa' => ['required', 'array', 'min:1'],
            'fileSiswa.*' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ], [
            'fileSiswa.required' => 'Pilih minimal satu file Excel (.xlsx) hasil ekspor Daftar Siswa dari EMIS.',
            'fileSiswa.*.mimes' => 'Semua file harus berformat Excel (.xlsx).',
        ]);

        $paths = array_values(array_filter(
            array_map(fn (TemporaryUploadedFile $f): ?string => $f->getRealPath() ?: null, $this->fileSiswa),
            fn (?string $p): bool => $p !== null && is_file($p),
        ));

        if ($paths === []) {
            Notification::make()->danger()->title('File gagal dibaca')->send();

            return;
        }

        $this->hasilSiswa = app(SinkronisasiEmisSiswa::class)->analisis($paths, $this->cekSemuaSiswaAktif);

        $this->daftarKelasAksara = Kelas::query()
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->pluck('nama', 'id')
            ->all();

        $this->pemetaanKelas = [];
        foreach ($this->hasilSiswa['kelas_terdeteksi'] as $k) {
            $this->pemetaanKelas[$k['kunci']] = $k['id'] !== null ? (string) $k['id'] : '';
        }

        $this->opsiBaru = [];
        foreach ($this->hasilSiswa['baru'] as $item) {
            $this->opsiBaru[$item['key']] = [
                'catat_pindah_masuk' => false,
                'sekolah' => '',
            ];
        }

        $this->opsiTidakAktif = [];
        foreach ($this->hasilSiswa['tidak_aktif'] as $item) {
            $this->opsiTidakAktif[$item['key']] = [
                'aksi' => 'pindah',
                'sekolah' => '',
                'alasan' => '',
            ];
        }

        $this->opsiHilang = [];
        foreach ($this->hasilSiswa['hilang'] as $item) {
            $this->opsiHilang[(string) $item['siswa_id']] = [
                'aksi' => 'abaikan',
                'sekolah' => '',
                'alasan' => '',
            ];
        }

        $this->opsiReaktivasi = [];
        foreach ($this->hasilSiswa['reaktivasi'] as $item) {
            $this->opsiReaktivasi[(string) $item['siswa_id']] = true;
        }

        Notification::make()
            ->info()
            ->title('Analisis selesai')
            ->body("{$this->hasilSiswa['total_baris']} baris terbaca dari ".count($this->hasilSiswa['sheet_terbaca']).' sheet.')
            ->send();
    }

    public function terapkanSiswa(): void
    {
        abort_unless(static::bolehSinkronSiswa(), 403);

        if ($this->hasilSiswa === null) {
            return;
        }

        $ringkasan = app(SinkronisasiEmisSiswa::class)->terapkan(
            $this->hasilSiswa,
            $this->opsiBaru,
            $this->opsiHilang,
            $this->opsiReaktivasi,
            opsiTidakAktif: $this->opsiTidakAktif,
            pemetaanKelas: $this->pemetaanKelas,
        );

        $this->hasilSiswa = null;
        $this->fileSiswa = [];
        $this->opsiBaru = [];
        $this->opsiTidakAktif = [];
        $this->opsiHilang = [];
        $this->opsiReaktivasi = [];
        $this->pemetaanKelas = [];

        Notification::make()
            ->success()
            ->title('Sinkronisasi Data Siswa EMIS selesai')
            ->body("Ditambahkan: {$ringkasan['ditambahkan']}, Diperbarui: {$ringkasan['diperbarui']}, Reaktivasi: {$ringkasan['direaktivasi']}, Mutasi dicatat: {$ringkasan['mutasi_dicatat']}, Lulus: {$ringkasan['diluluskan']}.")
            ->persistent()
            ->send();
    }

    public function analisisGtk(): void
    {
        abort_unless(static::bolehSinkronGtk(), 403);

        $this->validate([
            'fileGtk' => ['required', 'array', 'min:1'],
            'fileGtk.*' => ['required', 'file', 'mimes:xlsx', 'max:10240'],
        ], [
            'fileGtk.required' => 'Pilih minimal satu file Excel (.xlsx) hasil ekspor GTK dari EMIS.',
            'fileGtk.*.mimes' => 'Semua file harus berformat Excel (.xlsx).',
        ]);

        $paths = array_values(array_filter(
            array_map(fn (TemporaryUploadedFile $f): ?string => $f->getRealPath() ?: null, $this->fileGtk),
            fn (?string $p): bool => $p !== null && is_file($p),
        ));

        if ($paths === []) {
            Notification::make()->danger()->title('File gagal dibaca')->send();

            return;
        }

        $this->hasilGtk = app(SinkronisasiEmisGtk::class)->analisis($paths);

        Notification::make()
            ->info()
            ->title('Analisis GTK selesai')
            ->body("{$this->hasilGtk['total_baris']} baris terbaca dari sheet: ".implode(', ', $this->hasilGtk['sheet_terbaca']).'.')
            ->send();
    }

    public function terapkanGtk(): void
    {
        abort_unless(static::bolehSinkronGtk(), 403);

        if ($this->hasilGtk === null) {
            return;
        }

        $ringkasan = app(SinkronisasiEmisGtk::class)->terapkan($this->hasilGtk);

        $this->hasilGtk = null;
        $this->fileGtk = [];

        Notification::make()
            ->success()
            ->title('Sinkronisasi Data GTK EMIS selesai')
            ->body("GTK baru ditambahkan: {$ringkasan['ditambahkan']}, diperbarui: {$ringkasan['diperbarui']}.")
            ->persistent()
            ->send();
    }
}
