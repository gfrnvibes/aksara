<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Semester;
use App\Enums\StatusPpdb;
use App\Http\Controllers\Controller;
use App\Models\AkreditasiDokumen;
use App\Models\AlurTujuanPembelajaran;
use App\Models\EdmEvaluasi;
use App\Models\EdmIndikator;
use App\Models\Gtk;
use App\Models\KegiatanIbadahSiswa;
use App\Models\PelanggaranSiswa;
use App\Models\PerangkatAjar;
use App\Models\Ppdb;
use App\Models\PresensiGtk;
use App\Models\PresensiSiswa;
use App\Models\ProgramSemester;
use App\Models\ProgramTahunan;
use App\Models\Rapor;
use App\Models\Siswa;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\TabunganSiswa;
use App\Models\TagihanSiswa;
use App\Models\TahunAjaran;
use App\Models\TransaksiKeuangan;
use App\Models\User;
use App\Services\Harian\AksesHarian;
use App\Services\Harian\PertemuanMengajar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MonitoringPeranController extends Controller
{
    public function eksekutif(Request $request, PertemuanMengajar $pertemuan): JsonResponse
    {
        $user = $this->authorizedUser($request, ['kepala_madrasah', 'super_admin', 'operator']);
        $today = AksesHarian::hariIni();
        $awalBulan = now('Asia/Jakarta')->startOfMonth()->toDateString();

        $presensiSiswa = PresensiSiswa::query()
            ->whereDate('tanggal', $today)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $presensiGtk = PresensiGtk::query()
            ->whereDate('tanggal', $today)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pertemuanHariIni = $pertemuan->daftar($user, $today, true);
        $jurnalSelesai = $pertemuanHariIni->whereIn('status', ['terlaksana', 'kegiatan_pengganti', 'digantikan'])->count();

        $pemasukan = (int) TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->where('jenis', 'pemasukan')
            ->whereDate('tanggal', '>=', $awalBulan)
            ->sum('nominal');

        $pengeluaran = (int) TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->where('jenis', 'pengeluaran')
            ->whereDate('tanggal', '>=', $awalBulan)
            ->sum('nominal');

        return response()->json([
            'tanggal' => $today,
            'ringkasan' => [
                'siswa_aktif' => Siswa::query()->aktif()->count(),
                'gtk_aktif' => Gtk::query()->aktif()->count(),
                'jurnal_total' => $pertemuanHariIni->count(),
                'jurnal_selesai' => $jurnalSelesai,
                'pemasukan_bulan_ini' => $pemasukan,
                'pengeluaran_bulan_ini' => $pengeluaran,
            ],
            'presensi_siswa' => [
                'hadir' => (int) ($presensiSiswa['hadir'] ?? 0),
                'sakit' => (int) ($presensiSiswa['sakit'] ?? 0),
                'izin' => (int) ($presensiSiswa['izin'] ?? 0),
                'alpa' => (int) ($presensiSiswa['alpa'] ?? 0),
            ],
            'presensi_gtk' => [
                'hadir' => (int) ($presensiGtk['hadir'] ?? 0),
                'sakit' => (int) ($presensiGtk['sakit'] ?? 0),
                'izin' => (int) ($presensiGtk['izin'] ?? 0),
                'alpa' => (int) ($presensiGtk['alpa'] ?? 0),
            ],
        ]);
    }

    public function keuangan(Request $request): JsonResponse
    {
        $this->authorizedUser($request, ['bendahara', 'kepala_madrasah', 'super_admin', 'operator']);
        $awalBulan = now('Asia/Jakarta')->startOfMonth()->toDateString();

        $pemasukanBulanIni = (int) TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->where('jenis', 'pemasukan')
            ->whereDate('tanggal', '>=', $awalBulan)
            ->sum('nominal');

        $pengeluaranBulanIni = (int) TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->where('jenis', 'pengeluaran')
            ->whereDate('tanggal', '>=', $awalBulan)
            ->sum('nominal');

        $totalMasuk = (int) TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->where('jenis', 'pemasukan')
            ->sum('nominal');

        $totalKeluar = (int) TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->where('jenis', 'pengeluaran')
            ->sum('nominal');

        $totalTagihan = (int) TagihanSiswa::query()->whereNull('dibatalkan_at')->sum('nominal');
        $totalDibayar = (int) TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->whereNotNull('tagihan_siswa_id')
            ->where('jenis', 'pemasukan')
            ->sum('nominal');

        $tabunganSetor = (int) TabunganSiswa::query()->where('jenis', 'setor')->sum('nominal');
        $tabunganTarik = (int) TabunganSiswa::query()->where('jenis', 'tarik')->sum('nominal');

        $transaksiTerbaru = TransaksiKeuangan::query()
            ->whereNull('dibatalkan_at')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->map(fn (TransaksiKeuangan $t): array => [
                'id' => $t->id,
                'tanggal' => $t->tanggal->format('Y-m-d'),
                'jenis' => $t->jenis,
                'kategori' => $t->kategori,
                'uraian' => $t->uraian,
                'nominal' => (int) $t->nominal,
            ])
            ->values()
            ->all();

        return response()->json([
            'ringkasan' => [
                'pemasukan_bulan_ini' => $pemasukanBulanIni,
                'pengeluaran_bulan_ini' => $pengeluaranBulanIni,
                'saldo_kas' => $totalMasuk - $totalKeluar,
                'total_sisa_tagihan' => max($totalTagihan - $totalDibayar, 0),
                'total_saldo_tabungan' => max($tabunganSetor - $tabunganTarik, 0),
            ],
            'transaksi_terbaru' => $transaksiTerbaru,
        ]);
    }

    public function kurikulum(Request $request, PertemuanMengajar $pertemuan): JsonResponse
    {
        $user = $this->authorizedUser($request, ['wk_kurikulum', 'kepala_madrasah', 'super_admin', 'operator']);
        $today = AksesHarian::hariIni();
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();
        $semester = Semester::berdasarkanTanggal(now('Asia/Jakarta'))->value;

        $daftar = $pertemuan->daftar($user, $today, true);
        $jurnalCounts = [
            'total' => $daftar->count(),
            'terlaksana' => $daftar->whereIn('status', ['terlaksana', 'kegiatan_pengganti'])->count(),
            'digantikan' => $daftar->where('status', 'digantikan')->count(),
            'tidak_terlaksana' => $daftar->where('status', 'tidak_terlaksana')->count(),
            'belum_dicatat' => $daftar->where('status', 'belum_dicatat')->count(),
        ];

        $raporQuery = Rapor::query()
            ->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
            ->where('semester', $semester);

        return response()->json([
            'tanggal' => $today,
            'tahun_ajaran' => $tahun?->nama,
            'perangkat' => [
                'atp' => AlurTujuanPembelajaran::query()->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))->count(),
                'prota' => ProgramTahunan::query()->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))->count(),
                'prosem' => ProgramSemester::query()->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))->count(),
                'perangkat_ajar' => PerangkatAjar::query()->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))->count(),
            ],
            'jurnal_hari_ini' => $jurnalCounts,
            'rapor' => [
                'total' => (clone $raporQuery)->count(),
                'terkunci' => (clone $raporQuery)->whereNotNull('presensi_dikunci_at')->count(),
            ],
        ]);
    }

    public function kesiswaan(Request $request): JsonResponse
    {
        $this->authorizedUser($request, ['wk_kesiswaan', 'kepala_madrasah', 'super_admin', 'operator']);
        $awalBulan = now('Asia/Jakarta')->startOfMonth()->toDateString();

        $presensi = PresensiSiswa::query()
            ->whereDate('tanggal', '>=', $awalBulan)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pelanggaranTerbaru = PelanggaranSiswa::query()
            ->with(['siswa:id,nama_lengkap,kelas_id', 'siswa.kelas:id,nama'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->map(fn (PelanggaranSiswa $p): array => [
                'id' => $p->id,
                'tanggal' => $p->tanggal->format('Y-m-d'),
                'siswa' => $p->siswa->nama_lengkap,
                'kelas' => $p->siswa->kelas->nama ?? '-',
                'kategori' => $p->kategori,
                'uraian' => $p->pelanggaran,
                'poin' => (int) $p->poin,
            ])
            ->values()
            ->all();

        $ibadahRows = KegiatanIbadahSiswa::query()
            ->whereDate('tanggal', '>=', $awalBulan)
            ->get(['jumlah_siswa', 'jumlah_ikut']);

        $totalSiswaIbadah = (int) $ibadahRows->sum('jumlah_siswa');
        $totalIkutIbadah = (int) $ibadahRows->sum('jumlah_ikut');

        return response()->json([
            'presensi_bulan_ini' => [
                'hadir' => (int) ($presensi['hadir'] ?? 0),
                'sakit' => (int) ($presensi['sakit'] ?? 0),
                'izin' => (int) ($presensi['izin'] ?? 0),
                'alpa' => (int) ($presensi['alpa'] ?? 0),
            ],
            'ibadah_bulan_ini' => [
                'jumlah_kegiatan' => $ibadahRows->count(),
                'persen_rata_rata' => $totalSiswaIbadah > 0 ? (int) round(($totalIkutIbadah / $totalSiswaIbadah) * 100) : 0,
            ],
            'total_pelanggaran_bulan_ini' => PelanggaranSiswa::query()->whereDate('tanggal', '>=', $awalBulan)->count(),
            'pelanggaran_terbaru' => $pelanggaranTerbaru,
        ]);
    }

    public function tataUsaha(Request $request): JsonResponse
    {
        $this->authorizedUser($request, ['tata_usaha', 'kepala_madrasah', 'super_admin', 'operator']);
        $awalBulan = now('Asia/Jakarta')->startOfMonth()->toDateString();
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();

        $suratMasuk = SuratMasuk::query()
            ->orderByDesc('tanggal_diterima')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (SuratMasuk $s): array => [
                'id' => $s->id,
                'arah' => 'Masuk',
                'nomor' => $s->nomor_surat,
                'perihal' => $s->perihal,
                'tanggal' => $s->tanggal_diterima->format('Y-m-d'),
            ]);

        $suratKeluar = SuratKeluar::query()
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (SuratKeluar $s): array => [
                'id' => $s->id,
                'arah' => 'Keluar',
                'nomor' => $s->nomor_lengkap ?? '-',
                'perihal' => $s->perihal,
                'tanggal' => $s->tanggal->format('Y-m-d'),
            ]);

        $suratTerbaru = $suratMasuk->concat($suratKeluar)
            ->sortByDesc('tanggal')
            ->take(8)
            ->values()
            ->all();

        $ppdbQuery = Ppdb::query()->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id));

        return response()->json([
            'ringkasan' => [
                'siswa_aktif' => Siswa::query()->aktif()->count(),
                'gtk_aktif' => Gtk::query()->aktif()->count(),
                'surat_masuk_bulan_ini' => SuratMasuk::query()->whereDate('tanggal_diterima', '>=', $awalBulan)->count(),
                'surat_keluar_bulan_ini' => SuratKeluar::query()->whereDate('tanggal', '>=', $awalBulan)->count(),
                'ppdb_total' => (clone $ppdbQuery)->count(),
                'ppdb_diterima' => (clone $ppdbQuery)->where('status', StatusPpdb::Diterima)->count(),
            ],
            'surat_terbaru' => $suratTerbaru,
        ]);
    }

    public function akreditasi(Request $request): JsonResponse
    {
        $this->authorizedUser($request, ['tim_akreditasi', 'kepala_madrasah', 'super_admin', 'operator']);
        $tahun = TahunAjaran::query()->where('is_aktif', true)->first();

        $edm = EdmEvaluasi::query()
            ->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
            ->latest('id')
            ->first();

        $indikator = $edm !== null
            ? EdmIndikator::query()->where('edm_evaluasi_id', $edm->id)->get(['skor_final', 'skor_saran'])
            : collect();

        $skorTerisi = $indikator
            ->map(fn (EdmIndikator $i): ?int => $i->skor_final ?? $i->skor_saran)
            ->filter(fn (?int $v): bool => $v !== null);

        $dokumen = AkreditasiDokumen::query()
            ->when($tahun !== null, fn ($q) => $q->where('tahun_ajaran_id', $tahun->id))
            ->orderBy('kategori')
            ->orderBy('kode')
            ->get(['id', 'kode', 'judul', 'kategori', 'status']);

        return response()->json([
            'edm' => [
                'judul' => $edm->judul ?? 'Belum ada evaluasi EDM',
                'status' => $edm->status ?? '-',
                'total_indikator' => $indikator->count(),
                'rata_skor' => $skorTerisi->isNotEmpty() ? round((float) $skorTerisi->avg(), 2) : null,
            ],
            'dokumen_rekap' => [
                'final' => $dokumen->where('status', 'final')->count(),
                'draf' => $dokumen->where('status', 'draf')->count(),
                'belum' => $dokumen->where('status', 'belum')->count(),
            ],
            'dokumen' => $dokumen->map(fn (AkreditasiDokumen $d): array => [
                'id' => $d->id,
                'kode' => $d->kode,
                'judul' => $d->judul,
                'kategori' => $d->kategori,
                'status' => $d->status,
            ])->values()->all(),
        ]);
    }

    /**
     * @param  list<string>  $roles
     */
    protected function authorizedUser(Request $request, array $roles): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);
        abort_unless($user->hasAnyRole($roles), 403);

        return $user;
    }
}
