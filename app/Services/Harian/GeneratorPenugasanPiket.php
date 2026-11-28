<?php

namespace App\Services\Harian;

use App\Enums\Hari;
use App\Enums\JenisAgenda;
use App\Enums\Semester;
use App\Models\JadwalPiketMingguan;
use App\Models\KalenderAkademik;
use App\Models\PenugasanPiket;
use App\Models\TahunAjaran;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GeneratorPenugasanPiket
{
    /**
     * @param  list<int>  $hariAktif
     * @return array{hari_efektif: int, penugasan_dibuat: int}
     */
    public function generate(
        TahunAjaran $tahunAjaran,
        ?Semester $semester,
        CarbonInterface $mulai,
        CarbonInterface $selesai,
        int $pencatatId,
        array $hariAktif = [1, 2, 3, 4, 5, 6],
        bool $timpaJadwalMendatang = true,
    ): array {
        $hariAktifSet = array_map('intval', $hariAktif);

        $templates = JadwalPiketMingguan::query()
            ->where('tahun_ajaran_id', $tahunAjaran->id)
            ->when(
                $semester !== null,
                fn ($q) => $q->where('semester', $semester->value),
                fn ($q) => $q->whereNull('semester'),
            )
            ->where('aktif', true)
            ->whereHas('gtk', fn ($q) => $q->where('is_aktif', true))
            ->get()
            ->groupBy(fn (JadwalPiketMingguan $item): int => $item->hari->value);

        $liburRentang = KalenderAkademik::query()
            ->where('tahun_ajaran_id', $tahunAjaran->id)
            ->where('jenis', JenisAgenda::Libur)
            ->get(['tanggal_mulai', 'tanggal_selesai']);

        $hariIni = Carbon::parse(AksesHarian::hariIni(), 'Asia/Jakarta')->startOfDay();
        $start = Carbon::parse($mulai->toDateString(), 'Asia/Jakarta')->startOfDay();
        $end = Carbon::parse($selesai->toDateString(), 'Asia/Jakarta')->startOfDay();

        if ($start->gt($end)) {
            return ['hari_efektif' => 0, 'penugasan_dibuat' => 0];
        }

        $hariEfektif = 0;
        $penugasanDibuat = 0;

        DB::transaction(function () use (
            $start,
            $end,
            $hariIni,
            $hariAktifSet,
            $templates,
            $liburRentang,
            $pencatatId,
            $timpaJadwalMendatang,
            &$hariEfektif,
            &$penugasanDibuat,
        ): void {
            foreach (CarbonPeriod::create($start, $end) as $date) {
                $hari = Hari::dariTanggal($date);
                if ($hari === null || ! in_array($hari->value, $hariAktifSet, true)) {
                    continue;
                }

                $tanggalStr = $date->toDateString();
                $adalahLibur = $liburRentang->contains(
                    fn (KalenderAkademik $agenda): bool => $agenda->tanggal_mulai->toDateString() <= $tanggalStr
                        && $agenda->tanggal_selesai->toDateString() >= $tanggalStr,
                );

                if ($adalahLibur) {
                    continue;
                }

                $hariEfektif++;
                $petugasHari = $templates->get($hari->value, collect());

                if ($timpaJadwalMendatang && $date->gte($hariIni)) {
                    PenugasanPiket::query()->whereDate('tanggal', $tanggalStr)->delete();
                }

                foreach ($petugasHari as $item) {
                    PenugasanPiket::query()->updateOrCreate(
                        [
                            'tanggal' => $tanggalStr,
                            'gtk_id' => $item->gtk_id,
                        ],
                        [
                            'catatan' => $item->catatan,
                            'pencatat_id' => $pencatatId,
                        ],
                    );
                    $penugasanDibuat++;
                }
            }
        });

        return [
            'hari_efektif' => $hariEfektif,
            'penugasan_dibuat' => $penugasanDibuat,
        ];
    }
}
