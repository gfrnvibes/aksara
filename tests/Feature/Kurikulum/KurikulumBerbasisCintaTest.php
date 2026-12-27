<?php

use App\Enums\Kurikulum;
use App\Models\TahunAjaran;
use App\Services\GeminiKurikulumService;
use App\Services\Kurikulum\SkemaMerdeka;

it('supports Kurikulum Merdeka Berbasis Cinta using SkemaMerdeka and Panca Cinta pillars', function () {
    expect(Kurikulum::MerdekaKbc->getLabel())->toBe('Kurikulum Merdeka Berbasis Cinta (KBC)')
        ->and(Kurikulum::MerdekaKbc->isBerbasisCinta())->toBeTrue()
        ->and(Kurikulum::Merdeka->isBerbasisCinta())->toBeFalse()
        ->and(Kurikulum::MerdekaKbc->skema())->toBeInstanceOf(SkemaMerdeka::class)
        ->and(Kurikulum::pancaCinta())->toHaveCount(5);
});

it('detects active KBC curriculum on TahunAjaran and injects Panca Cinta into fallback Modul Ajar', function () {
    $tahunKbc = TahunAjaran::factory()->create([
        'kurikulum' => Kurikulum::MerdekaKbc,
        'is_aktif' => true,
    ]);

    expect($tahunKbc->isBerbasisCinta())->toBeTrue()
        ->and(TahunAjaran::skemaUntuk($tahunKbc->id))->toBeInstanceOf(SkemaMerdeka::class);

    $service = app(GeminiKurikulumService::class);
    $konteks = $service->konteksKurikulumPrompt(Kurikulum::MerdekaKbc);
    expect($konteks)->toContain('Panca Cinta')->toContain('6077');

    $modul = $service->drafStandarModulAjar(
        [
            'tahun_ajaran_id' => $tahunKbc->id,
            'model_pembelajaran' => 'deep_learning',
            'mata_pelajaran' => 'Basa Sunda',
            'kelas' => 'VII',
            'fase' => 'D',
        ],
        ['kode_tp' => '1.1', 'semester' => 1, 'alokasi_jp' => 4, 'materi_pokok' => 'Paguneman'],
        2,
    );

    expect($modul['profil_p5ra'][0]['dimensi'])->toStartWith('Panca Cinta:')
        ->and($modul['model_metode']['model'])->toContain('Deep Learning')
        ->and($modul['kegiatan_pembelajaran'][0]['inti'][0])->toContain('Memahami (Mindful)');

    $modulPbl = $service->drafStandarModulAjar(
        [
            'tahun_ajaran_id' => $tahunKbc->id,
            'model_pembelajaran' => 'pbl',
            'mata_pelajaran' => 'Basa Sunda',
            'kelas' => 'VII',
            'fase' => 'D',
        ],
        ['kode_tp' => '1.1', 'semester' => 1, 'alokasi_jp' => 4, 'materi_pokok' => 'Paguneman'],
        2,
    );

    expect($modulPbl['model_metode']['model'])->toBe('Problem Based Learning (PBL)');
});
