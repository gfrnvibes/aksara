<x-filament-panels::page>
    <div class="space-y-6">
        <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-3 dark:border-white/10">
            <x-filament::button
                :color="$tab === 'siswa' ? 'primary' : 'gray'"
                wire:click="$set('tab', 'siswa')"
            >
                Daftar Siswa (EMIS)
            </x-filament::button>
            <x-filament::button
                :color="$tab === 'gtk' ? 'primary' : 'gray'"
                wire:click="$set('tab', 'gtk')"
            >
                Data GTK — Guru &amp; Tendik (EMIS)
            </x-filament::button>
        </div>

        @if ($tab === 'siswa')
            <x-filament::section
                heading="Unggah File Export Daftar Siswa EMIS (.xlsx)"
                description="Cocokkan data otomatis berdasarkan NISN/NIK, deteksi perubahan kelas, siswa baru, dan siswa yang tidak lagi aktif di EMIS untuk dicatat mutasinya."
            >
                <form wire:submit="analisisSiswa" class="space-y-4">
                    <div>
                        <input
                            type="file"
                            wire:model="fileSiswa"
                            accept=".xlsx"
                            multiple
                            class="block w-full text-sm text-gray-700 file:mr-4 file:rounded-md file:border-0 file:bg-primary-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-primary-500 dark:text-gray-200"
                        />
                        <p class="mt-1 text-xs text-gray-500">Bisa pilih beberapa file Excel sekaligus (misal Kelas 7, Kelas 8, dan Kelas 9).</p>
                        @if (count($fileSiswa) > 0)
                            <p class="mt-1 text-xs font-medium text-primary-600">{{ count($fileSiswa) }} file dipilih.</p>
                        @endif
                        @error('fileSiswa')
                            <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                        @enderror
                        @error('fileSiswa.*')
                            <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                        <input type="checkbox" wire:model="cekSemuaSiswaAktif" class="rounded border-gray-300 text-primary-600" />
                        <span>Cek siswa hilang terhadap <strong>semua siswa aktif</strong> (centang jika file Excel berisi seluruh kelas madrasah)</span>
                    </label>

                    <div class="flex items-center gap-3">
                        <x-filament::button type="submit" wire:loading.attr="disabled">
                            Analisis &amp; Pratinjau Diff
                        </x-filament::button>
                        <span wire:loading wire:target="fileSiswa,analisisSiswa" class="text-sm text-gray-500">
                            Memproses file Excel EMIS...
                        </span>
                    </div>
                </form>
            </x-filament::section>

            @if ($hasilSiswa !== null)
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-6">
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Siswa Baru</div>
                        <div class="mt-1 text-2xl font-bold text-success-600">{{ count($hasilSiswa['baru']) }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Tidak Aktif (Mutasi)</div>
                        <div class="mt-1 text-2xl font-bold text-danger-600">{{ count($hasilSiswa['tidak_aktif']) }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Diperbarui</div>
                        <div class="mt-1 text-2xl font-bold text-primary-600">{{ count($hasilSiswa['diperbarui']) }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Reaktivasi</div>
                        <div class="mt-1 text-2xl font-bold text-info-600">{{ count($hasilSiswa['reaktivasi']) }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Hilang dari EMIS</div>
                        <div class="mt-1 text-2xl font-bold text-warning-600">{{ count($hasilSiswa['hilang']) }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Sudah Sinkron</div>
                        <div class="mt-1 text-2xl font-bold text-gray-500">{{ $hasilSiswa['tidak_berubah'] }}</div>
                    </div>
                </div>

                @if (count($hasilSiswa['kelas_terdeteksi'] ?? []) > 0)
                    <x-filament::section
                        heading="Pemetaan Kelas EMIS → Kelas Aksara"
                        description="Nama rombel EMIS dinormalisasi otomatis (misal '8' → 'VIII', '9' → 'IX', 'VIII.A' → 'VIII-A'). Anda juga bisa memilih langsung kelas tujuan di Aksara agar tidak ada kelas duplikat."
                    >
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                    <tr>
                                        <th class="py-2 pr-3">Nama di Excel EMIS</th>
                                        <th class="py-2 pr-3">Normalisasi</th>
                                        <th class="py-2">Target Kelas di Aksara</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                    @foreach ($hasilSiswa['kelas_terdeteksi'] as $kelasItem)
                                        <tr>
                                            <td class="py-2 pr-3 font-medium">{{ $kelasItem['label_emis'] }}</td>
                                            <td class="py-2 pr-3 font-mono text-xs text-gray-500">{{ $kelasItem['nama'] }} (Tingkat {{ $kelasItem['tingkat'] }})</td>
                                            <td class="py-2">
                                                <select wire:model="pemetaanKelas.{{ $kelasItem['kunci'] }}" class="rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800">
                                                    <option value="">Buat kelas baru: {{ $kelasItem['nama'] }}</option>
                                                    @foreach ($daftarKelasAksara as $kelasId => $kelasNama)
                                                        <option value="{{ $kelasId }}">Gunakan kelas: {{ $kelasNama }}</option>
                                                    @endforeach
                                                    <option value="__skip__">Kosongkan kelas</option>
                                                </select>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-filament::section>
                @endif

                @if (count($hasilSiswa['baru']) > 0)
                    <x-filament::section heading="Siswa Baru di EMIS ({{ count($hasilSiswa['baru']) }})">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                    <tr>
                                        <th class="py-2 pr-3">Nama Lengkap</th>
                                        <th class="py-2 pr-3">NISN</th>
                                        <th class="py-2 pr-3">Kelas</th>
                                        <th class="py-2 pr-3">Catat Pindah Masuk?</th>
                                        <th class="py-2">Sekolah Asal (Opsional)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                    @foreach ($hasilSiswa['baru'] as $item)
                                        <tr>
                                            <td class="py-2 pr-3 font-medium">{{ $item['nama_lengkap'] }}</td>
                                            <td class="py-2 pr-3 font-mono text-xs">{{ $item['nisn'] ?? '-' }}</td>
                                            <td class="py-2 pr-3">{{ $item['kelas_nama'] }}</td>
                                            <td class="py-2 pr-3">
                                                <input type="checkbox" wire:model="opsiBaru.{{ $item['key'] }}.catat_pindah_masuk" class="rounded border-gray-300 text-primary-600" />
                                            </td>
                                            <td class="py-2">
                                                <input
                                                    type="text"
                                                    wire:model="opsiBaru.{{ $item['key'] }}.sekolah"
                                                    placeholder="Sekolah asal..."
                                                    class="w-full rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800"
                                                />
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-filament::section>
                @endif

                @if (count($hasilSiswa['tidak_aktif']) > 0)
                    <x-filament::section
                        heading="Siswa Tidak Aktif di EMIS ({{ count($hasilSiswa['tidak_aktif']) }})"
                        description="Default dicatat sebagai mutasi Pindah Keluar jika tidak diubah. Anda dapat mengganti jenis mutasi atau mengisi Sekolah Tujuan dan Alasan."
                    >
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                    <tr>
                                        <th class="py-2 pr-3">Nama Lengkap</th>
                                        <th class="py-2 pr-3">NISN / Kelas</th>
                                        <th class="py-2 pr-3">Jenis Mutasi</th>
                                        <th class="py-2 pr-3">Sekolah Tujuan</th>
                                        <th class="py-2">Alasan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                    @foreach ($hasilSiswa['tidak_aktif'] as $item)
                                        <tr>
                                            <td class="py-2 pr-3 font-medium">{{ $item['nama_lengkap'] }}</td>
                                            <td class="py-2 pr-3 text-xs text-gray-500">{{ $item['nisn'] ?? '-' }} · {{ $item['kelas_nama'] }}</td>
                                            <td class="py-2 pr-3">
                                                <select wire:model="opsiTidakAktif.{{ $item['key'] }}.aksi" class="rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800">
                                                    <option value="pindah">Pindah Keluar</option>
                                                    <option value="keluar">Keluar / Mengundurkan Diri</option>
                                                    <option value="meninggal">Meninggal Dunia</option>
                                                    <option value="lulus">Lulus</option>
                                                    <option value="abaikan">Abaikan</option>
                                                </select>
                                            </td>
                                            <td class="py-2 pr-3">
                                                <input type="text" wire:model="opsiTidakAktif.{{ $item['key'] }}.sekolah" placeholder="Sekolah tujuan..." class="w-full rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800" />
                                            </td>
                                            <td class="py-2">
                                                <input type="text" wire:model="opsiTidakAktif.{{ $item['key'] }}.alasan" placeholder="Alasan..." class="w-full rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800" />
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-filament::section>
                @endif

                @if (count($hasilSiswa['hilang']) > 0)
                    <x-filament::section
                        heading="Siswa Aktif di Aksara yang Tidak Ada di EMIS ({{ count($hasilSiswa['hilang']) }})"
                        description="Pilih jenis mutasi atau kelulusan untuk masing-masing siswa. Biarkan 'Abaikan' jika tidak ingin mengubah statusnya."
                    >
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="border-b border-gray-200 text-xs uppercase text-gray-500 dark:border-white/10">
                                    <tr>
                                        <th class="py-2 pr-3">Nama Siswa</th>
                                        <th class="py-2 pr-3">NIS / Kelas</th>
                                        <th class="py-2 pr-3">Tindakan</th>
                                        <th class="py-2 pr-3">Sekolah Tujuan</th>
                                        <th class="py-2">Alasan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                    @foreach ($hasilSiswa['hilang'] as $item)
                                        @php($sid = (string) $item['siswa_id'])
                                        <tr>
                                            <td class="py-2 pr-3 font-medium">{{ $item['nama_lengkap'] }}</td>
                                            <td class="py-2 pr-3 text-xs text-gray-500">{{ $item['nis'] }} · {{ $item['kelas'] }}</td>
                                            <td class="py-2 pr-3">
                                                <select wire:model="opsiHilang.{{ $sid }}.aksi" class="rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800">
                                                    <option value="abaikan">Abaikan</option>
                                                    <option value="pindah">Pindah Keluar</option>
                                                    <option value="keluar">Keluar / Mengundurkan Diri</option>
                                                    <option value="meninggal">Meninggal Dunia</option>
                                                    <option value="lulus">Lulus</option>
                                                </select>
                                            </td>
                                            <td class="py-2 pr-3">
                                                <input type="text" wire:model="opsiHilang.{{ $sid }}.sekolah" placeholder="Opsional..." class="w-full rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800" />
                                            </td>
                                            <td class="py-2">
                                                <input type="text" wire:model="opsiHilang.{{ $sid }}.alasan" placeholder="Opsional..." class="w-full rounded-md border-gray-300 text-sm dark:border-white/15 dark:bg-gray-800" />
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </x-filament::section>
                @endif

                @if (count($hasilSiswa['reaktivasi']) > 0)
                    <x-filament::section heading="Siswa Reaktivasi ({{ count($hasilSiswa['reaktivasi']) }})">
                        <div class="space-y-2 text-sm">
                            @foreach ($hasilSiswa['reaktivasi'] as $item)
                                @php($sid = (string) $item['siswa_id'])
                                <label class="flex items-center gap-2">
                                    <input type="checkbox" wire:model="opsiReaktivasi.{{ $sid }}" class="rounded border-gray-300 text-primary-600" />
                                    <span class="font-medium">{{ $item['nama_lengkap'] }}</span>
                                    <span class="text-xs text-gray-500">({{ $item['status_lama'] }} → Aktif di {{ $item['kelas_baru'] }})</span>
                                </label>
                            @endforeach
                        </div>
                    </x-filament::section>
                @endif

                @if (count($hasilSiswa['diperbarui']) > 0)
                    <x-filament::section heading="Data Siswa yang Akan Diperbarui ({{ count($hasilSiswa['diperbarui']) }})" collapsible collapsed>
                        <ul class="divide-y divide-gray-100 text-sm dark:divide-white/5">
                            @foreach ($hasilSiswa['diperbarui'] as $item)
                                <li class="py-1.5">
                                    <span class="font-medium">{{ $item['nama_lengkap'] }}</span>
                                    <span class="text-xs text-gray-500"> — {{ implode(', ', $item['perubahan']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-filament::section>
                @endif

                <div class="flex justify-end">
                    <x-filament::button color="success" wire:click="terapkanSiswa" wire:loading.attr="disabled">
                        Terapkan Sinkronisasi Data Siswa
                    </x-filament::button>
                </div>
            @endif
        @else
            <x-filament::section
                heading="Unggah File Export Data GTK EMIS (.xlsx)"
                description="Otomatis membaca 2 sheet: Guru dan Tenaga Kependidikan, membersihkan tanda petik di NIK/NUPTK/HP, dan memperbarui data tanpa duplikat."
            >
                <form wire:submit="analisisGtk" class="space-y-4">
                    <div>
                        <input
                            type="file"
                            wire:model="fileGtk"
                            accept=".xlsx"
                            multiple
                            class="block w-full text-sm text-gray-700 file:mr-4 file:rounded-md file:border-0 file:bg-primary-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-primary-500 dark:text-gray-200"
                        />
                        <p class="mt-1 text-xs text-gray-500">Bisa pilih satu atau beberapa file Excel GTK sekaligus.</p>
                        @if (count($fileGtk) > 0)
                            <p class="mt-1 text-xs font-medium text-primary-600">{{ count($fileGtk) }} file dipilih.</p>
                        @endif
                        @error('fileGtk')
                            <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                        @enderror
                        @error('fileGtk.*')
                            <p class="mt-1 text-sm text-danger-600">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex items-center gap-3">
                        <x-filament::button type="submit" wire:loading.attr="disabled">
                            Analisis &amp; Pratinjau GTK
                        </x-filament::button>
                        <span wire:loading wire:target="fileGtk,analisisGtk" class="text-sm text-gray-500">
                            Memproses file Excel GTK EMIS...
                        </span>
                    </div>
                </form>
            </x-filament::section>

            @if ($hasilGtk !== null)
                <div class="grid grid-cols-3 gap-3">
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">GTK Baru</div>
                        <div class="mt-1 text-2xl font-bold text-success-600">{{ count($hasilGtk['baru']) }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Diperbarui</div>
                        <div class="mt-1 text-2xl font-bold text-primary-600">{{ count($hasilGtk['diperbarui']) }}</div>
                    </div>
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-white/10 dark:bg-gray-900">
                        <div class="text-xs text-gray-500">Sudah Sinkron</div>
                        <div class="mt-1 text-2xl font-bold text-gray-500">{{ $hasilGtk['tidak_berubah'] }}</div>
                    </div>
                </div>

                @if (count($hasilGtk['baru']) > 0)
                    <x-filament::section heading="GTK Baru ({{ count($hasilGtk['baru']) }})">
                        <ul class="divide-y divide-gray-100 text-sm dark:divide-white/5">
                            @foreach ($hasilGtk['baru'] as $item)
                                <li class="py-1.5">
                                    <span class="font-medium">{{ $item['nama'] }}</span>
                                    <span class="text-xs text-gray-500"> — {{ strtoupper($item['jenis_gtk']) }} · {{ $item['nuptk'] ?? $item['nik'] ?? '-' }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-filament::section>
                @endif

                @if (count($hasilGtk['diperbarui']) > 0)
                    <x-filament::section heading="GTK Diperbarui ({{ count($hasilGtk['diperbarui']) }})">
                        <ul class="divide-y divide-gray-100 text-sm dark:divide-white/5">
                            @foreach ($hasilGtk['diperbarui'] as $item)
                                <li class="py-1.5">
                                    <span class="font-medium">{{ $item['nama'] }}</span>
                                    <span class="text-xs text-gray-500"> — {{ implode(', ', $item['perubahan']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </x-filament::section>
                @endif

                <div class="flex justify-end">
                    <x-filament::button color="success" wire:click="terapkanGtk" wire:loading.attr="disabled">
                        Terapkan Sinkronisasi Data GTK
                    </x-filament::button>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
