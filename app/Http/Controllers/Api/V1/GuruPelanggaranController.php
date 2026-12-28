<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\PelanggaranSiswa;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GuruPelanggaranController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $tahunAktif = TahunAjaran::query()->where('is_aktif', true)->first();

        $kelasId = $request->filled('kelas_id') ? (int) $request->input('kelas_id') : null;
        $kategori = $request->filled('kategori') ? (string) $request->input('kategori') : null;
        $q = trim((string) $request->input('q', ''));

        $query = PelanggaranSiswa::query()
            ->with(['siswa.kelas', 'pencatat'])
            ->when($tahunAktif !== null, fn ($builder) => $builder->where('tahun_ajaran_id', $tahunAktif->id))
            ->when($kelasId !== null, fn ($builder) => $builder->whereHas('siswa', fn ($sq) => $sq->where('kelas_id', $kelasId)))
            ->when(in_array($kategori, ['ringan', 'sedang', 'berat'], true), fn ($builder) => $builder->where('kategori', $kategori))
            ->when($q !== '', function ($builder) use ($q): void {
                $builder->where(function ($sub) use ($q): void {
                    $sub->where('pelanggaran', 'like', "%{$q}%")
                        ->orWhereHas('siswa', fn ($sq) => $sq->where('nama_lengkap', 'like', "%{$q}%")->orWhere('nis', 'like', "%{$q}%"));
                });
            })
            ->orderByDesc('tanggal')
            ->orderByDesc('id');

        $riwayat = $query->limit(100)->get()->map(fn (PelanggaranSiswa $p): array => [
            'id' => $p->id,
            'siswa_id' => $p->siswa_id,
            'siswa_nama' => $p->siswa->nama_lengkap,
            'siswa_nis' => $p->siswa->nis,
            'kelas' => $p->siswa->kelas->nama ?? '-',
            'tanggal' => $p->tanggal->toDateString(),
            'kategori' => $p->kategori,
            'pelanggaran' => $p->pelanggaran,
            'poin' => $p->poin,
            'status' => $p->status,
            'tindak_lanjut' => $p->tindak_lanjut,
            'pencatat' => $p->pencatat->name,
            'milik_sendiri' => $p->pencatat_id === $user->id,
        ])->values()->all();

        $kelasOpsi = Kelas::query()
            ->aktif()
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get(['id', 'nama'])
            ->map(fn (Kelas $k): array => ['id' => $k->id, 'nama' => $k->nama])
            ->values()
            ->all();

        $siswaOpsi = Siswa::query()
            ->aktif()
            ->with('kelas:id,nama')
            ->orderBy('nama_lengkap')
            ->get(['id', 'nis', 'nama_lengkap', 'kelas_id'])
            ->map(fn (Siswa $s): array => [
                'id' => $s->id,
                'nis' => $s->nis,
                'nama' => $s->nama_lengkap,
                'kelas_id' => $s->kelas_id,
                'kelas' => $s->kelas->nama ?? '-',
            ])
            ->values()
            ->all();

        return response()->json([
            'tahun_ajaran' => $tahunAktif?->nama,
            'kelas_opsi' => $kelasOpsi,
            'siswa_opsi' => $siswaOpsi,
            'riwayat' => $riwayat,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $tahunAktif = TahunAjaran::query()->where('is_aktif', true)->first();
        if ($tahunAktif === null) {
            return response()->json(['message' => 'Tahun ajaran aktif belum diatur.'], 422);
        }

        $data = $request->validate([
            'siswa_id' => ['required', 'integer', 'exists:siswas,id'],
            'tanggal' => ['nullable', 'date', 'before_or_equal:today'],
            'kategori' => ['required', Rule::in(['ringan', 'sedang', 'berat'])],
            'pelanggaran' => ['required', 'string', 'max:255'],
            'poin' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'tindak_lanjut' => ['nullable', 'string', 'max:1000'],
        ]);

        $defaultPoin = match ($data['kategori']) {
            'sedang' => 15,
            'berat' => 30,
            default => 5,
        };

        $pelanggaran = PelanggaranSiswa::query()->create([
            'siswa_id' => (int) $data['siswa_id'],
            'tahun_ajaran_id' => $tahunAktif->id,
            'pencatat_id' => $user->id,
            'tanggal' => $data['tanggal'] ?? now('Asia/Jakarta')->toDateString(),
            'kategori' => $data['kategori'],
            'pelanggaran' => trim((string) $data['pelanggaran']),
            'poin' => $data['poin'] ?? $defaultPoin,
            'tindak_lanjut' => filled($data['tindak_lanjut'] ?? null) ? trim((string) $data['tindak_lanjut']) : null,
            'status' => 'proses',
        ]);

        return response()->json([
            'message' => 'Laporan pelanggaran siswa berhasil dicatat.',
            'id' => $pelanggaran->id,
        ], 201);
    }

    public function destroy(Request $request, PelanggaranSiswa $pelanggaranSiswa): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);
        abort_unless($pelanggaranSiswa->pencatat_id === $user->id && $pelanggaranSiswa->status === 'proses', 403);

        $pelanggaranSiswa->delete();

        return response()->json(['message' => 'Laporan pelanggaran dihapus.']);
    }
}
