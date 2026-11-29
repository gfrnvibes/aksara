<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Semester;
use App\Http\Controllers\Controller;
use App\Models\Gtk;
use App\Models\JurnalMengajar;
use App\Models\PengaturanPresensi;
use App\Models\PresensiGtk;
use App\Models\PresensiPertemuan;
use App\Models\PresensiSiswa;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Gemini\KlienGemini;
use App\Services\Harian\AksesHarian;
use App\Services\Harian\PenyusunJurnalGemini;
use App\Services\Harian\PertemuanMengajar;
use App\Services\Harian\RekapPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

class GuruJurnalController extends Controller
{
    public function index(Request $request, PertemuanMengajar $pertemuan): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $tanggal = (string) ($data['tanggal'] ?? AksesHarian::hariIni());
        $piket = AksesHarian::piket($user, $tanggal);
        $daftar = $pertemuan->daftar($user, $tanggal, true)->values()->all();

        $guruOpsi = $piket
            ? Gtk::query()->aktif()->orderBy('nama')->get(['id', 'nama'])->map(fn (Gtk $gtk): array => [
                'id' => $gtk->id,
                'nama' => $gtk->nama,
            ])->values()->all()
            : [];

        $kelasIds = collect($daftar)->pluck('kelas_id')->filter()->unique()->values()->all();
        $presensiRows = $kelasIds !== []
            ? PresensiSiswa::query()
                ->with('siswa:id,nama_lengkap')
                ->whereIn('kelas_id', $kelasIds)
                ->whereDate('tanggal', $tanggal)
                ->get()
                ->groupBy('kelas_id')
            : collect();

        $presensiKelas = [];
        foreach ($kelasIds as $kId) {
            $rows = $presensiRows->get($kId, collect());
            $presensiKelas[(string) $kId] = [
                'terisi' => $rows->isNotEmpty(),
                'hadir' => $rows->where('status', 'hadir')->count(),
                'sakit' => $rows->where('status', 'sakit')->count(),
                'izin' => $rows->where('status', 'izin')->count(),
                'alpa' => $rows->where('status', 'alpa')->count(),
                'tidak_hadir' => $rows->where('status', '!=', 'hadir')
                    ->map(fn (PresensiSiswa $p): array => [
                        'nama' => $p->siswa?->nama_lengkap ?? '-',
                        'status_label' => PresensiSiswa::STATUS[$p->status] ?? $p->status,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        $butuhPresensiGtk = PengaturanPresensi::aktif()->aktif
            && $tanggal === AksesHarian::hariIni()
            && ! PresensiGtk::query()
                ->where('gtk_id', $user->gtk->id)
                ->whereDate('tanggal', $tanggal)
                ->exists();

        return response()->json([
            'tanggal' => $tanggal,
            'piket' => $piket,
            'butuh_presensi_gtk' => $butuhPresensiGtk,
            'gemini_aktif' => KlienGemini::aktif(),
            'status_opsi' => $piket
                ? array_diff_key(JurnalMengajar::STATUS, ['hadir' => true])
                : ['terlaksana' => 'Terlaksana', 'kegiatan_pengganti' => 'Kegiatan pengganti'],
            'guru_opsi' => $guruOpsi,
            'presensi_kelas' => $presensiKelas,
            'pertemuan' => $daftar,
        ]);
    }

    public function siswaKelas(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'kelas_id' => ['required', 'integer', 'exists:kelas,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'sumber_jadwal' => ['nullable', 'string'],
        ]);

        $tanggal = (string) ($data['tanggal'] ?? AksesHarian::hariIni());
        $tahun = AksesHarian::tahun($tanggal);
        $kelasId = (int) $data['kelas_id'];

        $savedHarian = PresensiSiswa::query()
            ->where('kelas_id', $kelasId)
            ->whereDate('tanggal', $tanggal)
            ->get()
            ->keyBy('siswa_id');

        $jurnalId = filled($data['sumber_jadwal'] ?? null)
            ? JurnalMengajar::query()
                ->whereDate('tanggal', $tanggal)
                ->where('sumber_jadwal', (string) $data['sumber_jadwal'])
                ->value('id')
            : null;

        $savedPertemuan = $jurnalId !== null
            ? PresensiPertemuan::query()
                ->where('jurnal_mengajar_id', $jurnalId)
                ->get()
                ->keyBy('siswa_id')
            : collect();

        $siswa = Siswa::query()
            ->anggotaKelas($kelasId, $tahun->id)
            ->orderBy('nama_lengkap')
            ->get()
            ->map(function (Siswa $item) use ($savedHarian, $savedPertemuan): array {
                $pertemuanRow = $savedPertemuan->get($item->id);
                $harianRow = $savedHarian->get($item->id);

                return [
                    'siswa_id' => $item->id,
                    'nis' => $item->nis,
                    'nama' => $item->nama_lengkap,
                    'status' => $pertemuanRow?->status ?? $harianRow?->status ?? 'hadir',
                    'catatan' => $pertemuanRow?->catatan,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'terisi' => $savedHarian->isNotEmpty(),
            'terisi_pertemuan' => $savedPertemuan->isNotEmpty(),
            'status_opsi' => PresensiPertemuan::STATUS,
            'siswa' => $siswa,
        ]);
    }

    public function rapikan(Request $request, PertemuanMengajar $pertemuan, PenyusunJurnalGemini $penyusun): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        if (! KlienGemini::aktif()) {
            return response()->json([
                'message' => 'Fitur Gemini AI belum aktif di server.',
            ], 422);
        }

        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'sumber_jadwal' => ['required', 'string'],
            'catatan_asli' => ['required', 'string', 'max:3000'],
        ]);

        $item = $pertemuan->daftar($user, (string) $data['tanggal'], true)->get((string) $data['sumber_jadwal']);
        abort_if($item === null, 403);

        try {
            $result = $penyusun->susun(
                $user->id,
                (int) $item['kelas_id'],
                (string) $item['nama_mapel'],
                (string) $data['catatan_asli'],
            );
        } catch (Throwable $e) {
            return response()->json([
                'message' => KlienGemini::alasanGagal($e),
            ], 422);
        }

        return response()->json([
            'draf' => $result,
        ]);
    }

    public function hadir(Request $request, PertemuanMengajar $pertemuan): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'sumber_jadwal' => ['required', 'string'],
            'alasan' => ['nullable', 'string', 'max:500'],
        ]);

        $jurnal = $pertemuan->simpan(
            $user,
            (string) $data['tanggal'],
            (string) $data['sumber_jadwal'],
            ['alasan' => $data['alasan'] ?? null],
            true,
        );

        return response()->json([
            'message' => 'Kehadiran tercatat. Lengkapi jurnal saat selesai mengajar.',
            'jurnal' => $jurnal->only(['id', 'sumber_jadwal', 'status', 'tanggal']),
        ]);
    }

    public function store(Request $request, PertemuanMengajar $pertemuan): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'sumber_jadwal' => ['required', 'string'],
            'status' => ['required', 'string'],
            'materi' => ['nullable', 'string', 'max:3000'],
            'catatan_asli' => ['nullable', 'string', 'max:3000'],
            'kegiatan' => ['nullable', 'string', 'max:5000'],
            'refleksi' => ['nullable', 'string', 'max:3000'],
            'tindak_lanjut' => ['nullable', 'string', 'max:3000'],
            'alasan' => ['nullable', 'string', 'max:500'],
            'pelaksana_id' => ['nullable', 'integer', 'exists:gtks,id'],
            'dibantu_ai' => ['nullable', 'boolean'],
            'presensi_baris' => ['nullable', 'array'],
            'presensi_baris.*.siswa_id' => ['required_with:presensi_baris', 'integer', 'exists:siswas,id'],
            'presensi_baris.*.status' => ['required_with:presensi_baris', 'string', Rule::in(array_keys(PresensiPertemuan::STATUS))],
            'presensi_baris.*.catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $jurnal = $pertemuan->simpan(
            $user,
            (string) $data['tanggal'],
            (string) $data['sumber_jadwal'],
            $data,
        );

        $presensiTersimpan = false;
        if (! empty($data['presensi_baris']) && $jurnal->kelas_id !== null) {
            $tanggal = (string) $data['tanggal'];
            $date = Carbon::parse($tanggal, 'Asia/Jakarta');
            $tahun = AksesHarian::tahun($tanggal);
            $semester = Semester::berdasarkanTanggal($date);

            $sudahAdaHarian = PresensiSiswa::query()
                ->where('kelas_id', $jurnal->kelas_id)
                ->whereDate('tanggal', $tanggal)
                ->exists();

            DB::transaction(function () use ($data, $jurnal, $tanggal, $tahun, $semester, $user, $sudahAdaHarian): void {
                $ids = [];
                foreach ($data['presensi_baris'] as $row) {
                    $siswaId = (int) $row['siswa_id'];
                    $statusPertemuan = (string) $row['status'];
                    $ids[] = $siswaId;

                    PresensiPertemuan::query()->updateOrCreate(
                        [
                            'jurnal_mengajar_id' => $jurnal->id,
                            'siswa_id' => $siswaId,
                        ],
                        [
                            'tahun_ajaran_id' => $tahun->id,
                            'kelas_id' => $jurnal->kelas_id,
                            'mata_pelajaran_id' => $jurnal->mata_pelajaran_id,
                            'tanggal' => $tanggal,
                            'status' => $statusPertemuan,
                            'catatan' => filled($row['catatan'] ?? null) ? trim((string) $row['catatan']) : null,
                        ],
                    );

                    if (! $sudahAdaHarian) {
                        $statusHarian = in_array($statusPertemuan, ['terlambat', 'pulang_awal'], true)
                            ? 'hadir'
                            : $statusPertemuan;
                        PresensiSiswa::query()->updateOrCreate(
                            ['tanggal' => $tanggal, 'siswa_id' => $siswaId],
                            [
                                'kelas_id' => $jurnal->kelas_id,
                                'tahun_ajaran_id' => $tahun->id,
                                'semester' => $semester->value,
                                'status' => $statusHarian,
                                'terlambat_menit' => 0,
                                'pencatat_id' => $user->id,
                            ],
                        );
                    }
                }

                if (! $sudahAdaHarian) {
                    RekapPresensi::sinkron($ids, $tahun->id, $semester);
                }
            });
            $presensiTersimpan = true;
        }

        return response()->json([
            'message' => $presensiTersimpan ? 'Jurnal & presensi pertemuan tersimpan.' : 'Jurnal tersimpan.',
            'jurnal' => $jurnal->only(['id', 'sumber_jadwal', 'status', 'materi', 'kegiatan', 'refleksi', 'tindak_lanjut', 'tanggal']),
        ]);
    }
}
