<?php

namespace App\Models;

use App\Enums\Agama;
use App\Enums\JenisKelamin;
use App\Enums\JenisMutasi;
use App\Enums\JenisOrangTua;
use App\Enums\StatusSiswa;
use App\Models\Concerns\CatatAktivitas;
use BokshornIt\FilamentActivityTimeline\Contracts\ProvidesActivityTitle;
use Database\Factories\SiswaFactory;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string|null $nis
 * @property string|null $nik
 * @property string|null $nisn
 * @property int|null $kelas_id
 * @property StatusSiswa $status
 * @property string|null $foto
 * @property string $nama_lengkap
 * @property string|null $nama_panggilan
 * @property JenisKelamin $jenis_kelamin
 * @property string|null $tempat_lahir
 * @property Carbon|null $tanggal_lahir
 * @property Agama|null $agama
 * @property string $kewarganegaraan
 * @property array<int, array{tahun: string|null, kelas: string|null, dari: string|null}>|null $beasiswa
 * @property array<int, string>|null $prestasi
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Guarded(['id'])]
class Siswa extends Model implements ProvidesActivityTitle
{
    use CatatAktivitas;

    /** @use HasFactory<SiswaFactory> */
    use HasFactory;

    use SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StatusSiswa::class,
            'jenis_kelamin' => JenisKelamin::class,
            'agama' => Agama::class,
            'tanggal_lahir' => 'date',
            'tanggal_sttb' => 'date',
            'tanggal_diterima' => 'date',
            'tanggal_meninggalkan_sekolah' => 'date',
            'tanggal_tamat' => 'date',
            'tanggal_mulai_bekerja' => 'date',
            'beasiswa' => 'array',
            'prestasi' => 'array',
        ];
    }

    /**
     * Record the new current class in the class history whenever it is set or changed.
     */
    protected static function booted(): void
    {
        static::saved(function (Siswa $siswa): void {
            if ($siswa->kelas_id !== null && ($siswa->wasRecentlyCreated || $siswa->wasChanged('kelas_id'))) {
                $siswa->catatKelasSaatIni();
            }

            if ($siswa->wasChanged('foto') && filled($fotoLama = $siswa->getOriginal('foto'))) {
                Storage::disk(static::diskFoto())->delete($fotoLama);
            }
        });

        static::forceDeleted(function (Siswa $siswa): void {
            if (filled($siswa->foto)) {
                Storage::disk(static::diskFoto())->delete($siswa->foto);
            }
        });
    }

    /**
     * Longest side of a stored pas foto, in pixels: plenty for a 3x4 cm print.
     */
    public const int SISI_FOTO = 800;

    /**
     * Pas foto are kept with the scanned diplomas on the archive disk (Cloudflare R2 in production).
     */
    public static function diskFoto(): string
    {
        return Ijazah::disk();
    }

    /**
     * Where a printout loads the pas foto from: the image itself for a PDF, which cannot fetch private files, or a
     * short-lived link for the browser. Null when there is no photo.
     */
    public function sumberFoto(bool $untukPdf): ?string
    {
        $disk = Storage::disk(static::diskFoto());

        if (blank($this->foto) || ! $disk->exists($this->foto)) {
            return null;
        }

        if ($untukPdf) {
            return 'data:'.($disk->mimeType($this->foto) ?: 'image/jpeg').';base64,'.base64_encode((string) $disk->get($this->foto));
        }

        return $disk->temporaryUrl($this->foto, now()->addMinutes(Ijazah::MASA_BERLAKU_TAUTAN));
    }

    /**
     * Write the current class onto the latest academic year of the class history: the active year, or a
     * later year the student was already promoted into.
     */
    public function catatKelasSaatIni(): void
    {
        $tahunAktif = TahunAjaran::query()->where('is_aktif', true)->first();

        $riwayatTerakhir = $this->riwayatKelas()
            ->join('tahun_ajarans', 'tahun_ajarans.id', '=', 'riwayat_kelas.tahun_ajaran_id')
            ->orderByDesc('tahun_ajarans.nama')
            ->select('riwayat_kelas.*', 'tahun_ajarans.nama as nama_tahun_ajaran')
            ->first();

        if ($riwayatTerakhir && ($tahunAktif === null || strcmp($riwayatTerakhir->getAttribute('nama_tahun_ajaran'), $tahunAktif->nama) >= 0)) {
            RiwayatKelas::query()->find($riwayatTerakhir->id)?->update(['kelas_id' => $this->kelas_id]);

            return;
        }

        if ($tahunAktif) {
            RiwayatKelas::query()->updateOrCreate(
                ['siswa_id' => $this->id, 'tahun_ajaran_id' => $tahunAktif->id],
                ['kelas_id' => $this->kelas_id],
            );
        }
    }

    /**
     * The class the student sat in during the given academic year, falling back to the current class.
     */
    public function kelasPadaTahunAjaran(?int $tahunAjaranId): ?int
    {
        if ($tahunAjaranId === null) {
            return $this->kelas_id;
        }

        return $this->riwayatKelas()->where('tahun_ajaran_id', $tahunAjaranId)->value('kelas_id') ?? $this->kelas_id;
    }

    /**
     * @param  Builder<Siswa>  $query
     */
    #[Scope]
    protected function aktif(Builder $query): void
    {
        $query->where('status', StatusSiswa::Aktif);
    }

    /**
     * Students who sat in the class during the academic year: from the class history, plus — for the active
     * year — active students currently in the class whose history has no row for that year yet.
     *
     * @param  Builder<Siswa>  $query
     */
    #[Scope]
    protected function anggotaKelas(Builder $query, int $kelasId, int $tahunAjaranId): void
    {
        $tahunAktif = TahunAjaran::query()->whereKey($tahunAjaranId)->where('is_aktif', true)->exists();

        $query->where(fn (Builder $anggota) => $anggota
            ->whereHas('riwayatKelas', fn (Builder $riwayat) => $riwayat->where('kelas_id', $kelasId)->where('tahun_ajaran_id', $tahunAjaranId))
            ->when($tahunAktif, fn (Builder $anggota) => $anggota->orWhere(fn (Builder $sekarang) => $sekarang
                ->where('status', StatusSiswa::Aktif)
                ->where('kelas_id', $kelasId)
                ->whereDoesntHave('riwayatKelas', fn (Builder $riwayat) => $riwayat->where('tahun_ajaran_id', $tahunAjaranId)))));
    }

    /**
     * Students recorded in the academic year's class history, plus — for the active year — active students whose
     * history has no row for it yet.
     *
     * @param  Builder<Siswa>  $query
     */
    #[Scope]
    protected function anggotaTahunAjaran(Builder $query, TahunAjaran $tahunAjaran): void
    {
        $query->where(fn (Builder $anggota) => $anggota
            ->whereHas('riwayatKelas', fn (Builder $riwayat) => $riwayat->where('tahun_ajaran_id', $tahunAjaran->id))
            ->when($tahunAjaran->is_aktif, fn (Builder $anggota) => $anggota->orWhere(fn (Builder $sekarang) => $sekarang
                ->where('status', StatusSiswa::Aktif)
                ->whereDoesntHave('riwayatKelas', fn (Builder $riwayat) => $riwayat->where('tahun_ajaran_id', $tahunAjaran->id)))));
    }

    /**
     * @return BelongsTo<Kelas, $this>
     */
    public function kelas(): BelongsTo
    {
        return $this->belongsTo(Kelas::class);
    }

    /**
     * @return HasMany<OrangTua, $this>
     */
    public function orangTua(): HasMany
    {
        return $this->hasMany(OrangTua::class);
    }

    /**
     * @return HasOne<OrangTua, $this>
     */
    public function ayah(): HasOne
    {
        return $this->hasOne(OrangTua::class)->where('jenis', JenisOrangTua::Ayah);
    }

    /**
     * @return HasOne<OrangTua, $this>
     */
    public function ibu(): HasOne
    {
        return $this->hasOne(OrangTua::class)->where('jenis', JenisOrangTua::Ibu);
    }

    /**
     * @return HasOne<OrangTua, $this>
     */
    public function wali(): HasOne
    {
        return $this->hasOne(OrangTua::class)->where('jenis', JenisOrangTua::Wali);
    }

    /**
     * @return HasMany<RiwayatKelas, $this>
     */
    public function riwayatKelas(): HasMany
    {
        return $this->hasMany(RiwayatKelas::class);
    }

    /**
     * @return HasMany<Rapor, $this>
     */
    public function rapor(): HasMany
    {
        return $this->hasMany(Rapor::class);
    }

    /**
     * @return HasMany<MutasiSiswa, $this>
     */
    public function mutasi(): HasMany
    {
        return $this->hasMany(MutasiSiswa::class);
    }

    /**
     * Label pilihan siswa untuk dropdown dan daftar: prioritaskan NISN, fallback ke NIS atau "-".
     */
    public function labelPilihan(): string
    {
        $identitas = filled($this->nisn)
            ? $this->nisn
            : (filled($this->nis) ? $this->nis : '-');

        return "{$identitas} - {$this->nama_lengkap}";
    }

    /**
     * Tentukan tahun masuk (angkatan) untuk prefix NIS (YY):
     * - Jika siswa pindahan dan punya tanggal_diterima → pakai tahun tanggal_diterima.
     * - Selain itu → hitung dari tahun awal Tahun Ajaran aktif dikurangi (tingkat - 7):
     *   Kelas VII → 2026, Kelas VIII → 2025, Kelas IX → 2024.
     */
    public function tahunAngkatanUntukNis(?int $tahunAjaranAwal = null): int
    {
        $adalahPindahan = filled($this->getAttribute('pindahan_dari'))
            || $this->mutasi()->where('jenis', JenisMutasi::Masuk)->exists();

        $tanggalDiterima = $this->getAttribute('tanggal_diterima');
        if ($adalahPindahan && $tanggalDiterima instanceof \DateTimeInterface) {
            return (int) $tanggalDiterima->format('Y');
        }

        $tahunDasar = $tahunAjaranAwal ?? static::tahunAwalAjaranAktif();
        $tingkat = (int) ($this->kelas->tingkat ?? $this->getAttribute('diterima_di_tingkat') ?? 7);
        $selisih = max(0, $tingkat - 7);

        return $tahunDasar - $selisih;
    }

    /**
     * Ambil tahun awal dari Tahun Ajaran aktif (misal "2026/2027" → 2026).
     */
    public static function tahunAwalAjaranAktif(): int
    {
        $namaTahun = (string) TahunAjaran::query()->where('is_aktif', true)->value('nama');
        if (preg_match('/(20\d{2})/', $namaTahun, $m)) {
            return (int) $m[1];
        }

        return (int) now()->format('Y');
    }

    /**
     * Buat nomor NIS berikutnya dengan format 2 digit tahun masuk + 4 digit urut (misal 260001, 260018).
     */
    public static function generateNisBerikutnya(?int $tahunMasuk = null): string
    {
        $tahun = $tahunMasuk ?? (int) now()->format('Y');
        $prefix = substr(str_pad((string) ($tahun % 100), 2, '0', STR_PAD_LEFT), -2);

        $maxUrut = 0;
        $existing = static::query()
            ->withTrashed()
            ->where('nis', 'like', "{$prefix}%")
            ->pluck('nis');

        foreach ($existing as $nis) {
            if (is_string($nis) && preg_match('/^'.preg_quote($prefix, '/').'(\d{4})$/', $nis, $m)) {
                $maxUrut = max($maxUrut, (int) $m[1]);
            }
        }

        $urut = $maxUrut + 1;
        do {
            $kandidat = $prefix.str_pad((string) $urut, 4, '0', STR_PAD_LEFT);
            $urut++;
        } while (static::query()->withTrashed()->where('nis', $kandidat)->exists());

        return $kandidat;
    }

    public function activityTitle(): ?string
    {
        return $this->labelPilihan();
    }
}
