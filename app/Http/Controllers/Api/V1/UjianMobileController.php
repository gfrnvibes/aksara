<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Semester;
use App\Http\Controllers\Controller;
use App\Models\KegiatanUjian;
use App\Models\Kelas;
use App\Models\LjkTemplate;
use App\Models\MataPelajaran;
use App\Models\PembagianMengajar;
use App\Models\PenempatanUjian;
use App\Models\PesertaUjian;
use App\Models\Siswa;
use App\Models\Soal;
use App\Models\TahunAjaran;
use App\Models\Ujian;
use App\Services\Cbt\EkstraktorKunciAi;
use App\Services\Cbt\PenilaianUjian;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class UjianMobileController extends Controller
{
    public function opsi(Request $request): JsonResponse
    {
        $tahunAktif = TahunAjaran::query()->where('is_aktif', true)->first();
        $user = $request->user();
        $semuaAkses = $user?->can('Create:Ujian') ?? false;

        $pembagian = $user?->gtk !== null
            ? PembagianMengajar::query()
                ->milik($user->gtk, $tahunAktif->id ?? 0)
                ->with(['mataPelajaran:id,nama', 'kelas:id,nama,tingkat'])
                ->get()
            : collect();

        if (! $semuaAkses && $pembagian->isNotEmpty()) {
            $mataPelajaran = $pembagian->pluck('mataPelajaran')->unique('id')->sortBy('nama')->values()
                ->map(fn ($m): array => ['id' => $m->id, 'nama' => $m->nama]);
            $kelas = $pembagian->pluck('kelas')->unique('id')->sortBy(['tingkat', 'nama'])->values()
                ->map(fn ($k): array => ['id' => $k->id, 'nama' => $k->nama, 'tingkat' => $k->tingkat]);
        } else {
            $mataPelajaran = MataPelajaran::query()->orderBy('nama')->get(['id', 'nama']);
            $kelas = Kelas::query()->where('is_aktif', true)->orderBy('tingkat')->orderBy('nama')->get(['id', 'nama', 'tingkat']);
        }

        $penugasan = $pembagian->map(fn (PembagianMengajar $p): array => [
            'mata_pelajaran_id' => $p->mata_pelajaran_id,
            'kelas_id' => $p->kelas_id,
            'tingkat' => $p->kelas->tingkat,
        ])->values();

        return response()->json([
            'tahun_ajaran' => $tahunAktif ? [
                'id' => $tahunAktif->id,
                'nama' => $tahunAktif->nama,
            ] : null,
            'semester_default' => Semester::berdasarkanTanggal(now())->value,
            'mata_pelajaran' => $mataPelajaran,
            'kelas' => $kelas,
            'penugasan' => $penugasan,
            'kegiatan_ujian' => KegiatanUjian::query()->orderByDesc('id')->limit(20)->get(['id', 'nama', 'tahun_ajaran_id', 'semester']),
            'ljk_templates' => LjkTemplate::query()->orderBy('jenis')->orderBy('nama')->get(['id', 'nama', 'jenis', 'konfigurasi']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $tahunAktifId = TahunAjaran::query()->where('is_aktif', true)->value('id');
        $user = $request->user();
        $semuaAkses = $user?->can('ViewAny:Ujian') ?? false;

        $query = Ujian::query()
            ->with(['mataPelajaran:id,nama', 'tahunAjaran:id,nama', 'kegiatanUjian:id,tanggal_mulai,tanggal_selesai']);

        if (! $semuaAkses && $user?->gtk !== null) {
            $mapelIds = PembagianMengajar::query()
                ->milik($user->gtk, $tahunAktifId ?? 0)
                ->pluck('mata_pelajaran_id')
                ->unique()
                ->all();

            $query->where(function ($q) use ($mapelIds, $user): void {
                $q->where('user_id', $user->id);
                if ($mapelIds !== []) {
                    $q->orWhereIn('mata_pelajaran_id', $mapelIds);
                }
            });
        }

        $ujians = $query
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(function (Ujian $ujian) use ($tahunAktifId): array {
                $rekap = PenilaianUjian::rekapKelulusan($ujian);
                $kegiatan = $ujian->kegiatanUjian;
                $sedangBerlangsung = $ujian->tahun_ajaran_id === $tahunAktifId && (
                    ($kegiatan !== null && $kegiatan->tanggal_mulai !== null && $kegiatan->tanggal_selesai !== null
                        && now()->betweenIncluded($kegiatan->tanggal_mulai->startOfDay(), $kegiatan->tanggal_selesai->endOfDay()))
                    || ($ujian->tanggal !== null && $ujian->tanggal->betweenIncluded(today()->subDays(7), today()->addDays(14)))
                    || $rekap['belum_dinilai'] > 0
                );

                return [
                    'id' => $ujian->id,
                    'nama' => $ujian->nama,
                    'sumber_soal' => $ujian->sumber_soal,
                    'mata_pelajaran' => $ujian->mataPelajaran->nama,
                    'mata_pelajaran_id' => $ujian->mata_pelajaran_id,
                    'tingkat' => $ujian->tingkat,
                    'tanggal' => $ujian->tanggal?->toDateString(),
                    'kkm' => $ujian->kkm,
                    'status_kunci' => $ujian->status_kunci,
                    'jumlah_soal' => $ujian->isMgmp() ? count($ujian->struktur_soal ?? []) : $ujian->butir()->count(),
                    'is_aktif' => $sedangBerlangsung,
                    'rekap' => $rekap,
                ];
            })
            ->sortByDesc('is_aktif')
            ->values();

        return response()->json(['data' => $ujians]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'sumber_soal' => ['nullable', Rule::in([Ujian::SUMBER_BANK_SOAL, Ujian::SUMBER_MGMP])],
            'tahun_ajaran_id' => ['nullable', 'exists:tahun_ajarans,id'],
            'kegiatan_ujian_id' => ['nullable', 'exists:kegiatan_ujians,id'],
            'semester' => ['nullable', 'integer', Rule::in([1, 2])],
            'mata_pelajaran_id' => ['required', 'exists:mata_pelajarans,id'],
            'tingkat' => ['required', 'integer', 'min:1', 'max:12'],
            'tanggal' => ['nullable', 'date'],
            'durasi_menit' => ['nullable', 'integer', 'min:5', 'max:300'],
            'kkm' => ['nullable', 'integer', 'min:0', 'max:100'],
            'struktur_soal' => ['nullable', 'array'],
            'struktur_soal.*.nomor' => ['required_with:struktur_soal', 'integer', 'min:1'],
            'struktur_soal.*.jenis' => ['required_with:struktur_soal', 'string'],
            'struktur_soal.*.bobot' => ['nullable', 'integer', 'min:1', 'max:100'],
            'struktur_soal.*.jumlah_opsi' => ['nullable', 'integer', 'min:0', 'max:10'],
        ]);

        $tahunAjaranId = $data['tahun_ajaran_id'] ?? TahunAjaran::query()->where('is_aktif', true)->value('id');
        abort_if($tahunAjaranId === null, 422, 'Tahun ajaran aktif tidak ditemukan.');

        $ujian = Ujian::query()->create([
            'nama' => $data['nama'],
            'sumber_soal' => $data['sumber_soal'] ?? Ujian::SUMBER_MGMP,
            'tahun_ajaran_id' => $tahunAjaranId,
            'kegiatan_ujian_id' => $data['kegiatan_ujian_id'] ?? null,
            'semester' => $data['semester'] ?? Semester::berdasarkanTanggal(now())->value,
            'mata_pelajaran_id' => $data['mata_pelajaran_id'],
            'tingkat' => $data['tingkat'],
            'tanggal' => $data['tanggal'] ?? now()->toDateString(),
            'durasi_menit' => $data['durasi_menit'] ?? 90,
            'jumlah_paket' => 1,
            'kkm' => $data['kkm'] ?? 75,
            'struktur_soal' => $data['struktur_soal'] ?? null,
            'status_kunci' => Ujian::KUNCI_BELUM,
            'user_id' => $request->user()?->id,
        ]);

        PenilaianUjian::muatPeserta($ujian);

        return response()->json([
            'data' => $this->detailPayload($ujian),
        ], 201);
    }

    public function show(Ujian $ujian): JsonResponse
    {
        return response()->json([
            'data' => $this->detailPayload($ujian),
        ]);
    }

    public function unggahDokumen(Request $request, Ujian $ujian): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
        ]);

        $path = $request->file('file')->store("ujian/naskah/{$ujian->id}", Soal::disk());
        $ujian->update(['naskah_path' => $path]);

        return response()->json([
            'naskah_path' => $path,
            'message' => 'Dokumen berhasil diunggah.',
        ]);
    }

    public function ekstrakKunci(Request $request, Ujian $ujian, EkstraktorKunciAi $ekstraktor): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['naskah', 'kunci'])],
            'files' => ['nullable', 'array', 'max:10'],
            'files.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
        ]);

        $lampiran = [];

        if ($request->hasFile('files')) {
            foreach ($request->file('files') as $file) {
                $lampiran[] = [
                    'mime_type' => (string) $file->getMimeType(),
                    'data' => base64_encode((string) $file->get()),
                ];
            }
        } elseif ($ujian->naskah_path && Storage::disk(Soal::disk())->exists($ujian->naskah_path)) {
            $disk = Storage::disk(Soal::disk());
            $lampiran[] = [
                'mime_type' => (string) ($disk->mimeType($ujian->naskah_path) ?: 'application/pdf'),
                'data' => base64_encode((string) $disk->get($ujian->naskah_path)),
            ];
        }

        if ($lampiran === []) {
            return response()->json(['message' => 'Unggah file naskah atau foto kunci jawaban terlebih dahulu.'], 422);
        }

        $hasil = $ekstraktor->ekstrak($ujian, $lampiran, (string) ($data['mode'] ?? 'naskah'));

        $ujian->update([
            'struktur_soal' => $ujian->struktur_soal ?: $hasil['struktur_soal'],
            'kunci_jawaban' => $hasil['kunci_jawaban'],
            'status_kunci' => Ujian::KUNCI_DRAF_AI,
        ]);

        return response()->json([
            'struktur_soal' => $ujian->struktur_soal,
            'kunci_jawaban' => $ujian->kunci_jawaban,
            'catatan' => $hasil['catatan'],
            'status_kunci' => $ujian->status_kunci,
        ]);
    }

    public function simpanKunci(Request $request, Ujian $ujian): JsonResponse
    {
        $data = $request->validate([
            'kkm' => ['nullable', 'integer', 'min:0', 'max:100'],
            'struktur_soal' => ['nullable', 'array'],
            'kunci_jawaban' => ['required', 'array'],
        ]);

        $ujian->update([
            'kkm' => $data['kkm'] ?? $ujian->kkm,
            'struktur_soal' => $data['struktur_soal'] ?? $ujian->struktur_soal,
            'kunci_jawaban' => $data['kunci_jawaban'],
            'status_kunci' => Ujian::KUNCI_TERVERIFIKASI,
        ]);

        PenilaianUjian::nilaiUlang($ujian);

        return response()->json([
            'data' => $this->detailPayload($ujian->fresh()),
            'message' => 'Kunci jawaban disahkan dan nilai peserta diperbarui.',
        ]);
    }

    public function peserta(Ujian $ujian): JsonResponse
    {
        if ($ujian->peserta()->doesntExist()) {
            PenilaianUjian::muatPeserta($ujian);
        }

        $penempatan = $ujian->kegiatanUjian?->penempatan()->pluck('nomor_peserta', 'siswa_id') ?? collect();

        $rows = $ujian->peserta()
            ->with(['siswa:id,nis,nama_lengkap', 'kelas:id,nama'])
            ->orderBy('kelas_id')
            ->get()
            ->map(fn (PesertaUjian $p): array => [
                'id' => $p->id,
                'siswa_id' => $p->siswa_id,
                'nis' => $p->siswa->nis,
                'nama_lengkap' => $p->siswa->nama_lengkap,
                'kelas_id' => $p->kelas_id,
                'kelas' => $p->kelas?->nama,
                'nomor_peserta' => $penempatan[$p->siswa_id] ?? $p->siswa->nis,
                'paket' => $p->paket,
                'nilai' => $p->nilai !== null ? (float) $p->nilai : null,
                'status_kelulusan' => $p->status_kelulusan,
                'scanned_at' => $p->scanned_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $rows]);
    }

    public function scanLjk(Request $request, Ujian $ujian, EkstraktorKunciAi $ekstraktor): JsonResponse
    {
        $data = $request->validate([
            'mode' => ['nullable', Rule::in(['omr', 'fallback_ai'])],
            'preview_only' => ['nullable', 'boolean'],
            'siswa_id' => ['nullable', 'integer', 'exists:siswas,id'],
            'nomor_peserta' => ['nullable', 'string'],
            'paket' => ['nullable', 'string', 'size:1'],
            'jawaban' => ['nullable', 'array'],
            'scan_metadata' => ['nullable', 'array'],
            'foto_ljk' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $mode = $data['mode'] ?? 'omr';
        $jawaban = $data['jawaban'] ?? [];
        $scanMeta = $data['scan_metadata'] ?? [];
        $ljkPath = null;

        if ($request->hasFile('foto_ljk')) {
            $ljkFile = $request->file('foto_ljk');
            $ljkPath = $ljkFile->store("ujian/ljk/{$ujian->id}", Soal::disk());

            if ($mode === 'fallback_ai') {
                $hasilAi = $ekstraktor->bacaLjkDenganAi(
                    $ujian,
                    (string) $ljkFile->getMimeType(),
                    base64_encode((string) $ljkFile->get()),
                );

                $jawaban = $hasilAi['jawaban'];
                $scanMeta = [...$scanMeta, 'mode_ljk' => 'fallback_ai', 'ragu_nomor' => $hasilAi['ragu_nomor']];

                if (! empty($data['preview_only'])) {
                    return response()->json([
                        'preview' => true,
                        'nomor_peserta' => $hasilAi['nomor_peserta'],
                        'nama_siswa' => $hasilAi['nama_siswa'],
                        'jawaban' => $jawaban,
                        'ragu_nomor' => $hasilAi['ragu_nomor'],
                    ]);
                }

                $data['nomor_peserta'] ??= $hasilAi['nomor_peserta'];
            }
        }

        $siswaId = $data['siswa_id'] ?? $this->cariSiswaId($ujian, $data['nomor_peserta'] ?? null);

        if ($siswaId === null) {
            return response()->json(['message' => 'Siswa tidak ditemukan dari QR atau Nomor Peserta. Pilih siswa secara manual.'], 422);
        }

        $siswa = Siswa::query()->findOrFail((int) $siswaId);
        $peserta = PesertaUjian::query()->firstOrCreate(
            ['ujian_id' => $ujian->id, 'siswa_id' => $siswa->id],
            [
                'kelas_id' => $siswa->kelas_id,
                'paket' => strtoupper((string) ($data['paket'] ?? 'A')),
            ],
        );

        $peserta->update([
            'jawaban' => $jawaban,
            'ljk_image_path' => $ljkPath ?? $peserta->ljk_image_path,
            'scan_metadata' => $scanMeta !== [] ? $scanMeta : $peserta->scan_metadata,
            'scanned_at' => now(),
            'scanned_by' => $request->user()?->id,
        ]);

        PenilaianUjian::nilaiUlang($ujian, $peserta);
        $peserta->refresh();

        return response()->json([
            'peserta' => [
                'id' => $peserta->id,
                'siswa_id' => $peserta->siswa_id,
                'nama_lengkap' => $siswa->nama_lengkap,
                'nis' => $siswa->nis,
                'kelas' => $peserta->kelas?->nama,
                'nilai' => $peserta->nilai !== null ? (float) $peserta->nilai : null,
                'kkm' => $ujian->kkm,
                'status_kelulusan' => $peserta->status_kelulusan,
                'skor' => $peserta->skor,
                'jawaban' => $peserta->jawaban,
            ],
            'rekap' => PenilaianUjian::rekapKelulusan($ujian),
        ]);
    }

    public function hasil(Request $request, Ujian $ujian): JsonResponse
    {
        $status = $request->query('status');
        $kelasId = $request->query('kelas_id');

        $query = $ujian->peserta()->with(['siswa:id,nis,nama_lengkap', 'kelas:id,nama']);

        if (in_array($status, [PesertaUjian::STATUS_LULUS, PesertaUjian::STATUS_REMEDIAL], true)) {
            $query->where('status_kelulusan', $status);
        }

        if (filled($kelasId)) {
            $query->where('kelas_id', (int) $kelasId);
        }

        $peserta = $query->orderByDesc('nilai')->get()->map(fn (PesertaUjian $p): array => [
            'id' => $p->id,
            'siswa_id' => $p->siswa_id,
            'nis' => $p->siswa->nis,
            'nama_lengkap' => $p->siswa->nama_lengkap,
            'kelas_id' => $p->kelas_id,
            'kelas' => $p->kelas?->nama,
            'nilai' => $p->nilai !== null ? (float) $p->nilai : null,
            'status_kelulusan' => $p->status_kelulusan,
            'scanned_at' => $p->scanned_at?->toIso8601String(),
        ]);

        return response()->json([
            'rekap' => PenilaianUjian::rekapKelulusan($ujian),
            'data' => $peserta,
        ]);
    }

    public function simpanTemplateLjk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:255'],
            'jenis' => ['nullable', Rule::in([LjkTemplate::JENIS_AKSARA, LjkTemplate::JENIS_MGMP_UMUM])],
            'konfigurasi' => ['required', 'array'],
            'is_publik' => ['nullable', 'boolean'],
        ]);

        $template = LjkTemplate::query()->create([
            'nama' => $data['nama'],
            'jenis' => $data['jenis'] ?? LjkTemplate::JENIS_MGMP_UMUM,
            'konfigurasi' => $data['konfigurasi'],
            'user_id' => $request->user()?->id,
            'is_publik' => $data['is_publik'] ?? true,
        ]);

        return response()->json(['data' => $template], 201);
    }

    public function sinkronRemedial(Request $request, Ujian $ujian): JsonResponse
    {
        $gtk = $request->user()?->gtk;
        abort_if($gtk === null, 403, 'Akun tidak terhubung dengan data GTK.');

        $jumlahKelas = PenilaianUjian::sinkronRemedial($ujian, $gtk->id);

        return response()->json([
            'jumlah_kelas' => $jumlahKelas,
            'message' => $jumlahKelas > 0
                ? "Data remedial untuk {$jumlahKelas} kelas berhasil disinkronkan."
                : 'Tidak ada siswa remedial yang perlu disinkronkan.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function detailPayload(Ujian $ujian): array
    {
        $ujian->loadMissing(['mataPelajaran:id,nama', 'tahunAjaran:id,nama']);

        return [
            'id' => $ujian->id,
            'nama' => $ujian->nama,
            'sumber_soal' => $ujian->sumber_soal,
            'mata_pelajaran_id' => $ujian->mata_pelajaran_id,
            'mata_pelajaran' => $ujian->mataPelajaran->nama,
            'tahun_ajaran' => $ujian->tahunAjaran->nama,
            'tingkat' => $ujian->tingkat,
            'kkm' => $ujian->kkm,
            'struktur_soal' => $ujian->struktur_soal ?? [],
            'kunci_jawaban' => $ujian->kunci_jawaban ?? [],
            'status_kunci' => $ujian->status_kunci,
            'naskah_path' => $ujian->naskah_path,
            'rekap' => PenilaianUjian::rekapKelulusan($ujian),
        ];
    }

    protected function cariSiswaId(Ujian $ujian, ?string $nomorPeserta): ?int
    {
        if (blank($nomorPeserta)) {
            return null;
        }

        $nomor = trim($nomorPeserta);

        if ($ujian->kegiatan_ujian_id !== null) {
            $penempatan = PenempatanUjian::query()
                ->where('kegiatan_ujian_id', $ujian->kegiatan_ujian_id)
                ->where('nomor_peserta', $nomor)
                ->value('siswa_id');

            if ($penempatan !== null) {
                return (int) $penempatan;
            }
        }

        $siswaId = Siswa::query()
            ->where('nis', $nomor)
            ->orWhere('nisn', $nomor)
            ->value('id');

        return $siswaId !== null ? (int) $siswaId : null;
    }
}
