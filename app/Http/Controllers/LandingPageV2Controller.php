<?php

namespace App\Http\Controllers;

use App\Enums\StatusSiswa;
use App\Models\BukuPerpustakaan;
use App\Models\Ekstrakurikuler;
use App\Models\GaleriKegiatan;
use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\PembagianMengajar;
use App\Models\PengaturanWebsite;
use App\Models\PrestasiSiswa;
use App\Models\Siswa;
use App\Models\StrukturOrganigram;
use App\Models\TahunAjaran;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class LandingPageV2Controller extends Controller
{
    public function __invoke(): View
    {
        $tahunAktif = TahunAjaran::query()->where('is_aktif', true)->first();

        $gtkAktif = Gtk::query()
            ->aktif()
            ->with([
                'user.roles',
                'kelasPerwalian' => fn ($q) => $q->aktif()->orderBy('tingkat')->orderBy('nama'),
                'ekstrakurikulerBinaan' => fn ($q) => $q->aktif()->orderBy('nama'),
            ])
            ->orderBy('nomor_kode')
            ->orderBy('nama')
            ->get();

        $pembagian = $tahunAktif !== null
            ? PembagianMengajar::query()
                ->where('tahun_ajaran_id', $tahunAktif->id)
                ->with(['mataPelajaran:id,nama,kelompok,urutan', 'kelas:id,nama'])
                ->get()
                ->groupBy('gtk_id')
            : collect();

        $guruList = $gtkAktif
            ->filter(fn (Gtk $g): bool => $g->jenis_gtk->value === 'guru' || $pembagian->has($g->id))
            ->map(function (Gtk $g): array {
                $bagianNama = preg_split('/\s+/', trim($g->nama)) ?: [];
                $inisial = collect($bagianNama)
                    ->filter(fn (string $part): bool => $part !== '' && ! str_contains($part, '.'))
                    ->take(2)
                    ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                    ->implode('');

                return [
                    'nama' => $g->nama,
                    'inisial' => $inisial !== '' ? $inisial : mb_strtoupper(mb_substr(trim($g->nama), 0, 2)),
                    'foto' => $g->fotoUrl(),
                    'pendidikan' => $g->pendidikan_terakhir,
                    'prodi' => $g->program_studi,
                    'sertifikasi' => $g->is_sertifikasi,
                    'wali_kelas' => $g->kelasPerwalian->pluck('nama')->all(),
                ];
            })
            ->values()
            ->all();

        $organigram = $this->susunOrganigram($gtkAktif, $tahunAktif);

        $prestasi = PrestasiSiswa::query()
            ->with('siswa:id,nama_lengkap')
            ->orderByDesc('tanggal')
            ->limit(6)
            ->get()
            ->map(fn (PrestasiSiswa $p): array => [
                'judul' => $p->nama_prestasi,
                'tingkat' => ucfirst($p->tingkat),
                'peringkat' => $p->peringkat,
                'penyelenggara' => $p->penyelenggara,
                'siswa' => $p->siswa->nama_lengkap,
                'tahun' => $p->tanggal->format('Y'),
            ])
            ->all();

        $galeri = GaleriKegiatan::query()
            ->publik()
            ->orderByDesc('tanggal_kegiatan')
            ->orderByDesc('id')
            ->limit(4)
            ->get()
            ->map(function (GaleriKegiatan $item): ?array {
                $mediaPertama = collect($item->mediaUntukTampil())
                    ->first(fn (array $m): bool => ! $m['video'] && filled($m['url']));
                if ($mediaPertama === null) {
                    return null;
                }

                return [
                    'judul' => $item->judul,
                    'tanggal' => $item->tanggal_kegiatan?->translatedFormat('d M Y') ?? $item->created_at?->translatedFormat('d M Y') ?? '',
                    'url' => $mediaPertama['url'],
                ];
            })
            ->filter()
            ->values();

        $ekstrakurikuler = Ekstrakurikuler::query()
            ->aktif()
            ->with('pembina:id,nama')
            ->orderByDesc('is_wajib')
            ->orderBy('nama')
            ->get()
            ->map(fn (Ekstrakurikuler $e): array => [
                'nama' => $e->nama,
                'wajib' => $e->is_wajib,
                'pembina' => $e->pembina?->nama,
            ])
            ->all();

        $jumlahGuru = $gtkAktif->count();
        $jumlahSertifikasi = $gtkAktif->where('is_sertifikasi', true)->count();

        return view('landing-v2', [
            'sekolah' => PengaturanWebsite::efektif(),
            'tahunAktif' => $tahunAktif,
            'spmb' => TahunAjaran::pendaftaranPpdbDibuka(),
            'organigram' => $organigram,
            'guruList' => $guruList,
            'mataPelajaran' => MataPelajaran::query()->aktifBerurutan()->pluck('nama')->all(),
            'ekstrakurikuler' => $ekstrakurikuler,
            'prestasi' => $prestasi,
            'galeri' => $galeri,
            'statistik' => [
                'siswa' => Siswa::query()->where('status', StatusSiswa::Aktif)->count(),
                'gtk' => $jumlahGuru,
                'sertifikasi_persen' => $jumlahGuru > 0 ? (int) round(($jumlahSertifikasi / $jumlahGuru) * 100) : 0,
                'kelas' => Kelas::query()->aktif()->count(),
                'mapel' => MataPelajaran::query()->aktifBerurutan()->count(),
                'buku' => BukuPerpustakaan::query()->aktif()->count(),
            ],
        ]);
    }

    /**
     * @param  Collection<int, Gtk>  $gtkAktif
     * @return array{
     *     kepala: array{nama: string, keterangan: string},
     *     struktural: list<array{jabatan: string, nama: string}>,
     *     koordinator: list<array{jabatan: string, nama: string}>,
     *     wali_kelas: list<array{kelas: string, nama: string}>,
     *     pembina: list<array{ekskul: string, nama: string}>,
     * }
     */
    protected function susunOrganigram(Collection $gtkAktif, ?TahunAjaran $tahunAktif): array
    {
        $manual = StrukturOrganigram::query()
            ->where('is_aktif', true)
            ->with('gtk:id,nama,nip')
            ->orderBy('tingkat')
            ->orderBy('urutan')
            ->get();

        $cariByRole = function (string $roleName) use ($gtkAktif): ?Gtk {
            return $gtkAktif->first(function (Gtk $g) use ($roleName): bool {
                $user = $g->user;

                return $user !== null && $user->roles->contains('name', $roleName);
            });
        };

        $kepalaManual = $manual->firstWhere('tingkat', 1);
        if ($kepalaManual !== null) {
            $namaKepala = $kepalaManual->namaTampil();
            $nipKepala = $kepalaManual->keterangan ?: ($kepalaManual->gtk?->nip ? "NIP. {$kepalaManual->gtk->nip}" : 'Pimpinan Madrasah');
        } else {
            $kepalaGtk = $cariByRole('kepala_madrasah');
            $namaKepala = $tahunAktif?->kepala_madrasah ?: ($kepalaGtk->nama ?? 'Kepala Madrasah');
            $nipRaw = $tahunAktif?->nip_kepala_madrasah ?: $kepalaGtk?->nip;
            $nipKepala = $nipRaw ? "NIP. {$nipRaw}" : 'Pimpinan Madrasah';
        }

        $strukturalManual = $manual->where('tingkat', 2);
        if ($strukturalManual->isNotEmpty()) {
            $struktural = $strukturalManual
                ->map(fn (StrukturOrganigram $s): array => [
                    'jabatan' => $s->jabatan,
                    'nama' => $s->namaTampil(),
                ])
                ->values()
                ->all();
        } else {
            $jabatanStruktural = [
                'wk_kurikulum' => 'Wakil Bidang Kurikulum',
                'wk_kesiswaan' => 'Wakil Bidang Kesiswaan',
                'tata_usaha' => 'Kepala Tata Usaha',
                'bendahara' => 'Bendahara Madrasah',
                'tim_akreditasi' => 'Koordinator Akreditasi',
                'operator' => 'Operator Madrasah',
            ];

            $struktural = [];
            foreach ($jabatanStruktural as $roleKey => $label) {
                $pemegang = $cariByRole($roleKey);
                if ($pemegang !== null) {
                    $struktural[] = [
                        'jabatan' => $label,
                        'nama' => $pemegang->nama,
                    ];
                }
            }
        }

        $koordinator = $manual->where('tingkat', 3)
            ->map(fn (StrukturOrganigram $s): array => [
                'jabatan' => $s->jabatan,
                'nama' => $s->namaTampil(),
            ])
            ->values()
            ->all();

        $waliKelas = Kelas::query()
            ->aktif()
            ->with('waliKelas:id,nama')
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get()
            ->filter(fn (Kelas $k): bool => $k->waliKelas !== null)
            ->map(fn (Kelas $k): array => [
                'kelas' => $k->nama,
                'nama' => $k->waliKelas->nama,
            ])
            ->values()
            ->all();

        $pembina = Ekstrakurikuler::query()
            ->aktif()
            ->with('pembina:id,nama')
            ->orderBy('nama')
            ->get()
            ->filter(fn (Ekstrakurikuler $e): bool => $e->pembina !== null)
            ->map(fn (Ekstrakurikuler $e): array => [
                'ekskul' => $e->nama,
                'nama' => $e->pembina->nama,
            ])
            ->values()
            ->all();

        return [
            'kepala' => [
                'nama' => $namaKepala,
                'keterangan' => $nipKepala,
            ],
            'struktural' => array_values($struktural),
            'koordinator' => array_values($koordinator),
            'wali_kelas' => array_values($waliKelas),
            'pembina' => array_values($pembina),
        ];
    }
}
