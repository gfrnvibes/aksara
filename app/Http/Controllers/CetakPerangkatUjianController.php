<?php

namespace App\Http\Controllers;

use App\Models\KegiatanUjian;
use App\Services\Cbt\PenyusunProgramKerjaUjianGemini;
use App\Services\Cbt\RekapLaporanKegiatanUjian;
use App\Services\Surat\PengaturanKop;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CetakPerangkatUjianController extends Controller
{
    public const array DOKUMEN = [
        'label-ruang',
        'tata-tertib',
        'jadwal-pengawas',
        'program-kerja',
        'daftar-hadir-panitia-pengawas',
        'berita-acara',
        'serah-terima',
        'buku-tamu',
        'rekap-kkm',
        'laporan',
    ];

    public function __invoke(Request $request, KegiatanUjian $kegiatan, string $dokumen): View
    {
        Gate::authorize('view', $kegiatan);
        abort_unless(in_array($dokumen, self::DOKUMEN, true), 404);

        $kegiatan->load([
            'tahunAjaran',
            'penandaTangan',
            'ketuaPanitia',
            'kopSurat',
            'panitia.gtk',
            'bukuTamu',
        ]);

        $kop = $kegiatan->kopSurat !== null
            ? $kegiatan->kopSurat->konfigurasi
            : PengaturanKop::untuk('surat_keterangan');

        $ruangList = $kegiatan->ruang()
            ->with(['penempatan' => fn ($q) => $q->orderBy('nomor_peserta')])
            ->get();

        $jadwalList = $kegiatan->jadwalUjian()
            ->with(['ujian.mataPelajaran', 'pengawasSesi.pengawas', 'pengawasSesi.ruangUjian'])
            ->get();

        $rekap = in_array($dokumen, ['rekap-kkm', 'laporan'], true)
            ? app(RekapLaporanKegiatanUjian::class)->susun($kegiatan)
            : [];

        return view("cetak.perangkat-ujian.{$dokumen}", [
            'kegiatan' => $kegiatan,
            'kop' => $kop,
            'ruangList' => $ruangList,
            'jadwalList' => $jadwalList,
            'rekap' => $rekap,
            'programKerja' => $kegiatan->program_kerja ?: app(PenyusunProgramKerjaUjianGemini::class)->templateBawaan($kegiatan),
            'tataTertibPeserta' => $kegiatan->tata_tertib_peserta ?: KegiatanUjian::tataTertibPesertaBawaan(),
            'tataTertibPengawas' => $kegiatan->tata_tertib_pengawas ?: KegiatanUjian::tataTertibPengawasBawaan(),
            'filterJadwalId' => $request->integer('jadwal_id') ?: null,
            'filterRuangId' => $request->integer('ruang_id') ?: null,
        ]);
    }
}
