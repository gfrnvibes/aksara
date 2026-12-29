<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\JenisPenilaian;
use App\Enums\Kurikulum;
use App\Enums\Semester;
use App\Http\Controllers\Controller;
use App\Models\AnggotaOrganisasi;
use App\Models\KegiatanIbadahSiswa;
use App\Models\MataPelajaran;
use App\Models\NilaiEkstrakurikuler;
use App\Models\NilaiRapor;
use App\Models\NotifikasiSiswa;
use App\Models\PelanggaranSiswa;
use App\Models\PenilaianMapel;
use App\Models\PresensiIbadahSiswa;
use App\Models\PresensiSiswa;
use App\Models\PrestasiSiswa;
use App\Models\Rapor;
use App\Models\Siswa;
use App\Models\TabunganSiswa;
use App\Models\TagihanSiswa;
use App\Models\TahunAjaran;
use App\Models\User;
use App\Services\Kurikulum\KalkulatorNilaiMerdeka;
use App\Services\Leger\SusunLeger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiswaPortalController extends Controller
{
    public function beranda(Request $request, SusunLeger $susunLeger): JsonResponse
    {
        $siswa = $this->siswaAktif($request);
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();
        $semester = Semester::berdasarkanTanggal(now('Asia/Jakarta'));

        $presensiBulanIni = PresensiSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->whereBetween('tanggal', [now('Asia/Jakarta')->startOfMonth()->toDateString(), now('Asia/Jakarta')->toDateString()])
            ->get();

        $rekapPresensi = ['hadir' => 0, 'sakit' => 0, 'izin' => 0, 'alpa' => 0];
        foreach ($presensiBulanIni as $row) {
            if (array_key_exists($row->status, $rekapPresensi)) {
                $rekapPresensi[$row->status]++;
            }
        }

        $tagihanList = TagihanSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->whereNull('dibatalkan_at')
            ->with(['pembayaran' => fn ($q) => $q->whereNull('dibatalkan_at')])
            ->get();

        $totalSisaTagihan = 0;
        foreach ($tagihanList as $tagihan) {
            $totalSisaTagihan += $tagihan->sisa();
        }

        $peringkat = null;
        $rataRata = null;
        if ($tahun !== null && $siswa->kelas !== null) {
            $leger = $susunLeger->untuk($siswa->kelas, $tahun, $semester);
            foreach ($leger->baris as $row) {
                if ($row['siswa']->id === $siswa->id) {
                    $peringkat = $row['peringkat'];
                    $rataRata = $row['rata_rata'];
                    break;
                }
            }
        }

        return response()->json([
            'siswa' => [
                'id' => $siswa->id,
                'nis' => $siswa->nis,
                'nisn' => $siswa->nisn,
                'nama' => $siswa->nama_lengkap,
                'kelas' => $siswa->kelas?->nama,
                'wali_kelas' => $siswa->kelas?->wali_kelas,
            ],
            'tahun_ajaran' => $tahun?->nama,
            'semester' => $semester->getLabel(),
            'ringkasan' => [
                'presensi_bulan_ini' => $rekapPresensi,
                'rata_rata' => $rataRata,
                'peringkat' => $peringkat,
                'total_tagihan_sisa' => $totalSisaTagihan,
                'saldo_tabungan' => TabunganSiswa::saldoUntuk($siswa->id),
                'poin_pelanggaran' => (int) PelanggaranSiswa::query()->where('siswa_id', $siswa->id)->sum('poin'),
                'jumlah_prestasi' => PrestasiSiswa::query()->where('siswa_id', $siswa->id)->count(),
            ],
        ]);
    }

    public function presensi(Request $request): JsonResponse
    {
        $siswa = $this->siswaAktif($request);
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();
        $semester = Semester::berdasarkanTanggal(now('Asia/Jakarta'));

        $rows = PresensiSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
            ->orderByDesc('tanggal')
            ->limit(60)
            ->get();

        $rekap = ['hadir' => 0, 'sakit' => 0, 'izin' => 0, 'alpa' => 0];
        $riwayat = [];
        foreach ($rows as $row) {
            if (array_key_exists($row->status, $rekap)) {
                $rekap[$row->status]++;
            }
            $riwayat[] = [
                'id' => $row->id,
                'tanggal' => $row->tanggal->format('Y-m-d'),
                'status' => $row->status,
                'status_label' => PresensiSiswa::STATUS[$row->status] ?? ucfirst($row->status),
                'jam_masuk' => $row->jam_masuk,
                'jam_pulang' => $row->jam_pulang,
                'terlambat_menit' => $row->terlambat_menit,
                'catatan' => $row->catatan,
            ];
        }

        $ibadahIndividu = PresensiIbadahSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->map(fn (PresensiIbadahSiswa $item): array => [
                'id' => $item->id,
                'tanggal' => $item->tanggal->format('Y-m-d'),
                'jenis' => $item->jenis,
                'jenis_label' => KegiatanIbadahSiswa::JENIS[$item->jenis] ?? ucfirst(str_replace('_', ' ', $item->jenis)),
                'status' => $item->status,
                'status_label' => PresensiIbadahSiswa::STATUS[$item->status] ?? ucfirst($item->status),
                'waktu_tap' => $item->waktu_tap,
                'catatan' => $item->catatan,
                'jumlah_siswa' => 1,
                'jumlah_ikut' => $item->status === 'hadir' ? 1 : 0,
                'alasan_ketidakikutsertaan' => $item->catatan,
            ])
            ->values()
            ->all();

        $ibadah = $ibadahIndividu !== []
            ? $ibadahIndividu
            : ($siswa->kelas_id !== null
                ? KegiatanIbadahSiswa::query()
                    ->where('kelas_id', $siswa->kelas_id)
                    ->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
                    ->orderByDesc('tanggal')
                    ->orderByDesc('id')
                    ->limit(60)
                    ->get()
                    ->map(fn (KegiatanIbadahSiswa $item): array => [
                        'id' => $item->id,
                        'tanggal' => $item->tanggal->format('Y-m-d'),
                        'jenis' => $item->jenis,
                        'jenis_label' => KegiatanIbadahSiswa::JENIS[$item->jenis] ?? $item->jenis,
                        'jumlah_siswa' => $item->jumlah_siswa,
                        'jumlah_ikut' => $item->jumlah_ikut,
                        'alasan_ketidakikutsertaan' => $item->alasan_ketidakikutsertaan,
                    ])
                    ->values()
                    ->all()
                : []);

        return response()->json([
            'semester' => $semester->getLabel(),
            'rekap' => $rekap,
            'riwayat' => $riwayat,
            'ibadah' => $ibadah,
        ]);
    }

    public function nilai(Request $request, SusunLeger $susunLeger, KalkulatorNilaiMerdeka $kalkulator): JsonResponse
    {
        $siswa = $this->siswaAktif($request);
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();
        $semesterVal = (int) ($request->query('semester') ?: Semester::berdasarkanTanggal(now('Asia/Jakarta'))->value);
        $semester = Semester::tryFrom($semesterVal) ?? Semester::berdasarkanTanggal(now('Asia/Jakarta'));

        $pakaiSumatifSas = $tahun !== null && $tahun->kurikulum !== Kurikulum::K13;
        $labelSas = $semester === Semester::Genap ? 'SAT' : 'SAS';
        $bobotSumatif = $tahun->bobot_sumatif ?? 50;
        $bobotSas = $tahun->bobot_sas ?? 50;

        $rapor = $tahun === null ? null : Rapor::query()
            ->where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahun->id)
            ->where('semester', $semester)
            ->with(['nilaiRapor.mataPelajaran'])
            ->first();

        $peringkat = null;
        $jumlah = 0;
        $rataRata = null;
        $jumlahSiswaKelas = 0;

        if ($tahun !== null && $siswa->kelas !== null) {
            $leger = $susunLeger->untuk($siswa->kelas, $tahun, $semester);
            $jumlahSiswaKelas = count($leger->baris);
            foreach ($leger->baris as $row) {
                if ($row['siswa']->id === $siswa->id) {
                    $peringkat = $row['peringkat'];
                    $jumlah = $row['jumlah'];
                    $rataRata = $row['rata_rata'];
                    break;
                }
            }
        }

        $kelasId = $rapor->kelas_id ?? ($tahun !== null ? $siswa->kelasPadaTahunAjaran($tahun->id) : null) ?? $siswa->kelas_id;

        $penilaianPerMapel = collect();
        if ($tahun !== null && $kelasId !== null) {
            $penilaianPerMapel = PenilaianMapel::query()
                ->where('tahun_ajaran_id', $tahun->id)
                ->where('semester', $semester)
                ->where('kelas_id', $kelasId)
                ->with([
                    'mataPelajaran',
                    'detailNilai' => fn ($q) => $q->where('siswa_id', $siswa->id),
                ])
                ->orderBy('nomor')
                ->get()
                ->groupBy('mata_pelajaran_id');
        }

        $nilaiRaporPerMapel = $rapor !== null
            ? $rapor->nilaiRapor->keyBy('mata_pelajaran_id')
            : collect();

        $mapelIds = $nilaiRaporPerMapel->keys()
            ->merge($penilaianPerMapel->keys())
            ->unique()
            ->values();

        $mapelModels = $mapelIds->isEmpty()
            ? collect()
            : MataPelajaran::query()->whereIn('id', $mapelIds)->orderBy('urutan')->orderBy('nama')->get();

        $mapel = [];
        foreach ($mapelModels as $mp) {
            /** @var NilaiRapor|null $n */
            $n = $nilaiRaporPerMapel->get($mp->id);
            $penilaianList = $penilaianPerMapel->get($mp->id, collect());

            $sumatifItems = [];
            $sumatifValues = [];
            $nilaiSas = null;
            $sasMateri = null;

            foreach ($penilaianList as $penilaian) {
                $detail = $penilaian->detailNilai->first();
                $skor = $detail?->nilai;

                if ($penilaian->jenis === JenisPenilaian::Sumatif) {
                    $sumatifItems[] = [
                        'nomor' => $penilaian->nomor,
                        'label' => 'S'.$penilaian->nomor,
                        'materi' => $penilaian->materi,
                        'kktp' => $penilaian->kktp,
                        'nilai' => $skor,
                    ];
                    if ($skor !== null) {
                        $sumatifValues[] = $skor;
                    }
                } elseif ($penilaian->jenis === JenisPenilaian::Sas && $penilaian->nomor === 1) {
                    $nilaiSas = $skor;
                    $sasMateri = $penilaian->materi;
                }
            }

            $rataSumatif = $sumatifValues !== []
                ? round(array_sum($sumatifValues) / count($sumatifValues), 2)
                : null;

            $nilaiAkhir = $n->nilai_akhir
                ?? $kalkulator->hitungNilaiAkhir($rataSumatif, $nilaiSas, $bobotSumatif, $bobotSas);

            $mapel[] = [
                'id' => $n->id ?? (1_000_000 + $mp->id),
                'mata_pelajaran_id' => $mp->id,
                'mapel' => $mp->nama,
                'kkm' => $n->kkm ?? $mp->kkm,
                'nilai_pengetahuan' => $n?->nilai_pengetahuan,
                'nilai_keterampilan' => $n?->nilai_keterampilan,
                'rata_sumatif' => $rataSumatif,
                'nilai_sas' => $nilaiSas,
                'sas_materi' => $sasMateri,
                'sumatif' => $sumatifItems,
                'nilai_akhir' => $nilaiAkhir,
                'sikap' => $n?->sikap,
                'capaian_kompetensi' => $n?->capaian_kompetensi,
            ];
        }

        return response()->json([
            'semester_aktif' => $semester->value,
            'semester_opsi' => collect(Semester::cases())->mapWithKeys(fn (Semester $s): array => [$s->value => $s->getLabel()])->all(),
            'pakai_sumatif_sas' => $pakaiSumatifSas,
            'label_sas' => $labelSas,
            'bobot_sumatif' => $bobotSumatif,
            'bobot_sas' => $bobotSas,
            'peringkat' => $peringkat,
            'jumlah_siswa_kelas' => $jumlahSiswaKelas,
            'jumlah' => $jumlah,
            'rata_rata' => $rataRata,
            'catatan_wali_kelas' => $rapor?->catatan,
            'catatan_orang_tua' => $rapor?->catatan_orang_tua,
            'keputusan' => $rapor?->keputusan?->getLabel(),
            'mapel' => $mapel,
        ]);
    }

    public function simpanCatatanOrangTua(Request $request): JsonResponse
    {
        $siswa = $this->siswaAktif($request);
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();
        abort_if($tahun === null, 422, 'Tahun ajaran aktif belum tersedia.');

        $data = $request->validate([
            'semester' => ['nullable', 'integer'],
            'catatan_orang_tua' => ['nullable', 'string', 'max:2000'],
        ]);

        $semesterVal = (int) ($data['semester'] ?? Semester::berdasarkanTanggal(now('Asia/Jakarta'))->value);
        $semester = Semester::tryFrom($semesterVal) ?? Semester::berdasarkanTanggal(now('Asia/Jakarta'));

        $kelasId = $siswa->kelasPadaTahunAjaran($tahun->id);
        abort_if($kelasId === null, 422, 'Siswa belum terdaftar pada kelas di tahun ajaran aktif.');

        $rapor = Rapor::query()->firstOrCreate(
            [
                'siswa_id' => $siswa->id,
                'tahun_ajaran_id' => $tahun->id,
                'semester' => $semester,
            ],
            [
                'kelas_id' => $kelasId,
            ],
        );

        $catatan = trim((string) ($data['catatan_orang_tua'] ?? ''));
        $rapor->update([
            'catatan_orang_tua' => $catatan === '' ? null : $catatan,
        ]);

        return response()->json([
            'message' => 'Catatan orang tua tersimpan.',
            'catatan_orang_tua' => $rapor->catatan_orang_tua,
        ]);
    }

    public function ekstrakurikuler(Request $request): JsonResponse
    {
        $siswa = $this->siswaAktif($request);
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();
        $semester = Semester::berdasarkanTanggal(now('Asia/Jakarta'));

        $anggotaRows = AnggotaOrganisasi::query()
            ->with(['ekstrakurikuler.pembina'])
            ->where('siswa_id', $siswa->id)
            ->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
            ->get();

        $rapor = $tahun === null ? null : Rapor::query()
            ->where('siswa_id', $siswa->id)
            ->where('tahun_ajaran_id', $tahun->id)
            ->where('semester', $semester)
            ->first();

        $nilaiEkskul = $rapor === null
            ? collect()
            : NilaiEkstrakurikuler::query()->where('rapor_id', $rapor->id)->get()->keyBy('ekstrakurikuler_id');

        $items = [];
        foreach ($anggotaRows as $row) {
            $nilai = $nilaiEkskul->get($row->ekstrakurikuler_id);
            $items[] = [
                'id' => $row->id,
                'nama' => $row->ekstrakurikuler->nama,
                'pembina' => $row->ekstrakurikuler->pembina?->nama,
                'jabatan' => $row->jabatan,
                'nilai' => $nilai?->nilai,
                'keterangan' => ($nilai !== null ? $nilai->keterangan : null) ?? $row->catatan,
            ];
        }

        return response()->json(['ekskul' => $items]);
    }

    public function catatan(Request $request): JsonResponse
    {
        $siswa = $this->siswaAktif($request);

        $pelanggaranRows = PelanggaranSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->orderByDesc('tanggal')
            ->get();

        $pelanggaran = [];
        $totalPoin = 0;
        foreach ($pelanggaranRows as $p) {
            $totalPoin += $p->poin;
            $pelanggaran[] = [
                'id' => $p->id,
                'tanggal' => $p->tanggal->format('Y-m-d'),
                'kategori' => $p->kategori,
                'pelanggaran' => $p->pelanggaran,
                'poin' => $p->poin,
                'tindak_lanjut' => $p->tindak_lanjut,
                'status' => $p->status,
            ];
        }

        $prestasiRows = PrestasiSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->orderByDesc('tanggal')
            ->get();

        $prestasi = [];
        foreach ($prestasiRows as $pr) {
            $prestasi[] = [
                'id' => $pr->id,
                'tanggal' => $pr->tanggal->format('Y-m-d'),
                'nama_prestasi' => $pr->nama_prestasi,
                'tingkat' => $pr->tingkat,
                'peringkat' => $pr->peringkat,
                'penyelenggara' => $pr->penyelenggara,
                'keterangan' => $pr->keterangan,
            ];
        }

        return response()->json([
            'total_poin_pelanggaran' => $totalPoin,
            'pelanggaran' => $pelanggaran,
            'prestasi' => $prestasi,
        ]);
    }

    public function keuangan(Request $request): JsonResponse
    {
        $siswa = $this->siswaAktif($request);

        $tagihanRows = TagihanSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->whereNull('dibatalkan_at')
            ->with(['pembayaran' => fn ($q) => $q->whereNull('dibatalkan_at')])
            ->orderByDesc('jatuh_tempo')
            ->get();

        $tagihan = [];
        $totalSisa = 0;
        foreach ($tagihanRows as $t) {
            $terbayar = $t->terbayar();
            $sisa = $t->sisa();
            $totalSisa += $sisa;
            $tagihan[] = [
                'id' => $t->id,
                'nama' => $t->nama,
                'periode' => $t->periode,
                'nominal' => $t->nominal,
                'terbayar' => $terbayar,
                'sisa' => $sisa,
                'status' => $t->status(),
                'jatuh_tempo' => $t->jatuh_tempo->format('Y-m-d'),
            ];
        }

        $tabunganRows = TabunganSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $tabungan = [];
        foreach ($tabunganRows as $tb) {
            $tabungan[] = [
                'id' => $tb->id,
                'tanggal' => $tb->tanggal->format('Y-m-d'),
                'jenis' => $tb->jenis,
                'nominal' => $tb->nominal,
                'keterangan' => $tb->keterangan,
            ];
        }

        return response()->json([
            'total_sisa_tagihan' => $totalSisa,
            'tagihan' => $tagihan,
            'saldo_tabungan' => TabunganSiswa::saldoUntuk($siswa->id),
            'tabungan' => $tabungan,
        ]);
    }

    public function notifikasi(Request $request): JsonResponse
    {
        $siswa = $this->siswaAktif($request);

        $rows = NotifikasiSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $unreadCount = NotifikasiSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->whereNull('dibaca_at')
            ->count();

        $items = $rows->map(fn (NotifikasiSiswa $n): array => [
            'id' => $n->id,
            'kategori' => $n->kategori,
            'judul' => $n->judul,
            'isi' => $n->isi,
            'dibaca_at' => $n->dibaca_at?->toIso8601String(),
            'created_at' => $n->created_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i'),
        ])->all();

        return response()->json([
            'unread_count' => $unreadCount,
            'items' => $items,
        ]);
    }

    public function bacaNotifikasi(Request $request): JsonResponse
    {
        $siswa = $this->siswaAktif($request);

        $data = $request->validate([
            'id' => ['nullable', 'integer'],
        ]);

        NotifikasiSiswa::query()
            ->where('siswa_id', $siswa->id)
            ->whereNull('dibaca_at')
            ->when(isset($data['id']), fn ($q) => $q->whereKey((int) $data['id']))
            ->update(['dibaca_at' => now()]);

        return response()->json(['message' => 'Notifikasi ditandai sudah dibaca.']);
    }

    protected function siswaAktif(Request $request): Siswa
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->siswa !== null, 403);

        $user->siswa->loadMissing('kelas');

        return $user->siswa;
    }
}
