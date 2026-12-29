<?php

namespace App\Services\Emis;

use App\Enums\JenisGtk;
use App\Enums\JenisKelamin;
use App\Enums\StatusKepegawaian;
use App\Models\Gtk;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;

class SinkronisasiEmisGtk
{
    /**
     * Analisis satu atau lebih file Excel export GTK EMIS (sheet "Guru" dan "Tenaga Kependidikan").
     *
     * @param  string|list<string>  $filePaths
     * @return array{
     *     total_baris: int,
     *     sheet_terbaca: list<string>,
     *     baru: list<array<string, mixed>>,
     *     diperbarui: list<array<string, mixed>>,
     *     tidak_berubah: int,
     * }
     */
    public function analisis(string|array $filePaths): array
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
                    $sheetName = trim($sheet->getName());
                    $jenisDefault = str_contains(mb_strtolower($sheetName), 'tendik') || str_contains(mb_strtolower($sheetName), 'kependidikan')
                        ? JenisGtk::TenagaKependidikan
                        : JenisGtk::Guru;

                    $headerMap = null;
                    $adaData = false;

                    foreach ($sheet->getRowIterator() as $row) {
                        $cells = $row->toArray();

                        if ($headerMap === null) {
                            $detected = $this->deteksiHeader($cells);
                            if ($detected !== null) {
                                $headerMap = $detected;
                            }

                            continue;
                        }

                        $parsed = $this->parseBaris($cells, $headerMap, $jenisDefault);
                        if ($parsed === null) {
                            continue;
                        }

                        $kunciDuplikat = $parsed['nuptk'] ?? $parsed['nip'] ?? $parsed['nik'] ?? mb_strtolower($parsed['nama']);
                        if (isset($sudahTerbaca[$kunciDuplikat])) {
                            continue;
                        }
                        $sudahTerbaca[$kunciDuplikat] = true;

                        $adaData = true;
                        $barisEmis[] = $parsed;
                    }

                    if ($adaData) {
                        $sheetTerbaca[] = $sheetName;
                    }
                }
            } finally {
                $reader->close();
            }
        }

        $semuaGtk = Gtk::query()->get();
        $byNuptk = [];
        $byNip = [];
        $byNik = [];
        $byNama = [];

        foreach ($semuaGtk as $g) {
            if (filled($g->nuptk)) {
                $byNuptk[trim((string) $g->nuptk)] = $g;
            }
            if (filled($g->nip)) {
                $byNip[trim((string) $g->nip)] = $g;
            }
            if (filled($g->nik)) {
                $byNik[trim((string) $g->nik)] = $g;
            }
            $byNama[static::kunciNama($g->nama)] = $g;
        }

        $baru = [];
        $diperbarui = [];
        $tidakBerubah = 0;

        foreach ($barisEmis as $item) {
            $gtk = ($item['nuptk'] !== null ? ($byNuptk[$item['nuptk']] ?? null) : null)
                ?? ($item['nip'] !== null ? ($byNip[$item['nip']] ?? null) : null)
                ?? ($item['nik'] !== null ? ($byNik[$item['nik']] ?? null) : null)
                ?? ($byNama[static::kunciNama($item['nama'])] ?? null);

            if (! $gtk instanceof Gtk) {
                $baru[] = $item;

                continue;
            }

            $perubahan = $this->hitungPerubahan($gtk, $item);
            if ($perubahan !== []) {
                $diperbarui[] = [
                    'gtk_id' => $gtk->id,
                    'nama' => $gtk->nama,
                    'perubahan' => $perubahan,
                    'data' => $item,
                ];
            } else {
                $tidakBerubah++;
            }
        }

        return [
            'total_baris' => count($barisEmis),
            'sheet_terbaca' => $sheetTerbaca,
            'baru' => $baru,
            'diperbarui' => $diperbarui,
            'tidak_berubah' => $tidakBerubah,
        ];
    }

    /**
     * Terapkan hasil analisis Sinkronisasi EMIS GTK ke database.
     *
     * @param  array<string, mixed>  $hasilAnalisis
     * @return array{ditambahkan: int, diperbarui: int}
     */
    public function terapkan(array $hasilAnalisis): array
    {
        $ditambahkan = 0;
        $diperbarui = 0;

        DB::transaction(function () use ($hasilAnalisis, &$ditambahkan, &$diperbarui): void {
            foreach ($hasilAnalisis['baru'] ?? [] as $item) {
                $nomorHp = $this->nomorHpUnik($item['nomor_hp'], null);

                Gtk::query()->create([
                    'nama' => $item['nama'],
                    'nik' => $item['nik'],
                    'nuptk' => $item['nuptk'],
                    'nip' => $item['nip'],
                    'jenis_kelamin' => $item['jenis_kelamin'],
                    'tempat_lahir' => $item['tempat_lahir'],
                    'tanggal_lahir' => $item['tanggal_lahir'],
                    'jenis_gtk' => $item['jenis_gtk'],
                    'status_kepegawaian' => $item['status_kepegawaian'],
                    'jabatan' => $item['jabatan'],
                    'mata_pelajaran_emis' => $item['mata_pelajaran_emis'],
                    'penempatan' => $item['penempatan'],
                    'total_jtm' => $item['total_jtm'],
                    'nomor_hp' => $nomorHp,
                    'email' => $item['email'],
                    'email_madrasah' => $item['email_madrasah'],
                    'is_aktif' => true,
                ]);
                $ditambahkan++;
            }

            foreach ($hasilAnalisis['diperbarui'] ?? [] as $row) {
                $gtk = Gtk::query()->find($row['gtk_id']);
                if (! $gtk instanceof Gtk) {
                    continue;
                }

                $item = $row['data'];
                $atribut = [];

                if (filled($item['nik']) && $gtk->nik !== $item['nik']) {
                    $atribut['nik'] = $item['nik'];
                }
                if (filled($item['nuptk']) && $gtk->nuptk !== $item['nuptk'] && ! Gtk::query()->where('nuptk', $item['nuptk'])->whereKeyNot($gtk->id)->exists()) {
                    $atribut['nuptk'] = $item['nuptk'];
                }
                if (filled($item['nip']) && $gtk->nip !== $item['nip'] && ! Gtk::query()->where('nip', $item['nip'])->whereKeyNot($gtk->id)->exists()) {
                    $atribut['nip'] = $item['nip'];
                }
                if (filled($item['tempat_lahir']) && $gtk->tempat_lahir !== $item['tempat_lahir']) {
                    $atribut['tempat_lahir'] = $item['tempat_lahir'];
                }
                if (filled($item['tanggal_lahir']) && $gtk->tanggal_lahir?->toDateString() !== $item['tanggal_lahir']) {
                    $atribut['tanggal_lahir'] = $item['tanggal_lahir'];
                }
                if (filled($item['nomor_hp'])) {
                    $hp = $this->nomorHpUnik($item['nomor_hp'], $gtk->id);
                    if ($hp !== null && $gtk->nomor_hp !== $hp) {
                        $atribut['nomor_hp'] = $hp;
                    }
                }
                if (filled($item['email']) && $gtk->email !== $item['email']) {
                    $atribut['email'] = $item['email'];
                }
                if (filled($item['email_madrasah']) && $gtk->email_madrasah !== $item['email_madrasah']) {
                    $atribut['email_madrasah'] = $item['email_madrasah'];
                }
                if (filled($item['jabatan']) && blank($gtk->jabatan)) {
                    $atribut['jabatan'] = $item['jabatan'];
                }
                if (filled($item['mata_pelajaran_emis']) && $gtk->mata_pelajaran_emis !== $item['mata_pelajaran_emis']) {
                    $atribut['mata_pelajaran_emis'] = $item['mata_pelajaran_emis'];
                }
                if (filled($item['penempatan']) && $gtk->penempatan !== $item['penempatan']) {
                    $atribut['penempatan'] = $item['penempatan'];
                }
                if ($item['total_jtm'] !== null && $gtk->total_jtm !== $item['total_jtm']) {
                    $atribut['total_jtm'] = $item['total_jtm'];
                }

                if ($atribut !== []) {
                    $gtk->update($atribut);
                    $diperbarui++;
                }
            }
        });

        return [
            'ditambahkan' => $ditambahkan,
            'diperbarui' => $diperbarui,
        ];
    }

    private function nomorHpUnik(?string $hp, ?int $ignoreId): ?string
    {
        $normal = Gtk::normalkanNomorHp($hp);
        if ($normal === null) {
            return null;
        }

        $dipakai = Gtk::query()
            ->where('nomor_hp', $normal)
            ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        return $dipakai ? null : $normal;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return list<string>
     */
    private function hitungPerubahan(Gtk $gtk, array $item): array
    {
        $perubahan = [];

        if (filled($item['nik']) && $gtk->nik !== $item['nik']) {
            $perubahan[] = 'NIK';
        }
        if (filled($item['nuptk']) && $gtk->nuptk !== $item['nuptk']) {
            $perubahan[] = 'NUPTK';
        }
        if (filled($item['nip']) && $gtk->nip !== $item['nip']) {
            $perubahan[] = 'NIP';
        }
        if (filled($item['tempat_lahir']) && $gtk->tempat_lahir !== $item['tempat_lahir']) {
            $perubahan[] = 'Tempat Lahir';
        }
        if (filled($item['tanggal_lahir']) && $gtk->tanggal_lahir?->toDateString() !== $item['tanggal_lahir']) {
            $perubahan[] = 'Tanggal Lahir';
        }
        if (filled($item['nomor_hp']) && $gtk->nomor_hp !== Gtk::normalkanNomorHp($item['nomor_hp'])) {
            $perubahan[] = 'No. HP';
        }
        if (filled($item['email']) && $gtk->email !== $item['email']) {
            $perubahan[] = 'Email';
        }
        if (filled($item['email_madrasah']) && $gtk->email_madrasah !== $item['email_madrasah']) {
            $perubahan[] = 'Email Madrasah';
        }
        if (filled($item['jabatan']) && blank($gtk->jabatan)) {
            $perubahan[] = 'Tugas/Jabatan';
        }
        if (filled($item['mata_pelajaran_emis']) && $gtk->mata_pelajaran_emis !== $item['mata_pelajaran_emis']) {
            $perubahan[] = 'Mata Pelajaran (EMIS)';
        }
        if (filled($item['penempatan']) && $gtk->penempatan !== $item['penempatan']) {
            $perubahan[] = 'Penempatan';
        }
        if ($item['total_jtm'] !== null && $gtk->total_jtm !== $item['total_jtm']) {
            $perubahan[] = 'Total JTM';
        }

        return $perubahan;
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
                $map['nama'] = $idx;
            } elseif ($label === 'nik') {
                $map['nik'] = $idx;
            } elseif ($label === 'nuptk') {
                $map['nuptk'] = $idx;
            } elseif ($label === 'nip') {
                $map['nip'] = $idx;
            } elseif ($label === 'status kepegawaian') {
                $map['status_kepegawaian'] = $idx;
            } elseif ($label === 'jenis kelamin') {
                $map['jenis_kelamin'] = $idx;
            } elseif ($label === 'tempat lahir') {
                $map['tempat_lahir'] = $idx;
            } elseif ($label === 'tanggal lahir') {
                $map['tanggal_lahir'] = $idx;
            } elseif (str_contains($label, 'handphone') || str_contains($label, 'telepon') || str_contains($label, 'no hp')) {
                $map['nomor_hp'] = $idx;
            } elseif ($label === 'email') {
                $map['email'] = $idx;
            } elseif (str_contains($label, 'email akun madrasah')) {
                $map['email_madrasah'] = $idx;
            } elseif ($label === 'tugas') {
                $map['tugas'] = $idx;
            } elseif ($label === 'mata pelajaran') {
                $map['mata_pelajaran_emis'] = $idx;
            } elseif ($label === 'penempatan') {
                $map['penempatan'] = $idx;
            } elseif (str_contains($label, 'total jtm')) {
                $map['total_jtm'] = $idx;
            }
        }

        if (! isset($map['nama']) || (! isset($map['nik']) && ! isset($map['nuptk']) && ! isset($map['nip']))) {
            return null;
        }

        return $map;
    }

    /**
     * @param  array<int, mixed>  $cells
     * @param  array<string, int>  $headerMap
     * @return array<string, mixed>|null
     */
    private function parseBaris(array $cells, array $headerMap, JenisGtk $jenisDefault): ?array
    {
        $nama = $this->bersih($cells[$headerMap['nama']] ?? null);
        if ($nama === null) {
            return null;
        }

        $jkRaw = mb_strtolower((string) $this->bersih($cells[$headerMap['jenis_kelamin'] ?? -1] ?? null));
        $jenisKelamin = str_starts_with($jkRaw, 'p') ? JenisKelamin::Perempuan : JenisKelamin::LakiLaki;

        $statusRaw = mb_strtolower((string) $this->bersih($cells[$headerMap['status_kepegawaian'] ?? -1] ?? null));
        $statusKepegawaian = match (true) {
            $statusRaw === 'pns' => StatusKepegawaian::Pns,
            str_contains($statusRaw, 'pppk') || str_contains($statusRaw, 'p3k') => StatusKepegawaian::Pppk,
            str_contains($statusRaw, 'gty') || str_contains($statusRaw, 'tetap') => StatusKepegawaian::TetapYayasan,
            default => StatusKepegawaian::TidakTetap,
        };

        $jtmRaw = $this->bersih($cells[$headerMap['total_jtm'] ?? -1] ?? null);
        $totalJtm = ($jtmRaw !== null && is_numeric($jtmRaw)) ? max(0, (int) round((float) $jtmRaw)) : null;

        return [
            'nama' => $nama,
            'nik' => $this->bersihAngka($cells[$headerMap['nik'] ?? -1] ?? null),
            'nuptk' => $this->bersihAngka($cells[$headerMap['nuptk'] ?? -1] ?? null),
            'nip' => $this->bersihAngka($cells[$headerMap['nip'] ?? -1] ?? null),
            'jenis_kelamin' => $jenisKelamin->value,
            'tempat_lahir' => $this->bersih($cells[$headerMap['tempat_lahir'] ?? -1] ?? null),
            'tanggal_lahir' => $this->parseTanggal($cells[$headerMap['tanggal_lahir'] ?? -1] ?? null),
            'jenis_gtk' => $jenisDefault->value,
            'status_kepegawaian' => $statusKepegawaian->value,
            'jabatan' => $this->bersih($cells[$headerMap['tugas'] ?? -1] ?? null),
            'mata_pelajaran_emis' => $this->bersih($cells[$headerMap['mata_pelajaran_emis'] ?? -1] ?? null),
            'penempatan' => $this->bersih($cells[$headerMap['penempatan'] ?? -1] ?? null),
            'total_jtm' => $totalJtm,
            'nomor_hp' => Gtk::normalkanNomorHp($this->bersih($cells[$headerMap['nomor_hp'] ?? -1] ?? null)),
            'email' => $this->bersih($cells[$headerMap['email'] ?? -1] ?? null),
            'email_madrasah' => $this->bersih($cells[$headerMap['email_madrasah'] ?? -1] ?? null),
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

    /**
     * Normalisasi nama GTK untuk pencocokan data EMIS:
     * abaikan gelar depan/belakang (dengan atau tanpa koma), spasi, tanda baca, serta variasi ejaan f/p dan q/k.
     */
    public static function kunciNama(string $nama): string
    {
        return Str::of($nama)
            ->before(',')
            ->replaceMatches('/^(ust|ustadz|ustadzah|hj?|drs?|dra|prof)\.?\s+/i', '')
            ->replaceMatches('/\s+(s\.?\s*pd\.?\s*i?|s\.?\s*kom|s\.?\s*ag|s\.?\s*e|s\.?\s*h|s\.?\s*si|m\.?\s*pd\.?\s*i?|m\.?\s*ag|m\.?\s*kom)\.?$/i', '')
            ->lower()
            ->replace(['f', 'q'], ['p', 'k'])
            ->replaceMatches('/[^a-z0-9]+/', '')
            ->toString();
    }
}
