@php
    $namaMadrasah = strtoupper((string) ($kop['nama'] ?? config('sekolah.nama', 'Madrasah')));
    $instansi = (string) ($kop['instansi'] ?? '');
    $alamat = (string) ($kop['alamat'] ?? '');
@endphp
<div class="kop">
    @if ($instansi !== '')
        <div class="kop-instansi">{{ $instansi }}</div>
    @endif
    <div class="kop-nama">{{ $namaMadrasah }}</div>
    @if ($alamat !== '')
        <div class="kop-alamat">{{ $alamat }}</div>
    @endif
</div>
