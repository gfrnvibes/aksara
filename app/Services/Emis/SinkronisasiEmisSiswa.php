<?php

namespace App\Services\Emis;

use App\Enums\JenisKelamin;
use App\Enums\JenisMutasi;
use App\Enums\JenisOrangTua;
use App\Enums\StatusSiswa;
use App\Models\Kelas;
use App\Models\MutasiSiswa;
use App\Models\OrangTua;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;

class SinkronisasiEmisSiswa
{
    /**
     * Analisis satu atau lebih file Excel export Daftar Siswa EMIS dan hasilkan pratinjau diff terhadap database Aksara.
     *
     * @param  string|list<string>  $filePaths
     * @return array{
     *     total_baris: int,
     *     sheet_terbaca: list<string>,
     *     kelas_terdeteksi: list<array{kunci: string, label_emis: string, id: int|null, nama: string, tingkat: int}>,
     *     baru: list<array<string, mixed>>,
     *     tidak_aktif: list<array<string, mixed>>,
     *     diperbarui: list<array<string, mixed>>,
     *     reaktivasi: list<array<string, mixed>>,
     *     hilang: list<array<string, mixed>>,
     *     tidak_berubah: int,
     * }
     */
    public function analisis(string|array $filePaths, bool $cekSemuaSiswaAktif = false): array
    {
        $paths = is_array($filePaths) ? $filePaths : [$filePaths];
        $barisEmis = [];
        $sheetTerbaca = [];
        $sudahTerbaca = [];

        foreach ($paths as $filePath) {
            $reader = new Reader;
            $reader->open($filePath);

            try {
                foreach ($reader->getSheetIterator() as $sheet) {
                    $headerMap = null;
                    $sheetName = trim($sheet->getName());
                    $adaDataDiSheet = false;

                    foreach ($sheet->getRowIterator() as $row) {
                        $cells = $row->toArray();

                        if ($headerMap === null) {
                            $detected = $this->deteksiHeader($cells);
                            if ($detected !== null) {
                                $headerMap = $detected;
                            }

                            continue;
                        }

                        $parsed = $this->parseBaris($cells, $headerMap, $sheetName);
                        if ($parsed === null) {
                            continue;
                        }

                        $kunciDuplikat = $parsed['nisn'] ?? $parsed['nik'] ?? mb_strtolower($parsed['nama_lengkap']);
                        if (isset($sudahTerbaca[$kunciDuplikat])) {
                            continue;
                        }
                        $sudahTerbaca[$kunciDuplikat] = true;

                        $adaDataDiSheet = true;
                        $barisEmis[] = $parsed;
                    }

                    if ($adaDataDiSheet) {
                        $sheetTerbaca[] = $sheetName;
                    }
                }
            } finally {
                $reader->close();
            }
        }

        $semuaKelas = Kelas::query()->get();
        $semuaSiswa = Siswa::query()->with(['kelas', 'orangTua'])->get();

        $byNisn = [];
        $byNik = [];
        $byNama = [];
        foreach ($semuaSiswa as $s) {
            if (filled($s->nisn)) {
                $byNisn[trim((string) $s->nisn)] = $s;
            }
            if (filled($s->nik)) {
                $byNik[trim((string) $s->nik)] = $s;
            }
            $byNama[mb_strtolower(trim($s->nama_lengkap))] = $s;
        }

        $kelasTerdeteksiMap = [];
        $kelasIdsDiFile = [];
        $siswaDitemukanIds = [];

        $baru = [];
        $tidakAktif = [];
        $diperbarui = [];
        $reaktivasi = [];
        $tidakBerubah = 0;

        foreach ($barisEmis as $idx => $item) {
            $infoKelas = $this->cocokkanKelas($item['tingkat_rombel'], $semuaKelas);
            $kunciKelas = $infoKelas['kunci'];
            $item['kelas_kunci'] = $kunciKelas;
            $item['kelas_id'] = $infoKelas['id'];
            $item['kelas_nama'] = $infoKelas['nama'];
            $item['tingkat'] = $infoKelas['tingkat'];

            $kelasTerdeteksiMap[$kunciKelas] = $infoKelas;
            if ($infoKelas['id'] !== null && $item['status_aktif']) {
                $kelasIdsDiFile[$infoKelas['id']] = true;
            }

            $siswa = ($item['nisn'] !== null ? ($byNisn[$item['nisn']] ?? null) : null)
                ?? ($item['nik'] !== null ? ($byNik[$item['nik']] ?? null) : null)
                ?? ($byNama[mb_strtolower($item['nama_lengkap'])] ?? null);

            if (! $item['status_aktif']) {
                if ($siswa instanceof Siswa) {
                    $siswaDitemukanIds[$siswa->id] = true;
                    if ($siswa->status !== StatusSiswa::Aktif) {
                        $tidakBerubah++;

                        continue;
                    }
                }

                $item['key'] = "nonaktif_{$idx}";
                $item['siswa_id'] = $siswa instanceof Siswa ? $siswa->id : null;
                $tidakAktif[] = $item;

                continue;
            }

            if (! $siswa instanceof Siswa) {
                $item['key'] = "baru_{$idx}";
                $item['catat_pindah_masuk'] = false;
                $baru[] = $item;

                continue;
            }

            $siswaDitemukanIds[$siswa->id] = true;

            if ($siswa->status !== StatusSiswa::Aktif) {
                $reaktivasi[] = [
                    'siswa_id' => $siswa->id,
                    'nis' => $siswa->nis,
                    'nisn' => $siswa->nisn,
                    'nama_lengkap' => $siswa->nama_lengkap,
                    'status_lama' => $siswa->status->getLabel(),
                    'kelas_baru' => $infoKelas['nama'],
                    'data' => $item,
                ];

                continue;
            }

            $perubahan = $this->hitungPerubahan($siswa, $item);
            if ($perubahan !== []) {
                $diperbarui[] = [
                    'siswa_id' => $siswa->id,
                    'nis' => $siswa->nis,
                    'nisn' => $siswa->nisn,
                    'nama_lengkap' => $siswa->nama_lengkap,
                    'perubahan' => $perubahan,
                    'data' => $item,
                ];
            } else {
                $tidakBerubah++;
            }
        }

        $hilang = [];
        $kandidatHilang = $semuaSiswa->filter(function (Siswa $s) use ($siswaDitemukanIds, $cekSemuaSiswaAktif, $kelasIdsDiFile): bool {
            if ($s->status !== StatusSiswa::Aktif) {
                return false;
            }

            if (isset($siswaDitemukanIds[$s->id])) {
                return false;
            }

            if ($cekSemuaSiswaAktif) {
                return true;
            }

            return $s->kelas_id !== null && isset($kelasIdsDiFile[$s->kelas_id]);
        });

        foreach ($kandidatHilang as $s) {
            $hilang[] = [
                'siswa_id' => $s->id,
                'nis' => $s->nis,
                'nisn' => $s->nisn,
                'nama_lengkap' => $s->nama_lengkap,
                'kelas' => $s->kelas->nama ?? '-',
                'tingkat' => $s->kelas->tingkat ?? 7,
            ];
        }

        return [
            'total_baris' => count($barisEmis),
            'sheet_terbaca' => $sheetTerbaca,
            'kelas_terdeteksi' => array_values($kelasTerdeteksiMap),
            'baru' => $baru,
            'tidak_aktif' => $tidakAktif,
            'diperbarui' => $diperbarui,
            'reaktivasi' => $reaktivasi,
            'hilang' => $hilang,
            'tidak_berubah' => $tidakBerubah,
        ];
    }

    /**
     * Terapkan hasil analisis Sinkronisasi EMIS ke database secara transaksional.
     *
     * @param  array<string, mixed>  $hasilAnalisis
     * @param  array<string, array{catat_pindah_masuk?: bool, sekolah?: string|null, tanggal?: string|null}>  $opsiBaru
     * @param  array<int|string, array{aksi?: string, sekolah?: string|null, alasan?: string|null, tanggal?: string|null}>  $opsiHilang
     * @param  array<int|string, bool>  $opsiReaktivasi
     * @param  array<string, array{aksi?: string, sekolah?: string|null, alasan?: string|null, tanggal?: string|null}>  $opsiTidakAktif
     * @param  array<string, int|string|null>  $pemetaanKelas
     * @return array{
     *     ditambahkan: int,
     *     diperbarui: int,
     *     direaktivasi: int,
     *     mutasi_dicatat: int,
     *     diluluskan: int,
     *     diabaikan: int,
     * }
     */
    public function terapkan(
        array $hasilAnalisis,
        array $opsiBaru = [],
        array $opsiHilang = [],
        array $opsiReaktivasi = [],
        ?int $tahunAjaranId = null,
        array $opsiTidakAktif = [],
        array $pemetaanKelas = [],
    ): array {
        $tahunAjaranId ??= TahunAjaran::query()->where('is_aktif', true)->value('id');

        $ditambahkan = 0;
        $diperbarui = 0;
        $direaktivasi = 0;
        $mutasiDicatat = 0;
        $diluluskan = 0;
        $diabaikan = 0;

        DB::transaction(function () use (
            $hasilAnalisis,
            $opsiBaru,
            $opsiHilang,
            $opsiReaktivasi,
            $opsiTidakAktif,
            $pemetaanKelas,
            $tahunAjaranId,
            &$ditambahkan,
            &$diperbarui,
            &$direaktivasi,
            &$mutasiDicatat,
            &$diluluskan,
            &$diabaikan,
        ): void {
            $cacheKelas = [];

            $ambilKelasId = function (array $item) use (&$cacheKelas, $pemetaanKelas): ?int {
                $kunciEmis = (string) ($item['kelas_kunci'] ?? '');
                if ($kunciEmis !== '' && array_key_exists($kunciEmis, $pemetaanKelas)) {
                    $pilihan = $pemetaanKelas[$kunciEmis];
                    if ($pilihan === '__skip__') {
                        return null;
                    }
                    if (is_numeric($pilihan) && (int) $pilihan > 0) {
                        return (int) $pilihan;
                    }
                }

                if (filled($item['kelas_id'] ?? null)) {
                    return (int) $item['kelas_id'];
                }

                $nama = trim((string) ($item['kelas_nama'] ?? ''));
                $tingkat = (int) ($item['tingkat'] ?? 7);
                if ($nama === '') {
                    return null;
                }

                $kunci = "{$tingkat}|".mb_strtolower($nama);
                if (! isset($cacheKelas[$kunci])) {
                    $kelas = Kelas::query()->firstOrCreate(
                        ['nama' => $nama],
                        ['tingkat' => $tingkat, 'is_aktif' => true],
                    );
                    $cacheKelas[$kunci] = $kelas->id;
                }

                return $cacheKelas[$kunci];
            };

            foreach ($hasilAnalisis['baru'] ?? [] as $item) {
                $kelasId = $ambilKelasId($item);

                $siswa = Siswa::query()->create([
                    'nis' => null,
                    'nisn' => $item['nisn'],
                    'nik' => $item['nik'],
                    'kelas_id' => $kelasId,
                    'status' => StatusSiswa::Aktif,
                    'nama_lengkap' => $item['nama_lengkap'],
                    'jenis_kelamin' => $item['jenis_kelamin'],
                    'tempat_lahir' => $item['tempat_lahir'],
                    'tanggal_lahir' => $item['tanggal_lahir'],
                    'alamat' => $item['alamat'],
                    'nomor_telepon' => $item['nomor_telepon'],
                    'kebutuhan_khusus' => $item['kebutuhan_khusus'],
                    'disabilitas' => $item['disabilitas'],
                    'nomor_kip_pip' => $item['nomor_kip_pip'],
                    'diterima_di_tingkat' => $item['tingkat'] ?? 7,
                    'tanggal_diterima' => now()->toDateString(),
                ]);

                $this->sinkronkanOrangTua($siswa, $item);
                $ditambahkan++;

                $opsi = $opsiBaru[$item['key']] ?? [];
                $catatMasuk = (bool) ($opsi['catat_pindah_masuk'] ?? $item['catat_pindah_masuk'] ?? false);
                if ($catatMasuk) {
                    MutasiSiswa::query()->create([
                        'siswa_id' => $siswa->id,
                        'jenis' => JenisMutasi::Masuk,
                        'tanggal' => filled($opsi['tanggal'] ?? null) ? $opsi['tanggal'] : now()->toDateString(),
                        'tahun_ajaran_id' => $tahunAjaranId,
                        'kelas_id' => $kelasId,
                        'sekolah' => $opsi['sekolah'] ?? null,
                        'alasan' => 'Sinkronisasi EMIS',
                    ]);
                    $mutasiDicatat++;
                }
            }

            foreach ($hasilAnalisis['tidak_aktif'] ?? [] as $item) {
                $opsi = $opsiTidakAktif[$item['key']] ?? [];
                $aksi = (string) ($opsi['aksi'] ?? JenisMutasi::Pindah->value);

                if ($aksi === 'abaikan' || $aksi === '') {
                    $diabaikan++;

                    continue;
                }

                $kelasId = $ambilKelasId($item);
                $siswa = filled($item['siswa_id'] ?? null)
                    ? Siswa::query()->find($item['siswa_id'])
                    : null;

                if (! $siswa instanceof Siswa) {
                    $siswa = Siswa::query()->create([
                        'nis' => null,
                        'nisn' => $item['nisn'],
                        'nik' => $item['nik'],
                        'kelas_id' => $kelasId,
                        'status' => StatusSiswa::Aktif,
                        'nama_lengkap' => $item['nama_lengkap'],
                        'jenis_kelamin' => $item['jenis_kelamin'],
                        'tempat_lahir' => $item['tempat_lahir'],
                        'tanggal_lahir' => $item['tanggal_lahir'],
                        'alamat' => $item['alamat'],
                        'nomor_telepon' => $item['nomor_telepon'],
                        'kebutuhan_khusus' => $item['kebutuhan_khusus'],
                        'disabilitas' => $item['disabilitas'],
                        'nomor_kip_pip' => $item['nomor_kip_pip'],
                        'diterima_di_tingkat' => $item['tingkat'] ?? 7,
                        'tanggal_diterima' => now()->toDateString(),
                    ]);
                    $this->sinkronkanOrangTua($siswa, $item);
                    $ditambahkan++;
                }

                $tanggal = filled($opsi['tanggal'] ?? null) ? $opsi['tanggal'] : now()->toDateString();

                if ($aksi === 'lulus') {
                    $siswa->update([
                        'status' => StatusSiswa::Lulus,
                        'tanggal_tamat' => $tanggal,
                    ]);
                    $diluluskan++;

                    continue;
                }

                $jenisMutasi = JenisMutasi::tryFrom($aksi) ?? JenisMutasi::Pindah;
                if (! $jenisMutasi->meninggalkanSekolah()) {
                    $jenisMutasi = JenisMutasi::Pindah;
                }

                MutasiSiswa::query()->create([
                    'siswa_id' => $siswa->id,
                    'jenis' => $jenisMutasi,
                    'tanggal' => $tanggal,
                    'tahun_ajaran_id' => $tahunAjaranId,
                    'kelas_id' => $siswa->kelas_id,
                    'sekolah' => $opsi['sekolah'] ?? null,
                    'alasan' => $opsi['alasan'] ?? 'Sinkronisasi EMIS (Tidak Aktif)',
                ]);
                $mutasiDicatat++;
            }

            foreach ($hasilAnalisis['diperbarui'] ?? [] as $row) {
                $siswa = Siswa::query()->find($row['siswa_id']);
                if (! $siswa instanceof Siswa) {
                    continue;
                }

                $item = $row['data'];
                $kelasId = $ambilKelasId($item);
                $atribut = $this->siapkanAtributUpdate($siswa, $item, $kelasId);

                if ($atribut !== []) {
                    $siswa->update($atribut);
                }

                $this->sinkronkanOrangTua($siswa, $item);
                $diperbarui++;
            }

            foreach ($hasilAnalisis['reaktivasi'] ?? [] as $row) {
                $siswaId = (int) $row['siswa_id'];
                if (! ($opsiReaktivasi[$siswaId] ?? $opsiReaktivasi[(string) $siswaId] ?? true)) {
                    $diabaikan++;

                    continue;
                }

                $siswa = Siswa::query()->find($siswaId);
                if (! $siswa instanceof Siswa) {
                    continue;
                }

                $item = $row['data'];
                $kelasId = $ambilKelasId($item);
                $atribut = $this->siapkanAtributUpdate($siswa, $item, $kelasId);
                $atribut['status'] = StatusSiswa::Aktif;
                $atribut['tanggal_meninggalkan_sekolah'] = null;
                $atribut['alasan_meninggalkan_sekolah'] = null;

                $siswa->update($atribut);
                $this->sinkronkanOrangTua($siswa, $item);
                $direaktivasi++;
            }

            foreach ($hasilAnalisis['hilang'] ?? [] as $row) {
                $siswaId = (int) $row['siswa_id'];
                $opsi = $opsiHilang[$siswaId] ?? $opsiHilang[(string) $siswaId] ?? [];
                $aksi = (string) ($opsi['aksi'] ?? 'abaikan');

                if ($aksi === 'abaikan' || $aksi === '') {
                    $diabaikan++;

                    continue;
                }

                $siswa = Siswa::query()->find($siswaId);
                if (! $siswa instanceof Siswa) {
                    continue;
                }

                $tanggal = filled($opsi['tanggal'] ?? null) ? $opsi['tanggal'] : now()->toDateString();

                if ($aksi === 'lulus') {
                    $siswa->update([
                        'status' => StatusSiswa::Lulus,
                        'tanggal_tamat' => $tanggal,
                    ]);
                    $diluluskan++;

                    continue;
                }

                $jenisMutasi = JenisMutasi::tryFrom($aksi);
                if ($jenisMutasi === null || ! $jenisMutasi->meninggalkanSekolah()) {
                    $diabaikan++;

                    continue;
                }

                MutasiSiswa::query()->create([
                    'siswa_id' => $siswa->id,
                    'jenis' => $jenisMutasi,
                    'tanggal' => $tanggal,
                    'tahun_ajaran_id' => $tahunAjaranId,
                    'kelas_id' => $siswa->kelas_id,
                    'sekolah' => $opsi['sekolah'] ?? null,
                    'alasan' => $opsi['alasan'] ?? null,
                ]);
                $mutasiDicatat++;
            }
        });

        return [
            'ditambahkan' => $ditambahkan,
            'diperbarui' => $diperbarui,
            'direaktivasi' => $direaktivasi,
            'mutasi_dicatat' => $mutasiDicatat,
            'diluluskan' => $diluluskan,
            'diabaikan' => $diabaikan,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function siapkanAtributUpdate(Siswa $siswa, array $item, ?int $kelasId): array
    {
        $atribut = [];

        if (filled($item['nisn']) && $siswa->nisn !== $item['nisn'] && ! Siswa::query()->where('nisn', $item['nisn'])->whereKeyNot($siswa->id)->exists()) {
            $atribut['nisn'] = $item['nisn'];
        }
        if (filled($item['nik']) && $siswa->nik !== $item['nik']) {
            $atribut['nik'] = $item['nik'];
        }
        if (filled($item['nama_lengkap']) && $siswa->nama_lengkap !== $item['nama_lengkap']) {
            $atribut['nama_lengkap'] = $item['nama_lengkap'];
        }
        if ($kelasId !== null && $siswa->kelas_id !== $kelasId) {
            $atribut['kelas_id'] = $kelasId;
        }
        if (filled($item['tempat_lahir']) && $siswa->tempat_lahir !== $item['tempat_lahir']) {
            $atribut['tempat_lahir'] = $item['tempat_lahir'];
        }
        if (filled($item['tanggal_lahir']) && $siswa->tanggal_lahir?->toDateString() !== $item['tanggal_lahir']) {
            $atribut['tanggal_lahir'] = $item['tanggal_lahir'];
        }
        if (filled($item['alamat']) && $siswa->alamat !== $item['alamat']) {
            $atribut['alamat'] = $item['alamat'];
        }
        if (filled($item['nomor_telepon']) && $siswa->nomor_telepon !== $item['nomor_telepon']) {
            $atribut['nomor_telepon'] = $item['nomor_telepon'];
        }
        if (filled($item['kebutuhan_khusus']) && $siswa->kebutuhan_khusus !== $item['kebutuhan_khusus']) {
            $atribut['kebutuhan_khusus'] = $item['kebutuhan_khusus'];
        }
        if (filled($item['disabilitas']) && $siswa->disabilitas !== $item['disabilitas']) {
            $atribut['disabilitas'] = $item['disabilitas'];
        }
        if (filled($item['nomor_kip_pip']) && $siswa->nomor_kip_pip !== $item['nomor_kip_pip']) {
            $atribut['nomor_kip_pip'] = $item['nomor_kip_pip'];
        }

        return $atribut;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function hitungPerubahan(Siswa $siswa, array $item): array
    {
        $perubahan = [];

        if (filled($item['nisn']) && $siswa->nisn !== $item['nisn']) {
            $perubahan[] = 'NISN';
        }
        if (filled($item['nik']) && $siswa->nik !== $item['nik']) {
            $perubahan[] = 'NIK';
        }
        if (filled($item['nama_lengkap']) && $siswa->nama_lengkap !== $item['nama_lengkap']) {
            $perubahan[] = 'Nama';
        }
        if ($item['kelas_id'] !== null && $siswa->kelas_id !== $item['kelas_id']) {
            $perubahan[] = "Kelas ({$siswa->kelas?->nama} → {$item['kelas_nama']})";
        } elseif ($item['kelas_id'] === null && filled($item['kelas_nama']) && $siswa->kelas?->nama !== $item['kelas_nama']) {
            $perubahan[] = "Kelas ({$siswa->kelas?->nama} → {$item['kelas_nama']})";
        }
        if (filled($item['tempat_lahir']) && $siswa->tempat_lahir !== $item['tempat_lahir']) {
            $perubahan[] = 'Tempat Lahir';
        }
        if (filled($item['tanggal_lahir']) && $siswa->tanggal_lahir?->toDateString() !== $item['tanggal_lahir']) {
            $perubahan[] = 'Tanggal Lahir';
        }
        if (filled($item['alamat']) && $siswa->alamat !== $item['alamat']) {
            $perubahan[] = 'Alamat';
        }
        if (filled($item['nomor_telepon']) && $siswa->nomor_telepon !== $item['nomor_telepon']) {
            $perubahan[] = 'No. Telepon';
        }
        if (filled($item['kebutuhan_khusus']) && $siswa->kebutuhan_khusus !== $item['kebutuhan_khusus']) {
            $perubahan[] = 'Kebutuhan Khusus';
        }
        if (filled($item['disabilitas']) && $siswa->disabilitas !== $item['disabilitas']) {
            $perubahan[] = 'Disabilitas';
        }
        if (filled($item['nomor_kip_pip']) && $siswa->nomor_kip_pip !== $item['nomor_kip_pip']) {
            $perubahan[] = 'Nomor KIP/PIP';
        }

        $ortuByJenis = $siswa->orangTua->keyBy(fn (OrangTua $o): string => $o->jenis->value);
        if (filled($item['nama_ayah']) && ($ortuByJenis->get(JenisOrangTua::Ayah->value)?->nama !== $item['nama_ayah'])) {
            $perubahan[] = 'Nama Ayah';
        }
        if (filled($item['nama_ibu']) && ($ortuByJenis->get(JenisOrangTua::Ibu->value)?->nama !== $item['nama_ibu'])) {
            $perubahan[] = 'Nama Ibu';
        }
        if (filled($item['nama_wali']) && ($ortuByJenis->get(JenisOrangTua::Wali->value)?->nama !== $item['nama_wali'])) {
            $perubahan[] = 'Nama Wali';
        }

        return $perubahan;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function sinkronkanOrangTua(Siswa $siswa, array $item): void
    {
        $mapping = [
            JenisOrangTua::Ayah->value => $item['nama_ayah'] ?? null,
            JenisOrangTua::Ibu->value => $item['nama_ibu'] ?? null,
            JenisOrangTua::Wali->value => $item['nama_wali'] ?? null,
        ];

        foreach ($mapping as $jenis => $nama) {
            if (! filled($nama)) {
                continue;
            }

            OrangTua::query()->updateOrCreate(
                ['siswa_id' => $siswa->id, 'jenis' => $jenis],
                ['nama' => $nama],
            );
        }
    }

    /**
     * Normalisasi variasi penulisan nama kelas EMIS ("Kelas 8 - 8", "Kelas 8 - VIII.A", "9", "IX-A")
     * menjadi struktur kanonik (tingkat + paralel + nama standar "VII", "VIII-A", "IX").
     *
     * @return array{tingkat: int, paralel: string|null, nama_standar: string, kunci_kanonik: string}
     */
    public static function normalisasiNamaKelas(?string $raw): array
    {
        $teks = trim((string) $raw);
        $tingkat = 7;

        if (preg_match('/\b(IX|VIII|VII)\b/i', $teks, $m)) {
            $tingkat = match (strtoupper($m[1])) {
                'IX' => 9,
                'VIII' => 8,
                default => 7,
            };
        } elseif (preg_match('/(?:kelas\s*)?(7|8|9)\b/i', $teks, $m)) {
            $tingkat = (int) $m[1];
        }

        $bagianRombel = str_contains($teks, '-') ? trim((string) str($teks)->after('-')) : $teks;
        $paralel = null;

        if (preg_match('/(?:^|\b)(?:kelas\s*)?(?:IX|VIII|VII|7|8|9)[\s.\-_]*([A-Z])(?:\b|$)/i', $bagianRombel, $m)) {
            $paralel = strtoupper($m[1]);
        } elseif (preg_match('/(?:^|\b)(?:kelas\s*)?(?:IX|VIII|VII|7|8|9)[\s.\-_]*([A-Z])(?:\b|$)/i', $teks, $m)) {
            $paralel = strtoupper($m[1]);
        } elseif (preg_match('/^([A-Z])$/i', $bagianRombel, $m)) {
            $paralel = strtoupper($m[1]);
        }

        $romawi = match ($tingkat) {
            9 => 'IX',
            8 => 'VIII',
            default => 'VII',
        };

        $namaStandar = $paralel !== null ? "{$romawi}-{$paralel}" : $romawi;

        return [
            'tingkat' => $tingkat,
            'paralel' => $paralel,
            'nama_standar' => $namaStandar,
            'kunci_kanonik' => "{$tingkat}|".($paralel ?? ''),
        ];
    }

    /**
     * @param  Collection<int, Kelas>  $semuaKelas
     * @return array{kunci: string, label_emis: string, id: int|null, nama: string, tingkat: int}
     */
    private function cocokkanKelas(?string $tingkatRombel, $semuaKelas): array
    {
        $raw = trim((string) $tingkatRombel);
        $norm = static::normalisasiNamaKelas($raw);
        $labelEmis = $raw !== '' ? $raw : $norm['nama_standar'];
        $kunci = 'emis_'.substr(md5(mb_strtolower($labelEmis)), 0, 10);

        foreach ($semuaKelas as $kelas) {
            $normKelas = static::normalisasiNamaKelas($kelas->nama);
            if ($normKelas['kunci_kanonik'] === $norm['kunci_kanonik']) {
                return [
                    'kunci' => $kunci,
                    'label_emis' => $labelEmis,
                    'id' => $kelas->id,
                    'nama' => $kelas->nama,
                    'tingkat' => $kelas->tingkat,
                ];
            }
        }

        // Jika di EMIS tidak menyebut paralel (misal "Kelas 9 - 9") dan hanya ada 1 kelas aktif pada tingkat tsb, cocokkan otomatis.
        if ($norm['paralel'] === null) {
            $kelasSeTingkat = $semuaKelas->where('tingkat', $norm['tingkat'])->where('is_aktif', true);
            if ($kelasSeTingkat->count() === 1) {
                /** @var Kelas $satu */
                $satu = $kelasSeTingkat->first();

                return [
                    'kunci' => $kunci,
                    'label_emis' => $labelEmis,
                    'id' => $satu->id,
                    'nama' => $satu->nama,
                    'tingkat' => $satu->tingkat,
                ];
            }
        }

        return [
            'kunci' => $kunci,
            'label_emis' => $labelEmis,
            'id' => null,
            'nama' => $norm['nama_standar'],
            'tingkat' => $norm['tingkat'],
        ];
    }

    /**
     * @param  array<int, mixed>  $cells
     * @return array<string, int>|null
     */
    private function deteksiHeader(array $cells): ?array
    {
        $map = [];
        foreach ($cells as $idx => $cell) {
            $label = mb_strtolower(trim($this->cellToString($cell)));
            if ($label === 'nama lengkap' || $label === 'nama') {
                $map['nama_lengkap'] = $idx;
            } elseif ($label === 'nisn') {
                $map['nisn'] = $idx;
            } elseif ($label === 'nik') {
                $map['nik'] = $idx;
            } elseif ($label === 'tempat lahir') {
                $map['tempat_lahir'] = $idx;
            } elseif ($label === 'tanggal lahir') {
                $map['tanggal_lahir'] = $idx;
            } elseif (str_contains($label, 'tingkat') || str_contains($label, 'rombel')) {
                $map['tingkat_rombel'] = $idx;
            } elseif ($label === 'status') {
                $map['status'] = $idx;
            } elseif ($label === 'jenis kelamin') {
                $map['jenis_kelamin'] = $idx;
            } elseif ($label === 'alamat') {
                $map['alamat'] = $idx;
            } elseif (str_contains($label, 'telepon') || str_contains($label, 'handphone') || str_contains($label, 'no hp')) {
                $map['nomor_telepon'] = $idx;
            } elseif (str_contains($label, 'kebutuhan khusus')) {
                $map['kebutuhan_khusus'] = $idx;
            } elseif (str_contains($label, 'disabilitas')) {
                $map['disabilitas'] = $idx;
            } elseif (str_contains($label, 'kip') || str_contains($label, 'pip')) {
                $map['nomor_kip_pip'] = $idx;
            } elseif (str_contains($label, 'ayah')) {
                $map['nama_ayah'] = $idx;
            } elseif (str_contains($label, 'ibu')) {
                $map['nama_ibu'] = $idx;
            } elseif (str_contains($label, 'wali')) {
                $map['nama_wali'] = $idx;
            }
        }

        if (! isset($map['nama_lengkap']) || (! isset($map['nisn']) && ! isset($map['nik']))) {
            return null;
        }

        return $map;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<string, int>  $headerMap
     * @return array<string, mixed>|null
     */
    private function parseBaris(array $cells, array $headerMap, string $sheetName): ?array
    {
        $nama = $this->bersih($cells[$headerMap['nama_lengkap']] ?? null);
        if ($nama === null) {
            return null;
        }

        $nisn = $this->bersihAngka($cells[$headerMap['nisn']] ?? null);
        $nik = $this->bersihAngka($cells[$headerMap['nik']] ?? null);
        $jkRaw = mb_strtolower((string) $this->bersih($cells[$headerMap['jenis_kelamin'] ?? -1] ?? null));
        $jenisKelamin = str_starts_with($jkRaw, 'p') ? JenisKelamin::Perempuan : JenisKelamin::LakiLaki;

        $statusRaw = mb_strtolower((string) $this->bersih($cells[$headerMap['status'] ?? -1] ?? null));
        $sheetLower = mb_strtolower($sheetName);
        $sheetTidakAktif = str_contains($sheetLower, 'tidak aktif')
            || str_contains($sheetLower, 'nonaktif')
            || str_contains($sheetLower, 'non aktif')
            || str_contains($sheetLower, 'mutasi')
            || str_contains($sheetLower, 'keluar');

        $statusTidakAktif = $statusRaw !== '' && (
            str_contains($statusRaw, 'tidak aktif')
            || str_contains($statusRaw, 'nonaktif')
            || str_contains($statusRaw, 'non aktif')
            || str_contains($statusRaw, 'mutasi')
            || str_contains($statusRaw, 'keluar')
            || str_contains($statusRaw, 'pindah')
            || str_contains($statusRaw, 'lulus')
            || str_contains($statusRaw, 'meninggal')
        );

        $statusAktif = ! $sheetTidakAktif && ! $statusTidakAktif;

        $tingkatRombel = $this->bersih($cells[$headerMap['tingkat_rombel'] ?? -1] ?? null) ?? $sheetName;

        return [
            'nama_lengkap' => $nama,
            'nisn' => $nisn !== null ? substr($nisn, 0, 10) : null,
            'nik' => $nik,
            'jenis_kelamin' => $jenisKelamin->value,
            'tempat_lahir' => $this->bersih($cells[$headerMap['tempat_lahir'] ?? -1] ?? null),
            'tanggal_lahir' => $this->parseTanggal($cells[$headerMap['tanggal_lahir'] ?? -1] ?? null),
            'tingkat_rombel' => $tingkatRombel,
            'status_aktif' => $statusAktif,
            'alamat' => $this->bersih($cells[$headerMap['alamat'] ?? -1] ?? null),
            'nomor_telepon' => $this->bersihAngka($cells[$headerMap['nomor_telepon'] ?? -1] ?? null),
            'kebutuhan_khusus' => $this->bersih($cells[$headerMap['kebutuhan_khusus'] ?? -1] ?? null),
            'disabilitas' => $this->bersih($cells[$headerMap['disabilitas'] ?? -1] ?? null),
            'nomor_kip_pip' => $this->bersih($cells[$headerMap['nomor_kip_pip'] ?? -1] ?? null),
            'nama_ayah' => $this->bersih($cells[$headerMap['nama_ayah'] ?? -1] ?? null),
            'nama_ibu' => $this->bersih($cells[$headerMap['nama_ibu'] ?? -1] ?? null),
            'nama_wali' => $this->bersih($cells[$headerMap['nama_wali'] ?? -1] ?? null),
        ];
    }

    private function cellToString(mixed $val): string
    {
        if ($val instanceof \DateTimeInterface) {
            return $val->format('Y-m-d');
        }

        if (is_string($val) || is_int($val) || is_float($val)) {
            return trim((string) $val);
        }

        return '';
    }

    private function bersih(mixed $val): ?string
    {
        $str = ltrim($this->cellToString($val), "'");
        $str = trim($str);

        return $str === '' ? null : $str;
    }

    private function bersihAngka(mixed $val): ?string
    {
        $str = $this->bersih($val);
        if ($str === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $str);

        return $digits === '' ? null : $digits;
    }

    private function parseTanggal(mixed $val): ?string
    {
        if ($val instanceof \DateTimeInterface) {
            return $val->format('Y-m-d');
        }

        $str = $this->bersih($val);
        if ($str === null) {
            return null;
        }

        try {
            return Carbon::parse($str)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
