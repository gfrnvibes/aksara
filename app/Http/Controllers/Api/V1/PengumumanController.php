<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\Pengumuman;
use App\Models\User;
use App\Services\AI\PenyusunPengumumanGemini;
use App\Services\Gemini\KlienGemini;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

class PengumumanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $role = $user->siswa_id !== null ? 'siswa' : 'guru';

        $items = Pengumuman::query()
            ->with('pembuat')
            ->aktifUntuk($role)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->map(fn (Pengumuman $p): array => [
                'id' => $p->id,
                'judul' => $p->judul,
                'isi' => $p->isi,
                'tujuan' => $p->tujuan,
                'tujuan_label' => Pengumuman::TUJUAN[$p->tujuan] ?? ucfirst($p->tujuan),
                'tanggal_mulai' => $p->tanggal_mulai?->format('Y-m-d'),
                'tanggal_selesai' => $p->tanggal_selesai?->format('Y-m-d'),
                'pembuat' => $p->pembuat?->name,
                'created_at' => $p->created_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i'),
            ])
            ->all();

        return response()->json([
            'pengumuman' => $items,
        ]);
    }

    public function kelolaIndex(Request $request): JsonResponse
    {
        $user = $this->authorizedManager($request);
        $kelolaSemua = $this->bolehKelolaSemua($user);

        $items = Pengumuman::query()
            ->with('pembuat:id,name')
            ->when(! $kelolaSemua, fn ($q) => $q->where('pembuat_id', $user->id))
            ->orderByDesc('created_at')
            ->limit(40)
            ->get()
            ->map(fn (Pengumuman $p): array => $this->formatItem($p))
            ->values()
            ->all();

        return response()->json([
            'gemini_aktif' => KlienGemini::aktif(),
            'tujuan_opsi' => Pengumuman::TUJUAN,
            'pengumuman' => $items,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->authorizedManager($request);

        $data = $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string', 'max:10000'],
            'tujuan' => ['required', 'string', Rule::in(array_keys(Pengumuman::TUJUAN))],
            'is_aktif' => ['nullable', 'boolean'],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tanggal_mulai'],
        ]);

        $record = Pengumuman::query()->create([
            'judul' => trim((string) $data['judul']),
            'isi' => trim((string) $data['isi']),
            'tujuan' => (string) $data['tujuan'],
            'is_aktif' => (bool) ($data['is_aktif'] ?? true),
            'tanggal_mulai' => $data['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $data['tanggal_selesai'] ?? null,
            'pembuat_id' => $user->id,
        ]);

        $record->load('pembuat:id,name');

        return response()->json([
            'message' => 'Pengumuman berhasil diterbitkan.',
            'item' => $this->formatItem($record),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $user = $this->authorizedManager($request);
        $record = Pengumuman::query()->findOrFail($id);

        if (! $this->bolehKelolaSemua($user)) {
            abort_unless($record->pembuat_id === $user->id, 403);
        }

        $data = $request->validate([
            'judul' => ['required', 'string', 'max:255'],
            'isi' => ['required', 'string', 'max:10000'],
            'tujuan' => ['required', 'string', Rule::in(array_keys(Pengumuman::TUJUAN))],
            'is_aktif' => ['nullable', 'boolean'],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_selesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tanggal_mulai'],
        ]);

        $record->update([
            'judul' => trim((string) $data['judul']),
            'isi' => trim((string) $data['isi']),
            'tujuan' => (string) $data['tujuan'],
            'is_aktif' => (bool) ($data['is_aktif'] ?? true),
            'tanggal_mulai' => $data['tanggal_mulai'] ?? null,
            'tanggal_selesai' => $data['tanggal_selesai'] ?? null,
        ]);

        $record->load('pembuat:id,name');

        return response()->json([
            'message' => 'Pengumuman diperbarui.',
            'item' => $this->formatItem($record),
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $user = $this->authorizedManager($request);
        $record = Pengumuman::query()->findOrFail($id);

        if (! $this->bolehKelolaSemua($user)) {
            abort_unless($record->pembuat_id === $user->id, 403);
        }

        $record->delete();

        return response()->json([
            'message' => 'Pengumuman dihapus.',
        ]);
    }

    public function susunAi(Request $request, PenyusunPengumumanGemini $penyusun): JsonResponse
    {
        $user = $this->authorizedManager($request);

        if (! KlienGemini::aktif()) {
            return response()->json([
                'message' => 'Fitur Gemini AI belum aktif di server.',
            ], 422);
        }

        $data = $request->validate([
            'prompt' => ['required', 'string', 'max:2000'],
            'tujuan' => ['nullable', 'string', Rule::in(array_keys(Pengumuman::TUJUAN))],
        ]);

        try {
            $draf = $penyusun->susun(
                $user->id,
                (string) $data['prompt'],
                (string) ($data['tujuan'] ?? 'semua'),
            );
        } catch (Throwable $e) {
            return response()->json([
                'message' => KlienGemini::alasanGagal($e),
            ], 422);
        }

        return response()->json([
            'draf' => $draf,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatItem(Pengumuman $p): array
    {
        return [
            'id' => $p->id,
            'judul' => $p->judul,
            'isi' => $p->isi,
            'tujuan' => $p->tujuan,
            'tujuan_label' => Pengumuman::TUJUAN[$p->tujuan] ?? ucfirst($p->tujuan),
            'is_aktif' => $p->is_aktif,
            'tanggal_mulai' => $p->tanggal_mulai?->format('Y-m-d'),
            'tanggal_selesai' => $p->tanggal_selesai?->format('Y-m-d'),
            'pembuat' => $p->pembuat?->name,
            'created_at' => $p->created_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i'),
        ];
    }

    protected function bolehKelolaSemua(User $user): bool
    {
        return $user->hasAnyRole(['super_admin', 'kepala_madrasah', 'tata_usaha', 'operator']);
    }

    protected function authorizedManager(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->gtk !== null && $user->gtk->is_aktif, 403);

        $isWaliKelas = $user->hasRole('wali_kelas')
            || Kelas::query()->aktif()->where('wali_kelas_id', $user->gtk->id)->exists();

        abort_unless($this->bolehKelolaSemua($user) || $isWaliKelas, 403);

        return $user;
    }
}
