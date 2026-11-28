<?php

namespace App\Http\Controllers;

use App\Filament\Ujian\Resources\Ujians\UjianResource;
use App\Models\Ujian;
use App\Services\Cbt\NaskahUjian;
use App\Services\Cbt\PenilaianUjian;
use Illuminate\View\View;

/**
 * Prints an exam packet, its answer key, its blueprint, or the Aksara standard LJK as a browser page.
 */
class CetakUjianController extends Controller
{
    public function __invoke(Ujian $ujian, string $dokumen, ?string $paket = null): View
    {
        abort_unless(UjianResource::can('view', $ujian), 403);

        if ($dokumen === 'ljk') {
            if ($ujian->peserta()->doesntExist()) {
                PenilaianUjian::muatPeserta($ujian);
            }

            $ujian->load(['mataPelajaran', 'tahunAjaran', 'kegiatanUjian.penempatan']);
            $peserta = $ujian->peserta()->with(['siswa', 'kelas'])->orderBy('kelas_id')->orderBy('id')->get();
            $penempatan = $ujian->kegiatanUjian?->penempatan->keyBy('siswa_id') ?? collect();

            return view('cetak.ljk', [
                'ujian' => $ujian,
                'peserta' => $peserta,
                'penempatan' => $penempatan,
            ]);
        }

        $daftarPaket = $ujian->daftarPaket();
        $paket ??= 'A';
        abort_unless(in_array($paket, $daftarPaket, true), 404);

        $ujian->load(['mataPelajaran', 'tahunAjaran']);

        return view('cetak.ujian', [
            'ujian' => $ujian,
            'dokumen' => $dokumen,
            'paket' => $paket,
            // The key lists every packet; the paper and the blueprint need only one.
            'naskah' => collect($dokumen === 'kunci' ? $daftarPaket : [$paket])
                ->mapWithKeys(fn (string $p): array => [$p => NaskahUjian::susun($ujian, $p)])
                ->all(),
        ]);
    }
}
