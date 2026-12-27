@php
    /** @var array<string, mixed> $kop */
    /** @var \App\Models\TahunAjaran|null $tahunAjaran */
    /** @var string $tempat */
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Formulir Pendaftaran SPMB</title>
    <style>
        @page { size: A4 portrait; margin: 12mm 16mm; }
        * { box-sizing: border-box; }
        body {
            font-family: "DejaVu Serif", "Times New Roman", serif;
            font-size: 9.5pt;
            line-height: 1.35;
            color: #000;
            margin: 0;
        }
        .kop { text-align: center; border-bottom: 3px double #000; padding-bottom: 5px; margin-bottom: 10px; }
        .kop .instansi { font-size: 1.05em; font-weight: bold; }
        .kop .madrasah { font-size: 1.4em; font-weight: bold; }
        .kop .alamat { font-style: italic; font-size: 0.9em; }
        .judul { text-align: center; margin-bottom: 12px; }
        .judul h1 { font-size: 11.5pt; margin: 0; text-decoration: underline; letter-spacing: 0.3px; }
        .judul .tahun { font-weight: bold; font-size: 9.5pt; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; }
        .bagian-judul {
            font-weight: bold;
            font-size: 9.5pt;
            margin: 7px 0 3px;
        }
        .isian td {
            padding: 2.5px 2px;
            vertical-align: top;
        }
        .isian .no { width: 18px; }
        .isian .label { width: 175px; }
        .isian .titik { width: 12px; }
        .garis-isian {
            border-bottom: 1px dotted #333;
            height: 13px;
        }
        .opsi { font-size: 9pt; }
        .kotak-opsi {
            display: inline-block;
            width: 9px;
            height: 9px;
            border: 1px solid #000;
            margin-right: 3px;
            vertical-align: middle;
        }
        .ttd { margin-top: 18px; }
        .ttd td { width: 50%; text-align: center; vertical-align: top; font-size: 9.5pt; }
        .ttd .ruang { height: 42px; }
    </style>
</head>
<body>
    @include('cetak.partials.kop', ['kop' => $kop])

    <div class="judul">
        <h1>FORMULIR PENDAFTARAN PESERTA DIDIK BARU (SPMB)</h1>
        <div class="tahun">{{ $tahunAjaran ? 'Tahun Ajaran '.$tahunAjaran->nama : 'Tahun Ajaran ............ / ............' }}</div>
    </div>

    <div class="bagian-judul">A. IDENTITAS CALON MURID</div>
    <table class="isian">
        <tr>
            <td class="no">1.</td>
            <td class="label">Nama Lengkap</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">2.</td>
            <td class="label">NISN (10 digit)</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">3.</td>
            <td class="label">NIK (16 digit)</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">4.</td>
            <td class="label">Tempat, Tanggal Lahir</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">5.</td>
            <td class="label">Jenis Kelamin</td>
            <td class="titik">:</td>
            <td class="opsi">
                <span class="kotak-opsi"></span> Laki-laki &nbsp;&nbsp;&nbsp;&nbsp;
                <span class="kotak-opsi"></span> Perempuan
            </td>
        </tr>
        <tr>
            <td class="no">6.</td>
            <td class="label">Agama</td>
            <td class="titik">:</td>
            <td class="opsi">
                <span class="kotak-opsi"></span> Islam &nbsp;
                <span class="kotak-opsi"></span> Kristen &nbsp;
                <span class="kotak-opsi"></span> Katolik &nbsp;
                <span class="kotak-opsi"></span> Hindu &nbsp;
                <span class="kotak-opsi"></span> Buddha &nbsp;
                <span class="kotak-opsi"></span> Konghucu
            </td>
        </tr>
        <tr>
            <td class="no">7.</td>
            <td class="label">Asal Sekolah (SD/MI)</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
    </table>

    <div class="bagian-judul">B. ALAMAT &amp; KONTAK</div>
    <table class="isian">
        <tr>
            <td class="no">1.</td>
            <td class="label">Alamat Lengkap</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no"></td>
            <td class="label"></td>
            <td class="titik"></td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">2.</td>
            <td class="label">No. HP / WhatsApp</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">3.</td>
            <td class="label">Nomor KIP / PIP (bila ada)</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
    </table>

    <div class="bagian-judul">C. DATA ORANG TUA / WALI</div>
    <table class="isian">
        <tr>
            <td class="no">1.</td>
            <td class="label">Nama Ayah Kandung</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">2.</td>
            <td class="label">Nama Ibu Kandung</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
        <tr>
            <td class="no">3.</td>
            <td class="label">Nama Wali (bila bersama wali)</td>
            <td class="titik">:</td>
            <td><div class="garis-isian"></div></td>
        </tr>
    </table>

    <table class="ttd">
        <tr>
            <td>
                <div>Mengetahui,</div>
                <div>Orang Tua / Wali Calon Murid</div>
                <div class="ruang"></div>
                <div>( .................................................. )</div>
            </td>
            <td>
                <div>{{ $tempat }}, ................................. 20......</div>
                <div>Calon Murid / Pendaftar</div>
                <div class="ruang"></div>
                <div>( .................................................. )</div>
            </td>
        </tr>
    </table>
</body>
</html>
