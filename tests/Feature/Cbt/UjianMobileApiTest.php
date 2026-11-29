<?php

use App\Models\Gtk;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\PembagianMengajar;
use App\Models\PesertaUjian;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\Ujian;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->tahunAjaran = TahunAjaran::factory()->aktif()->create();
    $this->mapel = MataPelajaran::factory()->create(['nama' => 'Matematika']);
    $this->gtk = Gtk::factory()->denganAkun()->create();
    $this->guru = $this->gtk->user;

    $this->kelas = Kelas::factory()->create(['tingkat' => 8, 'is_aktif' => true]);
    $this->siswaLulus = Siswa::factory()->create(['kelas_id' => $this->kelas->id, 'nis' => '2026001', 'nama_lengkap' => 'Ahmad Lulus']);
    $this->siswaRemedial = Siswa::factory()->create(['kelas_id' => $this->kelas->id, 'nis' => '2026002', 'nama_lengkap' => 'Budi Remedial']);

    Sanctum::actingAs($this->guru);
});

it('creates an mgmp exam, extracts key with gemini, grades ljk scans, and classifies pass vs remedial', function () {
    Storage::fake('local');
    config()->set('filesystems.cbt', 'local');
    config()->set('services.gemini.key', 'test-key');
    config()->set('services.gemini.model', 'gemini-2.5-flash');

    // 1. Create MGMP exam with all question kinds (total weight = 1+1+1+1+6 = 10).
    $createRes = $this->postJson('/api/v1/ujian', [
        'nama' => 'ASAS Matematika MGMP',
        'sumber_soal' => 'mgmp',
        'mata_pelajaran_id' => $this->mapel->id,
        'tingkat' => 8,
        'kkm' => 75,
        'struktur_soal' => [
            ['nomor' => 1, 'jenis' => 'pg', 'bobot' => 1, 'jumlah_opsi' => 4],
            ['nomor' => 2, 'jenis' => 'pg_kompleks', 'bobot' => 1, 'jumlah_opsi' => 4],
            ['nomor' => 3, 'jenis' => 'benar_salah', 'bobot' => 1, 'jumlah_opsi' => 2],
            ['nomor' => 4, 'jenis' => 'menjodohkan', 'bobot' => 1, 'jumlah_opsi' => 3],
            ['nomor' => 5, 'jenis' => 'esai', 'bobot' => 6, 'jumlah_opsi' => 0],
        ],
    ]);

    $createRes->assertCreated();
    $ujianId = $createRes->json('data.id');

    // 2. Extract draft key from MGMP paper via mocked Gemini multimodal API.
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [[
                'content' => [
                    'parts' => [[
                        'text' => json_encode([
                            'butir' => [
                                ['nomor' => 1, 'jenis' => 'pg', 'kunci' => 'B', 'jumlah_opsi' => 4],
                                ['nomor' => 2, 'jenis' => 'pg_kompleks', 'kunci' => 'AC', 'jumlah_opsi' => 4],
                                ['nomor' => 3, 'jenis' => 'benar_salah', 'kunci' => 'BS', 'jumlah_opsi' => 2],
                                ['nomor' => 4, 'jenis' => 'menjodohkan', 'kunci' => 'CAB', 'jumlah_opsi' => 3],
                                ['nomor' => 5, 'jenis' => 'esai', 'kunci' => 'Langkah penyelesaian benar', 'jumlah_opsi' => 0],
                            ],
                        ]),
                    ]],
                ],
            ]],
        ]),
    ]);

    $extractRes = $this->post('/api/v1/ujian/'.$ujianId.'/ekstrak-kunci', [
        'mode' => 'naskah',
        'files' => [UploadedFile::fake()->create('naskah-mgmp.pdf', 100, 'application/pdf')],
    ]);

    $extractRes->assertOk()
        ->assertJsonPath('status_kunci', Ujian::KUNCI_DRAF_AI)
        ->assertJsonPath('kunci_jawaban.1', 'B')
        ->assertJsonPath('kunci_jawaban.2', 'AC');

    // 3. Teacher verifies the key.
    $this->putJson("/api/v1/ujian/{$ujianId}/kunci", [
        'kkm' => 75,
        'kunci_jawaban' => [
            '1' => 'B',
            '2' => 'AC',
            '3' => 'BS',
            '4' => 'CAB',
            '5' => 'Pedoman esai',
        ],
    ])->assertOk()->assertJsonPath('data.status_kunci', Ujian::KUNCI_TERVERIFIKASI);

    // 4. Scan LJK for student who passes (8/10 = 80 >= 75).
    $scanPass = $this->postJson("/api/v1/ujian/{$ujianId}/scan-ljk", [
        'mode' => 'omr',
        'siswa_id' => $this->siswaLulus->id,
        'jawaban' => [
            '1' => 'B',
            '2' => 'AC',
            '3' => 'BS',
            '4' => 'CAB',
            '5' => 4,
        ],
    ]);

    $scanPass->assertOk()
        ->assertJsonPath('peserta.nilai', 80)
        ->assertJsonPath('peserta.status_kelulusan', PesertaUjian::STATUS_LULUS);

    // 5. Scan LJK for student who needs remedial (2/10 = 20 < 75).
    $scanFail = $this->postJson("/api/v1/ujian/{$ujianId}/scan-ljk", [
        'mode' => 'omr',
        'nomor_peserta' => '2026002',
        'jawaban' => [
            '1' => 'A',
            '2' => 'AC',
            '3' => 'SS',
            '4' => 'ABC',
            '5' => 1,
        ],
    ]);

    $scanFail->assertOk()
        ->assertJsonPath('peserta.status_kelulusan', PesertaUjian::STATUS_REMEDIAL);

    // 6. Filter hasil by remedial.
    $this->getJson("/api/v1/ujian/{$ujianId}/hasil?status=remedial")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.siswa_id', $this->siswaRemedial->id)
        ->assertJsonPath('rekap.lulus', 1)
        ->assertJsonPath('rekap.remedial', 1);

    // 7. Sync remedial creates KegiatanRemedial record.
    $this->postJson("/api/v1/ujian/{$ujianId}/sinkron-remedial")
        ->assertOk()
        ->assertJsonPath('jumlah_kelas', 1);
});

it('scopes subjects, classes, and active exams to the logged-in teacher', function () {
    $mapelLain = MataPelajaran::factory()->create(['nama' => 'Bahasa Inggris']);
    $kelasLain = Kelas::factory()->create(['tingkat' => 9, 'is_aktif' => true]);

    PembagianMengajar::factory()
        ->for($this->tahunAjaran)
        ->for($this->mapel)
        ->for($this->kelas)
        ->for($this->gtk)
        ->create();

    Ujian::factory()->for($this->tahunAjaran)->for($this->mapel)->create([
        'nama' => 'Ujian Mapel Guru',
        'tingkat' => 8,
        'tanggal' => now()->toDateString(),
    ]);
    Ujian::factory()->for($this->tahunAjaran)->for($mapelLain)->create([
        'nama' => 'Ujian Mapel Lain',
        'tingkat' => 9,
        'tanggal' => now()->toDateString(),
    ]);

    $this->getJson('/api/v1/ujian/opsi')
        ->assertOk()
        ->assertJsonCount(1, 'mata_pelajaran')
        ->assertJsonPath('mata_pelajaran.0.id', $this->mapel->id)
        ->assertJsonCount(1, 'kelas')
        ->assertJsonPath('kelas.0.id', $this->kelas->id);

    $this->getJson('/api/v1/ujian')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.nama', 'Ujian Mapel Guru')
        ->assertJsonPath('data.0.is_aktif', true);
});
