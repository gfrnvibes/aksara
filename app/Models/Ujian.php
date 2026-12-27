<?php

namespace App\Models;

use App\Enums\Semester;
use App\Models\Concerns\CatatAktivitas;
use BokshornIt\FilamentActivityTimeline\Contracts\ProvidesActivityTitle;
use Database\Factories\UjianFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A paper exam put together from the question bank, printed in one or more packets (A, B, …) whose questions
 * and choices come in a different order.
 *
 * @property int $id
 * @property string $nama
 * @property string $sumber_soal 'bank_soal' | 'mgmp'
 * @property string $kategori 'resmi' | 'harian'
 * @property int $tahun_ajaran_id
 * @property int|null $kegiatan_ujian_id
 * @property Semester $semester
 * @property int $mata_pelajaran_id
 * @property int $tingkat
 * @property Carbon|null $tanggal
 * @property int $durasi_menit
 * @property int $jumlah_paket
 * @property int $kkm
 * @property string|null $petunjuk
 * @property list<array{nomor: int, jenis: string, bobot?: int, jumlah_opsi?: int, jumlah_pernyataan?: int}>|null $struktur_soal
 * @property string|null $naskah_path
 * @property array<string|int, mixed>|null $kunci_jawaban
 * @property string $status_kunci 'belum' | 'draf_ai' | 'terverifikasi'
 * @property int|null $user_id The author.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TahunAjaran $tahunAjaran
 * @property-read KegiatanUjian|null $kegiatanUjian
 * @property-read MataPelajaran $mataPelajaran
 * @property-read Collection<int, ButirUjian> $butir
 * @property-read Collection<int, PesertaUjian> $peserta
 */
#[Fillable([
    'nama', 'sumber_soal', 'kategori', 'tahun_ajaran_id', 'kegiatan_ujian_id', 'semester', 'mata_pelajaran_id',
    'tingkat', 'tanggal', 'durasi_menit', 'jumlah_paket', 'kkm', 'petunjuk',
    'struktur_soal', 'naskah_path', 'kunci_jawaban', 'status_kunci', 'user_id',
])]
class Ujian extends Model implements ProvidesActivityTitle
{
    use CatatAktivitas;

    /** @use HasFactory<UjianFactory> */
    use HasFactory;

    public const int PAKET_MAKS = 4;

    public const string SUMBER_BANK_SOAL = 'bank_soal';

    public const string SUMBER_MGMP = 'mgmp';

    public const string KATEGORI_RESMI = 'resmi';

    public const string KATEGORI_HARIAN = 'harian';

    /**
     * @return array<string, string>
     */
    public static function opsiKategori(): array
    {
        return [
            static::KATEGORI_RESMI => 'Ujian Resmi',
            static::KATEGORI_HARIAN => 'Tugas / Ulangan Harian',
        ];
    }

    public function isResmi(): bool
    {
        return ($this->kategori ?? static::KATEGORI_RESMI) === static::KATEGORI_RESMI;
    }

    public const string KUNCI_BELUM = 'belum';

    public const string KUNCI_DRAF_AI = 'draf_ai';

    public const string KUNCI_TERVERIFIKASI = 'terverifikasi';

    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'tingkat' => 'integer',
            'tanggal' => 'date',
            'durasi_menit' => 'integer',
            'jumlah_paket' => 'integer',
            'kkm' => 'integer',
            'struktur_soal' => 'array',
            'kunci_jawaban' => 'array',
        ];
    }

    public function isMgmp(): bool
    {
        return $this->sumber_soal === static::SUMBER_MGMP;
    }

    public function totalBobotMgmp(): int
    {
        return (int) collect($this->struktur_soal ?? [])->sum(fn (array $item): int => max(1, (int) ($item['bobot'] ?? 1)));
    }

    /**
     * @return BelongsTo<KegiatanUjian, $this>
     */
    public function kegiatanUjian(): BelongsTo
    {
        return $this->belongsTo(KegiatanUjian::class);
    }

    /**
     * @return list<string> "A", "B", …
     */
    public function daftarPaket(): array
    {
        return array_slice(range('A', 'Z'), 0, max(1, min(static::PAKET_MAKS, $this->jumlah_paket)));
    }

    /**
     * @return BelongsTo<TahunAjaran, $this>
     */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    /**
     * @return BelongsTo<MataPelajaran, $this>
     */
    public function mataPelajaran(): BelongsTo
    {
        return $this->belongsTo(MataPelajaran::class);
    }

    /**
     * @return HasMany<ButirUjian, $this>
     */
    public function butir(): HasMany
    {
        return $this->hasMany(ButirUjian::class)->orderBy('urutan');
    }

    /**
     * @return HasMany<PesertaUjian, $this>
     */
    public function peserta(): HasMany
    {
        return $this->hasMany(PesertaUjian::class);
    }

    public function activityTitle(): ?string
    {
        return $this->nama;
    }
}
