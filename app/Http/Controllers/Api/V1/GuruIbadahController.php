<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\KegiatanIbadahSiswa;
use App\Models\Kelas;
use App\Models\PengaturanPresensi;
use App\Models\PresensiIbadahSiswa;
use App\Models\Siswa;
use App\Models\User;
use App\Services\Harian\AksesHarian;
use App\Services\Harian\PresensiIbadahService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GuruIbadahController extends Controller
{
    public function index(Request $request, PresensiIbadahService $ibadahService): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $tanggal = (string) ($data['tanggal'] ?? AksesHarian::hariIni());
        $tahun = AksesHarian::tahun($tanggal);
        $pengaturan = PengaturanPresensi::aktif();
        $piket = AksesHarian::piket($user, $tanggal);

        $kelasQuery = Kelas::query()
            ->aktif()
            ->when(! $piket, fn ($q) => $q->where('wali_kelas_id', $user->gtk->id))
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get(['id', 'nama', 'tingkat']);

        $bolehIbadah = $piket || $kelasQuery->isNotEmpty();
        $allowedKelasIds = $kelasQuery->pluck('id')->all();

        $kelas = $kelasQuery
            ->map(fn (Kelas $item): array => [
                'id' => $item->id,
                'nama' => $item->nama,
                'tingkat' => $item->tingkat,
                'jumlah_siswa' => Siswa::query()->anggotaKelas($item->id, $tahun->id)->count(),
            ])
            ->values()
            ->all();

        $riwayat = $bolehIbadah
            ? KegiatanIbadahSiswa::query()
                ->with('kelas:id,nama')
                ->where('tahun_ajaran_id', $tahun->id)
                ->when(! $piket, fn ($q) => $q->whereIn('kelas_id', $allowedKelasIds))
                ->orderByDesc('tanggal')
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (KegiatanIbadahSiswa $item): array => [
                    'id' => $item->id,
                    'tanggal' => $item->tanggal->format('Y-m-d'),
                    'kelas_id' => $item->kelas_id,
                    'kelas_nama' => $item->kelas->nama ?? '-',
                    'jenis' => $item->jenis,
                    'jenis_label' => KegiatanIbadahSiswa::JENIS[$item->jenis] ?? $item->jenis,
                    'jumlah_siswa' => $item->jumlah_siswa,
                    'jumlah_ikut' => $item->jumlah_ikut,
                    'alasan_ketidakikutsertaan' => $item->alasan_ketidakikutsertaan,
                ])
                ->values()
                ->all()
            : [];

        return response()->json([
            'tanggal' => $tanggal,
            'piket' => $piket,
            'boleh_ibadah' => $bolehIbadah,
            'mode_presensi_ibadah' => $pengaturan->mode_presensi_ibadah,
            'sesi_dzuhur' => $ibadahService->sesiAktif($tanggal, 'sholat_berjamaah'),
            'sesi_duha' => $ibadahService->sesiAktif($tanggal, 'sholat_duha'),
            'status_opsi' => PresensiIbadahSiswa::STATUS,
            'jenis_opsi' => KegiatanIbadahSiswa::JENIS,
            'kelas' => $kelas,
            'riwayat' => $riwayat,
        ]);
    }

    public function store(Request $request, PresensiIbadahService $ibadahService): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'kelas_id' => ['required', 'integer', 'exists:kelas,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jenis' => ['required', 'string', Rule::in(array_keys(KegiatanIbadahSiswa::JENIS))],
            'jumlah_siswa' => ['required', 'integer', 'min:1'],
            'jumlah_ikut' => ['required', 'integer', 'min:0', 'lte:jumlah_siswa'],
            'alasan_ketidakikutsertaan' => ['nullable', 'string', 'max:255'],
        ]);

        $tanggal = (string) $data['tanggal'];
        $kelas = Kelas::query()->findOrFail((int) $data['kelas_id']);
        abort_unless(AksesHarian::kelas($user, $kelas, $tanggal), 403);
        $sesi = $ibadahService->sesiAktif($tanggal, (string) $data['jenis']);
        if (! $sesi['aktif']) {
            return response()->json([
                'message' => $sesi['alasan'] ?? 'Sesi ibadah tidak aktif pada tanggal ini.',
            ], 422);
        }

        $tahun = AksesHarian::tahun($tanggal);

        $record = KegiatanIbadahSiswa::query()->updateOrCreate(
            [
                'tahun_ajaran_id' => $tahun->id,
                'kelas_id' => (int) $data['kelas_id'],
                'tanggal' => $tanggal,
                'jenis' => (string) $data['jenis'],
            ],
            [
                'jumlah_siswa' => (int) $data['jumlah_siswa'],
                'jumlah_ikut' => (int) $data['jumlah_ikut'],
                'alasan_ketidakikutsertaan' => filled($data['alasan_ketidakikutsertaan'] ?? null)
                    ? trim((string) $data['alasan_ketidakikutsertaan'])
                    : null,
                'pencatat_id' => $user->id,
            ],
        );

        $record->load('kelas:id,nama');

        return response()->json([
            'message' => 'Presensi ibadah berhasil disimpan.',
            'item' => [
                'id' => $record->id,
                'tanggal' => $record->tanggal->format('Y-m-d'),
                'kelas_id' => $record->kelas_id,
                'kelas_nama' => $record->kelas->nama ?? '-',
                'jenis' => $record->jenis,
                'jenis_label' => KegiatanIbadahSiswa::JENIS[$record->jenis] ?? $record->jenis,
                'jumlah_siswa' => $record->jumlah_siswa,
                'jumlah_ikut' => $record->jumlah_ikut,
                'alasan_ketidakikutsertaan' => $record->alasan_ketidakikutsertaan,
            ],
        ]);
    }

    public function tiadakan(Request $request, PresensiIbadahService $ibadahService): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jenis' => ['required', 'string', 'max:40'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        abort_unless(AksesHarian::piket($user, (string) $data['tanggal']), 403);

        $pengecualian = $ibadahService->tiadakan(
            $user,
            (string) $data['tanggal'],
            (string) $data['jenis'],
            $data['keterangan'] ?? null,
        );

        return response()->json([
            'message' => 'Sesi ibadah ditandai ditiadakan pada tanggal ini.',
            'keterangan' => $pengecualian->keterangan,
        ]);
    }

    public function aktifkanKembali(Request $request, PresensiIbadahService $ibadahService): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jenis' => ['required', 'string', 'max:40'],
        ]);

        abort_unless(AksesHarian::piket($user, (string) $data['tanggal']), 403);

        $ibadahService->aktifkanKembali((string) $data['tanggal'], (string) $data['jenis']);

        return response()->json([
            'message' => 'Sesi ibadah diaktifkan kembali.',
        ]);
    }

    public function siswaIndex(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'kelas_id' => ['required', 'integer', 'exists:kelas,id'],
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'jenis' => ['nullable', 'string', 'max:40'],
        ]);

        $tanggal = (string) ($data['tanggal'] ?? AksesHarian::hariIni());
        $kelas = Kelas::query()->findOrFail((int) $data['kelas_id']);
        abort_unless(AksesHarian::kelas($user, $kelas, $tanggal), 403);
        $jenis = (string) ($data['jenis'] ?? 'sholat_berjamaah');
        $tahun = AksesHarian::tahun($tanggal);

        $saved = PresensiIbadahSiswa::query()
            ->where('kelas_id', (int) $data['kelas_id'])
            ->whereDate('tanggal', $tanggal)
            ->where('jenis', $jenis)
            ->get()
            ->keyBy('siswa_id');

        $siswa = Siswa::query()
            ->anggotaKelas((int) $data['kelas_id'], $tahun->id)
            ->orderBy('nama_lengkap')
            ->get()
            ->map(function (Siswa $item) use ($saved): array {
                $row = $saved->get($item->id);

                return [
                    'siswa_id' => $item->id,
                    'nis' => $item->nis,
                    'nama' => $item->nama_lengkap,
                    'status' => $row?->status,
                    'waktu_tap' => $row?->waktu_tap,
                    'catatan' => $row?->catatan,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'tanggal' => $tanggal,
            'jenis' => $jenis,
            'status_opsi' => PresensiIbadahSiswa::STATUS,
            'siswa' => $siswa,
        ]);
    }

    public function siswaStore(Request $request, PresensiIbadahService $ibadahService): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $data = $request->validate([
            'kelas_id' => ['required', 'integer', 'exists:kelas,id'],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'jenis' => ['required', 'string', 'max:40'],
            'baris' => ['required', 'array', 'min:1'],
            'baris.*.siswa_id' => ['required', 'integer', 'exists:siswas,id'],
            'baris.*.status' => ['required', 'string', Rule::in(array_keys(PresensiIbadahSiswa::STATUS))],
            'baris.*.catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $tanggal = (string) $data['tanggal'];
        $kelas = Kelas::query()->findOrFail((int) $data['kelas_id']);
        abort_unless(AksesHarian::kelas($user, $kelas, $tanggal), 403);
        $jenis = (string) $data['jenis'];
        $sesi = $ibadahService->sesiAktif($tanggal, $jenis);
        if (! $sesi['aktif']) {
            return response()->json([
                'message' => $sesi['alasan'] ?? 'Sesi ibadah tidak aktif pada tanggal ini.',
            ], 422);
        }

        $tahun = AksesHarian::tahun($tanggal);
        $kelasId = (int) $data['kelas_id'];

        DB::transaction(function () use ($data, $tahun, $kelasId, $tanggal, $jenis, $user, $ibadahService): void {
            foreach ($data['baris'] as $row) {
                PresensiIbadahSiswa::query()->updateOrCreate(
                    [
                        'tanggal' => $tanggal,
                        'siswa_id' => (int) $row['siswa_id'],
                        'jenis' => $jenis,
                    ],
                    [
                        'tahun_ajaran_id' => $tahun->id,
                        'kelas_id' => $kelasId,
                        'status' => (string) $row['status'],
                        'metode' => 'manual',
                        'catatan' => filled($row['catatan'] ?? null) ? trim((string) $row['catatan']) : null,
                        'pencatat_id' => $user->id,
                    ],
                );
            }

            $ibadahService->sinkronKeRekapKelas($kelasId, $tahun->id, $tanggal, $jenis, $user->id);
        });

        return response()->json([
            'message' => 'Presensi ibadah per siswa tersimpan.',
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $record = KegiatanIbadahSiswa::query()->with('kelas')->findOrFail($id);
        abort_unless(
            $record->kelas !== null && AksesHarian::kelas($user, $record->kelas, $record->tanggal->format('Y-m-d')),
            403,
        );
        $record->delete();

        return response()->json([
            'message' => 'Catatan presensi ibadah dihapus.',
        ]);
    }
}
