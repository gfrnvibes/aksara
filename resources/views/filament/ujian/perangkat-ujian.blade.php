<x-filament-panels::page>
    @php
        $kegiatan = $this->kegiatan();
        $rekap = $this->rekap();
        $bolehKelola = $this->bolehKelola();
        $panitiaList = $kegiatan->panitia()->with('gtk')->get();
        $bukuTamuList = $kegiatan->bukuTamu()->get();
        $beritaAcaraList = $this->daftarBeritaAcara();
        $slotUjianList = $this->slotUjianResmi();
    @endphp

    {{-- Tab 4 Fase Administrasi Ujian --}}
    <div class="flex flex-wrap gap-1.5 border-b border-gray-200 pb-3 dark:border-white/10">
        @foreach ([
            'pra_ujian' => '1. Pra-Ujian',
            'pelaksanaan' => '2. Pelaksanaan Ujian',
            'pasca_ujian' => '3. Pasca-Ujian',
            'laporan' => '4. Laporan Pelaksanaan',
        ] as $kode => $label)
            <x-filament::button
                size="sm"
                :color="$tabAktif === $kode ? 'primary' : 'gray'"
                :outlined="$tabAktif !== $kode"
                wire:click="$set('tabAktif', '{{ $kode }}')"
            >
                {{ $label }}
            </x-filament::button>
        @endforeach
    </div>

    {{-- TAB 1: PRA-UJIAN --}}
    @if ($tabAktif === 'pra_ujian')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            {{-- Label Pintu Ruang --}}
            <x-filament::section heading="Label Pintu Ruang Ujian" icon="heroicon-o-tag" compact>
                <div class="flex items-center justify-between gap-2">
                    <x-filament::badge :color="$rekap['total_ruang'] > 0 ? 'success' : 'warning'">
                        {{ $rekap['total_ruang'] > 0 ? "{$rekap['total_ruang']} Ruang Siap Cetak" : 'Belum Ada Ruang' }}
                    </x-filament::badge>
                    <div class="flex gap-1.5">
                        <x-filament::button tag="a" size="sm" color="gray" outlined :href="\App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource::getUrl('denah', ['record' => $kegiatan])">
                            Atur Ruang
                        </x-filament::button>
                        @if ($rekap['total_ruang'] > 0)
                            <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('label-ruang')" target="_blank">
                                Cetak A4
                            </x-filament::button>
                        @endif
                    </div>
                </div>
            </x-filament::section>

            {{-- Tata Tertib --}}
            <x-filament::section heading="Tata Tertib Peserta & Pengawas" icon="heroicon-o-document-text" compact>
                <div class="flex items-center justify-between gap-2">
                    <x-filament::badge color="success">
                        {{ $kegiatan->tata_tertib_peserta ? 'Disesuaikan' : 'Template Bawaan' }}
                    </x-filament::badge>
                    <div class="flex gap-1.5">
                        @if ($bolehKelola)
                            <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('aturTataTertib')">
                                Edit Teks
                            </x-filament::button>
                        @endif
                        <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('tata-tertib')" target="_blank">
                            Cetak A4
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>

            {{-- Jadwal & Pengawas --}}
            <x-filament::section heading="Jadwal Ujian & Pengawas Ruang" icon="heroicon-o-calendar-days" compact>
                <div class="flex items-center justify-between gap-2">
                    <x-filament::badge :color="$rekap['total_sesi'] > 0 ? 'info' : 'warning'">
                        {{ $rekap['total_sesi'] }} Sesi · {{ $rekap['total_plot_pengawas'] }} Plot Pengawas
                    </x-filament::badge>
                    <div class="flex gap-1.5">
                        <x-filament::button tag="a" size="sm" color="gray" outlined :href="\App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource::getUrl('jadwal-pengawas', ['record' => $kegiatan])">
                            Atur Jadwal
                        </x-filament::button>
                        <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('jadwal-pengawas')" target="_blank">
                            Cetak
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>

            {{-- Program Kerja Panitia --}}
            <x-filament::section heading="Program Kerja Panitia Ujian" icon="heroicon-o-clipboard-document-list" compact>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <x-filament::badge :color="$kegiatan->program_kerja ? 'success' : 'warning'">
                        {{ $kegiatan->program_kerja ? 'Sudah Disusun' : 'Template Bawaan' }}
                    </x-filament::badge>
                    <div class="flex flex-wrap gap-1.5">
                        @if ($bolehKelola)
                            <x-filament::button size="sm" class="btn-ai-generate" icon="heroicon-o-sparkles" wire:click="mountAction('susunProgramKerjaAi')">
                                AI
                            </x-filament::button>
                            <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('aturProgramKerja')">
                                Edit
                            </x-filament::button>
                        @endif
                        <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('program-kerja')" target="_blank">
                            Cetak
                        </x-filament::button>
                    </div>
                </div>
            </x-filament::section>
        </div>

        {{-- Susunan Panitia --}}
        <x-filament::section heading="Susunan Panitia Ujian" icon="heroicon-o-user-group" compact>
            <x-slot name="afterHeader">
                @if ($bolehKelola)
                    <x-filament::button size="sm" icon="heroicon-o-plus" wire:click="mountAction('tambahPanitia')">
                        Tambah Panitia
                    </x-filament::button>
                @endif
            </x-slot>

            @if ($panitiaList->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada anggota panitia yang ditambahkan.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                <th class="py-2 pr-3">No</th>
                                <th class="py-2 pr-3">Nama GTK</th>
                                <th class="py-2 pr-3">Jabatan</th>
                                @if ($bolehKelola)
                                    <th class="py-2 text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($panitiaList as $index => $item)
                                <tr>
                                    <td class="py-2 pr-3">{{ $index + 1 }}</td>
                                    <td class="py-2 pr-3 font-medium">{{ $item->gtk->nama }}</td>
                                    <td class="py-2 pr-3"><x-filament::badge color="gray">{{ $item->jabatan }}</x-filament::badge></td>
                                    @if ($bolehKelola)
                                        <td class="py-2 text-right">
                                            <x-filament::button size="xs" color="danger" outlined wire:click="hapusPanitia({{ $item->id }})">
                                                Hapus
                                            </x-filament::button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Slot Ujian Resmi & Progres Kesiapan Soal --}}
        <x-filament::section heading="Slot Ujian Resmi &amp; Progres Soal" icon="heroicon-o-document-text" compact>
            <x-slot name="afterHeader">
                @if ($bolehKelola)
                    <x-filament::button size="sm" icon="heroicon-o-bolt" wire:click="mountAction('generateSlotUjian')">
                        Generate Slot Mapel &amp; Kelas
                    </x-filament::button>
                @endif
            </x-slot>

            @if ($slotUjianList->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada slot ujian resmi. Klik <strong>Generate Slot Mapel &amp; Kelas</strong> agar guru tinggal mengisi soal sesuai mapel &amp; kelasnya.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                <th class="py-2 pr-3">Mata Pelajaran</th>
                                <th class="py-2 pr-3">Kelas</th>
                                <th class="py-2 pr-3">Status Soal</th>
                                <th class="py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($slotUjianList as $slot)
                                @php
                                    $siap = $slot->butir_count > 0 || $slot->naskah_path !== null;
                                @endphp
                                <tr>
                                    <td class="py-2 pr-3 font-medium">{{ $slot->mataPelajaran->nama }}</td>
                                    <td class="py-2 pr-3">{{ \App\Filament\Resources\Kelas\KelasResource::getTingkatOptions()[$slot->tingkat] ?? $slot->tingkat }}</td>
                                    <td class="py-2 pr-3">
                                        <x-filament::badge :color="$siap ? 'success' : 'danger'">
                                            {{ $slot->naskah_path !== null ? 'Naskah MGMP · Siap Cetak' : ($slot->butir_count > 0 ? "{$slot->butir_count} soal · Siap Cetak" : '0 soal') }}
                                        </x-filament::badge>
                                    </td>
                                    <td class="py-2 text-right">
                                        <x-filament::button tag="a" size="xs" color="gray" outlined :href="\App\Filament\Ujian\Resources\Ujians\UjianResource::getUrl('edit', ['record' => $slot])">
                                            Isi / Edit Soal
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- TAB 2: PELAKSANAAN UJIAN --}}
    @if ($tabAktif === 'pelaksanaan')
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <x-filament::section heading="Daftar Hadir Panitia & Pengawas" icon="heroicon-o-clipboard-document-check" compact>
                <div class="flex items-center justify-between gap-2">
                    <x-filament::badge color="info">{{ $rekap['total_panitia'] }} Panitia · {{ $rekap['total_plot_pengawas'] }} Pengawas</x-filament::badge>
                    <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('daftar-hadir-panitia-pengawas')" target="_blank">
                        Cetak A4
                    </x-filament::button>
                </div>
            </x-filament::section>

            <x-filament::section heading="Bukti Serah Terima Naskah & LJK" icon="heroicon-o-arrows-right-left" compact>
                <div class="flex items-center justify-between gap-2">
                    <x-filament::badge color="info">{{ $rekap['total_sesi'] }} Sesi Ujian</x-filament::badge>
                    <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('serah-terima')" target="_blank">
                        Cetak A4
                    </x-filament::button>
                </div>
            </x-filament::section>
        </div>

        {{-- Berita Acara Pelaksanaan Ujian --}}
        <x-filament::section heading="Berita Acara Pelaksanaan Ujian (per Sesi & Ruang)" icon="heroicon-o-document-check" compact>
            <x-slot name="afterHeader">
                <x-filament::button tag="a" size="sm" color="gray" outlined icon="heroicon-o-printer" :href="$this->urlCetak('berita-acara')" target="_blank">
                    Cetak Semua
                </x-filament::button>
            </x-slot>

            @if ($beritaAcaraList === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada sesi &amp; ruang ujian. Atur jadwal dan ruang terlebih dahulu.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                <th class="py-2 pr-3">Tanggal &amp; Jam</th>
                                <th class="py-2 pr-3">Mapel</th>
                                <th class="py-2 pr-3">Ruang</th>
                                <th class="py-2 pr-3">Pengawas</th>
                                <th class="py-2 pr-3">Hadir / Tidak</th>
                                <th class="py-2 pr-3">Status</th>
                                <th class="py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($beritaAcaraList as $ba)
                                <tr>
                                    <td class="py-2 pr-3 text-xs">{{ $ba['tanggal'] }}<br><span class="font-mono text-gray-500">{{ $ba['jam'] }}</span></td>
                                    <td class="py-2 pr-3 font-medium">{{ $ba['mapel'] }}</td>
                                    <td class="py-2 pr-3">{{ $ba['ruang'] }}</td>
                                    <td class="py-2 pr-3 text-xs">{{ $ba['pengawas'] }}</td>
                                    <td class="py-2 pr-3 font-mono text-xs">
                                        {{ $ba['jumlah_hadir'] !== null ? "{$ba['jumlah_hadir']} / {$ba['jumlah_tidak_hadir']}" : '—' }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        <x-filament::badge :color="$ba['disahkan'] ? 'success' : 'warning'">
                                            {{ $ba['disahkan'] ? 'Terisi' : 'Belum' }}
                                        </x-filament::badge>
                                    </td>
                                    <td class="py-2 text-right">
                                        <div class="inline-flex gap-1">
                                            @if ($bolehKelola)
                                                <x-filament::button size="xs" color="gray" outlined wire:click="mountAction('isiBeritaAcara', { jadwal_id: {{ $ba['jadwal_id'] }}, ruang_id: {{ $ba['ruang_id'] }} })">
                                                    Isi
                                                </x-filament::button>
                                            @endif
                                            <x-filament::button tag="a" size="xs" icon="heroicon-o-printer" :href="$this->urlCetak('berita-acara', ['jadwal_id' => $ba['jadwal_id'], 'ruang_id' => $ba['ruang_id']])" target="_blank">
                                                Cetak
                                            </x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Buku Tamu / Monitoring --}}
        <x-filament::section heading="Buku Tamu & Monitoring Ujian" icon="heroicon-o-book-open" compact>
            <x-slot name="afterHeader">
                <div class="flex gap-1.5">
                    @if ($bolehKelola)
                        <x-filament::button size="sm" icon="heroicon-o-plus" wire:click="mountAction('tambahBukuTamu')">
                            Catat Tamu
                        </x-filament::button>
                    @endif
                    <x-filament::button tag="a" size="sm" color="gray" outlined icon="heroicon-o-printer" :href="$this->urlCetak('buku-tamu')" target="_blank">
                        Cetak
                    </x-filament::button>
                </div>
            </x-slot>

            @if ($bukuTamuList->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada catatan tamu atau monitoring ujian.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                <th class="py-2 pr-3">Tanggal</th>
                                <th class="py-2 pr-3">Nama &amp; Jabatan</th>
                                <th class="py-2 pr-3">Catatan Monitoring</th>
                                @if ($bolehKelola)
                                    <th class="py-2 text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($bukuTamuList as $tamu)
                                <tr>
                                    <td class="py-2 pr-3 text-xs">{{ $tamu->tanggal->translatedFormat('d M Y') }}</td>
                                    <td class="py-2 pr-3">
                                        <div class="font-medium">{{ $tamu->nama_tamu }}</div>
                                        @if ($tamu->jabatan_instansi)
                                            <div class="text-xs text-gray-500">{{ $tamu->jabatan_instansi }}</div>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 text-xs">{{ $tamu->keperluan_catatan }}</td>
                                    @if ($bolehKelola)
                                        <td class="py-2 text-right">
                                            <x-filament::button size="xs" color="danger" outlined wire:click="hapusBukuTamu({{ $tamu->id }})">
                                                Hapus
                                            </x-filament::button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Slot Ujian Resmi & Progres Kesiapan Soal --}}
        <x-filament::section heading="Slot Ujian Resmi &amp; Progres Soal" icon="heroicon-o-document-text" compact>
            <x-slot name="afterHeader">
                @if ($bolehKelola)
                    <x-filament::button size="sm" icon="heroicon-o-bolt" wire:click="mountAction('generateSlotUjian')">
                        Generate Slot Mapel &amp; Kelas
                    </x-filament::button>
                @endif
            </x-slot>

            @if ($slotUjianList->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada slot ujian resmi. Klik <strong>Generate Slot Mapel &amp; Kelas</strong> agar guru tinggal mengisi soal sesuai mapel &amp; kelasnya.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                <th class="py-2 pr-3">Mata Pelajaran</th>
                                <th class="py-2 pr-3">Kelas</th>
                                <th class="py-2 pr-3">Status Soal</th>
                                <th class="py-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($slotUjianList as $slot)
                                @php
                                    $siap = $slot->butir_count > 0 || $slot->naskah_path !== null;
                                @endphp
                                <tr>
                                    <td class="py-2 pr-3 font-medium">{{ $slot->mataPelajaran->nama }}</td>
                                    <td class="py-2 pr-3">{{ \App\Filament\Resources\Kelas\KelasResource::getTingkatOptions()[$slot->tingkat] ?? $slot->tingkat }}</td>
                                    <td class="py-2 pr-3">
                                        <x-filament::badge :color="$siap ? 'success' : 'danger'">
                                            {{ $slot->naskah_path !== null ? 'Naskah MGMP · Siap Cetak' : ($slot->butir_count > 0 ? "{$slot->butir_count} soal · Siap Cetak" : '0 soal') }}
                                        </x-filament::badge>
                                    </td>
                                    <td class="py-2 text-right">
                                        <x-filament::button tag="a" size="xs" color="gray" outlined :href="\App\Filament\Ujian\Resources\Ujians\UjianResource::getUrl('edit', ['record' => $slot])">
                                            Isi / Edit Soal
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- TAB 3: PASCA-UJIAN --}}
    @if ($tabAktif === 'pasca_ujian')
        <x-filament::section heading="Rekap Nilai & Ketuntasan KKM per Mata Pelajaran" icon="heroicon-o-chart-bar" compact>
            <x-slot name="afterHeader">
                <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('rekap-kkm')" target="_blank">
                    Cetak Rekap KKM
                </x-filament::button>
            </x-slot>

            @if ($rekap['rekap_ujian'] === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">Belum ada Ujian yang ditautkan ke kegiatan ujian ini.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                <th class="py-2 pr-3">Mata Pelajaran</th>
                                <th class="py-2 pr-3">Tingkat</th>
                                <th class="py-2 pr-3">KKM</th>
                                <th class="py-2 pr-3">Dinilai</th>
                                <th class="py-2 pr-3">Rata-rata</th>
                                <th class="py-2 pr-3">Ketuntasan</th>
                                <th class="py-2 text-right">Tautan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($rekap['rekap_ujian'] as $u)
                                <tr>
                                    <td class="py-2 pr-3 font-medium">
                                        {{ $u['mapel'] }}
                                        <div class="text-xs font-normal text-gray-500">{{ $u['nama'] }}</div>
                                    </td>
                                    <td class="py-2 pr-3">{{ \App\Filament\Resources\Kelas\KelasResource::getTingkatOptions()[$u['tingkat']] ?? $u['tingkat'] }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $u['kkm'] }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $u['jumlah_dinilai'] }} / {{ $u['jumlah_peserta'] }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $u['rata_rata'] ?? '—' }}</td>
                                    <td class="py-2 pr-3">
                                        @if ($u['persen_tuntas'] !== null)
                                            <x-filament::badge :color="$u['persen_tuntas'] >= 75 ? 'success' : 'warning'">
                                                {{ $u['jumlah_tuntas'] }} tuntas ({{ $u['persen_tuntas'] }}%)
                                            </x-filament::badge>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="py-2 text-right">
                                        <div class="inline-flex gap-1">
                                            <x-filament::button tag="a" size="xs" color="gray" outlined :href="\App\Filament\Ujian\Resources\Ujians\UjianResource::getUrl('nilai', ['record' => $u['id']])">
                                                Nilai
                                            </x-filament::button>
                                            <x-filament::button tag="a" size="xs" color="gray" outlined :href="\App\Filament\Ujian\Resources\Ujians\UjianResource::getUrl('analisis', ['record' => $u['id']])">
                                                Analisis
                                            </x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        @if ($rekap['rekap_kelas'] !== [])
            <x-filament::section heading="Rekap Ketuntasan per Kelas" icon="heroicon-o-academic-cap" compact>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                <th class="py-2 pr-3">Kelas</th>
                                <th class="py-2 pr-3">Total Lembar Dinilai</th>
                                <th class="py-2 pr-3">Tuntas KKM</th>
                                <th class="py-2 pr-3">Rata-rata</th>
                                <th class="py-2">Persentase Tuntas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                            @foreach ($rekap['rekap_kelas'] as $k)
                                <tr>
                                    <td class="py-2 pr-3 font-medium">{{ $k['kelas'] }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $k['jumlah_dinilai'] }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $k['jumlah_tuntas'] }}</td>
                                    <td class="py-2 pr-3 font-mono">{{ $k['rata_rata'] ?? '—' }}</td>
                                    <td class="py-2">
                                        <x-filament::badge :color="($k['persen_tuntas'] ?? 0) >= 75 ? 'success' : 'warning'">
                                            {{ $k['persen_tuntas'] ?? 0 }}%
                                        </x-filament::badge>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @endif
    @endif

    {{-- TAB 4: LAPORAN PELAKSANAAN UJIAN --}}
    @if ($tabAktif === 'laporan')
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <x-filament::section compact>
                <div class="text-xs font-medium text-gray-500">Peserta Terpetakan</div>
                <div class="mt-1 text-2xl font-semibold">{{ $rekap['total_peserta_terpetakan'] }}</div>
                <div class="text-xs text-gray-500">{{ $rekap['total_ruang'] }} ruang ujian</div>
            </x-filament::section>
            <x-filament::section compact>
                <div class="text-xs font-medium text-gray-500">Kehadiran (Berita Acara)</div>
                <div class="mt-1 text-2xl font-semibold text-emerald-600">
                    {{ $rekap['persen_kehadiran'] !== null ? $rekap['persen_kehadiran'].'%' : '—' }}
                </div>
                <div class="text-xs text-gray-500">{{ $rekap['total_berita_acara_disahkan'] }} berita acara disahkan</div>
            </x-filament::section>
            <x-filament::section compact>
                <div class="text-xs font-medium text-gray-500">Rata-rata Nilai</div>
                <div class="mt-1 text-2xl font-semibold text-sky-600">{{ $rekap['rata_rata_keseluruhan'] ?? '—' }}</div>
                <div class="text-xs text-gray-500">Seluruh mapel dinilai</div>
            </x-filament::section>
            <x-filament::section compact>
                <div class="text-xs font-medium text-gray-500">Ketuntasan KKM</div>
                <div class="mt-1 text-2xl font-semibold text-amber-600">
                    {{ $rekap['persen_tuntas_keseluruhan'] !== null ? $rekap['persen_tuntas_keseluruhan'].'%' : '—' }}
                </div>
                <div class="text-xs text-gray-500">Mencapai batas KKM</div>
            </x-filament::section>
        </div>

        <x-filament::section heading="Evaluasi & Tindak Lanjut Pelaksanaan Ujian" icon="heroicon-o-document-chart-bar" compact>
            <x-slot name="afterHeader">
                <div class="flex gap-1.5">
                    @if ($bolehKelola)
                        <x-filament::button size="sm" color="gray" outlined wire:click="mountAction('simpanEvaluasi')">
                            Edit Evaluasi
                        </x-filament::button>
                    @endif
                    <x-filament::button tag="a" size="sm" icon="heroicon-o-printer" :href="$this->urlCetak('laporan')" target="_blank">
                        Cetak Laporan Pelaksanaan
                    </x-filament::button>
                </div>
            </x-slot>

            <p class="whitespace-pre-line text-sm text-gray-700 dark:text-gray-300">
                {{ $kegiatan->evaluasi_pelaksanaan ?: 'Belum ada catatan evaluasi pelaksanaan. Klik "Edit Evaluasi" untuk menambahkan ringkasan kendala dan tindak lanjut sebelum mencetak laporan akhir.' }}
            </p>
        </x-filament::section>
    @endif
</x-filament-panels::page>
