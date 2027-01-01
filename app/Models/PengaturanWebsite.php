<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $nama
 * @property string|null $nama_singkat
 * @property string|null $jenjang
 * @property string|null $wilayah
 * @property string|null $slogan
 * @property string|null $npsn
 * @property string|null $akreditasi
 * @property string|null $tentang
 * @property string|null $visi
 * @property array<int, array{judul: string, isi: string}>|null $misi
 * @property string|null $alamat
 * @property string|null $telepon
 * @property string|null $whatsapp
 * @property string|null $email
 * @property string|null $peta
 * @property string|null $instagram
 * @property string|null $facebook
 * @property string|null $youtube
 * @property string|null $tiktok
 * @property array<string, mixed>|null $extra
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'nama',
    'nama_singkat',
    'jenjang',
    'wilayah',
    'slogan',
    'npsn',
    'akreditasi',
    'tentang',
    'visi',
    'misi',
    'alamat',
    'telepon',
    'whatsapp',
    'email',
    'peta',
    'instagram',
    'facebook',
    'youtube',
    'tiktok',
    'extra',
])]
class PengaturanWebsite extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'misi' => 'array',
            'extra' => 'array',
        ];
    }

    /**
     * @return list<array{judul: string, isi: string}>
     */
    public static function misiBawaan(): array
    {
        return [
            ['judul' => 'Penguatan Iman & Ibadah', 'isi' => 'Membiasakan sholat berjamaah, tadarus Al-Qur\'an, serta menanamkan akhlak mulia dalam keseharian siswa.'],
            ['judul' => 'Pembelajaran Aktif & Bermakna', 'isi' => 'Menyelenggarakan pembelajaran terstruktur berbasis kurikulum nasional dan kekhasan madrasah yang adaptif.'],
            ['judul' => 'Pengembangan Minat & Bakat', 'isi' => 'Mendorong prestasi akademik dan non-akademik melalui ekstrakurikuler wajib Pramuka dan pilihan unggulan.'],
            ['judul' => 'Tata Kelola Transparan', 'isi' => 'Membangun kemitraan erat antara madrasah, orang tua, dan masyarakat dengan layanan digital yang akuntabel.'],
        ];
    }

    public static function visiBawaan(): string
    {
        return 'Terwujudnya peserta didik yang beriman, bertakwa, berakhlakul karimah, cerdas, terampil, dan berwawasan lingkungan.';
    }

    /**
     * Gabungkan pengaturan database dengan bawaan config/sekolah.php.
     *
     * @return array<string, mixed>
     */
    public static function efektif(): array
    {
        $db = static::query()->first();
        /** @var array<string, mixed> $cfg */
        $cfg = config('sekolah', []);
        /** @var array<string, string|null> $sosialCfg */
        $sosialCfg = is_array($cfg['sosial'] ?? null) ? $cfg['sosial'] : [];

        $nama = $db?->nama ?: ($cfg['nama'] ?? 'MTs At-Taufiq Cisurupan');
        $jenjang = $db?->jenjang ?: ($cfg['jenjang'] ?? 'Madrasah Tsanawiyah');
        $wilayah = $db?->wilayah ?: ($cfg['wilayah'] ?? 'Cisurupan, Garut, Jawa Barat');

        return [
            'nama' => $nama,
            'nama_singkat' => $db?->nama_singkat ?: ($cfg['nama_singkat'] ?? 'At-Taufiq'),
            'jenjang' => $jenjang,
            'wilayah' => $wilayah,
            'slogan' => $db?->slogan ?: ($cfg['slogan'] ?? null),
            'npsn' => $db?->npsn ?: ($cfg['npsn'] ?? null),
            'akreditasi' => $db?->akreditasi ?: ($cfg['akreditasi'] ?? null),
            'tentang' => $db?->tentang ?: "{$nama} ({$jenjang}) memadukan penguatan akidah, literasi sains, dan pembinaan karakter siswa dengan pendampingan pendidik profesional di {$wilayah}.",
            'visi' => $db?->visi ?: static::visiBawaan(),
            'misi' => ($db !== null && is_array($db->misi) && $db->misi !== []) ? $db->misi : static::misiBawaan(),
            'alamat' => $db?->alamat ?: ($cfg['alamat'] ?? null),
            'telepon' => $db?->telepon ?: ($cfg['telepon'] ?? null),
            'whatsapp' => $db?->whatsapp ?: ($cfg['whatsapp'] ?? null),
            'email' => $db?->email ?: ($cfg['email'] ?? null),
            'peta' => $db?->peta ?: ($cfg['peta'] ?? null),
            'sosial' => [
                'Instagram' => $db?->instagram ?: ($sosialCfg['Instagram'] ?? null),
                'Facebook' => $db?->facebook ?: ($sosialCfg['Facebook'] ?? null),
                'YouTube' => $db?->youtube ?: ($sosialCfg['YouTube'] ?? null),
                'TikTok' => $db?->tiktok ?: ($sosialCfg['TikTok'] ?? null),
            ],
            'extra' => $db->extra ?? [],
        ];
    }
}
