<?php

namespace App\Models;

use App\Enums\Semester;
use App\Models\Concerns\CatatAktivitas;
use BokshornIt\FilamentActivityTimeline\Contracts\ProvidesActivityTitle;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An exam period / activity (e.g., PAS Ganjil 2026/2027) for generating bulk exam cards and room seating maps.
 *
 * @property int $id
 * @property string $nama
 * @property int $tahun_ajaran_id
 * @property Semester $semester
 * @property Carbon|null $tanggal_mulai
 * @property Carbon|null $tanggal_selesai
 * @property string|null $prefix_nomor_peserta
 * @property int|null $penanda_tangan_id
 * @property int|null $ketua_panitia_id
 * @property int|null $kop_surat_id
 * @property string|null $catatan_kartu
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read TahunAjaran $tahunAjaran
 * @property-read PenandaTangan|null $penandaTangan
 * @property-read Gtk|null $ketuaPanitia
 * @property-read KopSurat|null $kopSurat
 * @property-read Collection<int, RuangUjian> $ruang
 * @property-read Collection<int, PenempatanUjian> $penempatan
 */
#[Fillable([
    'nama',
    'tahun_ajaran_id',
    'semester',
    'tanggal_mulai',
    'tanggal_selesai',
    'prefix_nomor_peserta',
    'penanda_tangan_id',
    'ketua_panitia_id',
    'kop_surat_id',
    'catatan_kartu',
    'program_kerja',
    'tata_tertib_peserta',
    'tata_tertib_pengawas',
    'evaluasi_pelaksanaan',
    'user_id',
])]
class KegiatanUjian extends Model implements ProvidesActivityTitle
{
    use CatatAktivitas;

    protected function casts(): array
    {
        return [
            'semester' => Semester::class,
            'tanggal_mulai' => 'date',
            'tanggal_selesai' => 'date',
        ];
    }

    /**
     * @return BelongsTo<TahunAjaran, $this>
     */
    public function tahunAjaran(): BelongsTo
    {
        return $this->belongsTo(TahunAjaran::class);
    }

    /**
     * @return BelongsTo<PenandaTangan, $this>
     */
    public function penandaTangan(): BelongsTo
    {
        return $this->belongsTo(PenandaTangan::class);
    }

    /**
     * @return BelongsTo<Gtk, $this>
     */
    public function ketuaPanitia(): BelongsTo
    {
        return $this->belongsTo(Gtk::class, 'ketua_panitia_id');
    }

    /**
     * @return BelongsTo<KopSurat, $this>
     */
    public function kopSurat(): BelongsTo
    {
        return $this->belongsTo(KopSurat::class);
    }

    /**
     * @return HasMany<RuangUjian, $this>
     */
    public function ruang(): HasMany
    {
        return $this->hasMany(RuangUjian::class)->orderBy('urutan')->orderBy('id');
    }

    /**
     * @return HasMany<PenempatanUjian, $this>
     */
    public function penempatan(): HasMany
    {
        return $this->hasMany(PenempatanUjian::class);
    }

    /**
     * @return HasMany<PanitiaUjian, $this>
     */
    public function panitia(): HasMany
    {
        return $this->hasMany(PanitiaUjian::class)->orderBy('urutan')->orderBy('id');
    }

    /**
     * @return HasMany<JadwalUjian, $this>
     */
    public function jadwalUjian(): HasMany
    {
        return $this->hasMany(JadwalUjian::class)->orderBy('tanggal')->orderBy('jam_mulai')->orderBy('urutan');
    }

    /**
     * @return HasMany<BukuTamuUjian, $this>
     */
    public function bukuTamu(): HasMany
    {
        return $this->hasMany(BukuTamuUjian::class)->orderBy('tanggal')->orderBy('id');
    }

    /**
     * @return HasMany<Ujian, $this>
     */
    public function ujian(): HasMany
    {
        return $this->hasMany(Ujian::class);
    }

    public static function tataTertibPesertaBawaan(): string
    {
        return implode("\n", [
            '1. Peserta wajib hadir di ruang ujian paling lambat 15 menit sebelum ujian dimulai.',
            '2. Peserta wajib mengenakan seragam madrasah yang rapi dan membawa kartu peserta ujian.',
            '3. Tas, buku, catatan, serta alat komunikasi (HP/smartwatch) wajib dikumpulkan di bagian depan ruang ujian.',
            '4. Peserta menempati kursi sesuai nomor peserta dan denah tempat duduk yang telah ditetapkan.',
            '5. Peserta dilarang bekerja sama, menyontek, atau mengganggu ketertiban selama ujian berlangsung.',
            '6. Peserta yang memerlukan penjelasan teknis dapat mengangkat tangan dan bertanya kepada pengawas ruang.',
            '7. Peserta baru diperbolehkan meninggalkan ruang setelah waktu ujian berakhir atau atas izin pengawas.',
        ]);
    }

    public static function tataTertibPengawasBawaan(): string
    {
        return implode("\n", [
            '1. Pengawas hadir di ruang panitia 20 menit sebelum ujian dimulai untuk mengambil naskah soal dan lembar jawaban.',
            '2. Pengawas memeriksa kesiapan ruang, kebersihan, serta kesesuaian tempat duduk peserta dengan denah.',
            '3. Pengawas membacakan tata tertib peserta dan memastikan keutuhan sampul soal sebelum dibagikan.',
            '4. Pengawas mengedarkan daftar hadir peserta dan memeriksa kesesuaian kartu peserta ujian.',
            '5. Pengawas menjaga ketertiban, kejujuran, dan kelancaran pelaksanaan ujian di ruang masing-masing.',
            '6. Pengawas mengisi dan menandatangani Berita Acara Pelaksanaan Ujian setelah waktu ujian berakhir.',
            '7. Pengawas menyerahkan kembali lembar jawaban, daftar hadir, dan berita acara kepada panitia ujian.',
        ]);
    }

    public function activityTitle(): ?string
    {
        return $this->nama;
    }
}
