<x-filament-panels::page>
    @php
        $ruangList = $this->daftarRuang();
        $hariList = $this->jadwalPerHari();
        $bolehKelola = $this->bolehKelola();
    @endphp

    @if ($ruangList->isEmpty())
        <x-filament::section>
            <div class="py-8 text-center">
                <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                    Belum ada ruang ujian yang dibuat untuk kegiatan ini.
                </p>
                <div class="mt-3">
                    <x-filament::button
                        tag="a"
                        size="sm"
                        :href="\App\Filament\Ujian\Resources\KegiatanUjians\KegiatanUjianResource::getUrl('denah', ['record' => $this->kegiatan()])"
                    >
                        Atur Ruang &amp; Denah Terlebih Dahulu
                    </x-filament::button>
                </div>
            </div>
        </x-filament::section>
    @elseif ($hariList === [])
        <x-filament::section>
            <div class="py-8 text-center">
                <p class="text-sm font-medium text-gray-700 dark:text-gray-300">
                    Belum ada jadwal mapel ujian. Tambahkan slot mapel/sesi terlebih dahulu menggunakan tombol <strong>Tambah Mapel / Sesi</strong> di atas, lalu klik ikon <strong>+</strong> pada tiap ruang untuk memilih pengawas.
                </p>
            </div>
        </x-filament::section>
    @else
        <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
            @foreach ($hariList as $hari)
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs dark:border-white/10 dark:bg-gray-900">
                    <div class="border-b border-gray-200 bg-gray-50 px-3 py-2 text-center text-xs font-semibold tracking-wide text-gray-800 dark:border-white/10 dark:bg-white/5 dark:text-gray-100">
                        {{ $hari['label'] }}
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full border-collapse text-xs">
                            <thead>
                                <tr class="border-b border-gray-200 bg-gray-50/70 text-[11px] font-semibold text-gray-600 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                    <th class="w-36 border-e border-gray-200 px-2.5 py-2 text-left dark:border-white/10">Mapel / Waktu</th>
                                    @foreach ($ruangList as $ruang)
                                        <th class="min-w-24 border-e border-gray-200 px-2 py-2 text-center last:border-e-0 dark:border-white/10">
                                            {{ $ruang->nama }}
                                        </th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 dark:divide-white/10">
                                @foreach ($hari['sesi'] as $sesi)
                                    @if ($sesi->is_istirahat)
                                        <tr class="bg-gray-50 dark:bg-white/5">
                                            <td colspan="{{ 1 + $ruangList->count() }}" class="px-3 py-1.5 text-center text-[11px] italic text-gray-500 dark:text-gray-400">
                                                @if ($bolehKelola)
                                                    <button
                                                        type="button"
                                                        wire:click="mountAction('ubahSesi', { jadwal_id: {{ $sesi->id }} })"
                                                        class="hover:underline"
                                                    >
                                                        {{ $sesi->rentangJam() }} · {{ $sesi->nama_mapel }}
                                                    </button>
                                                @else
                                                    {{ $sesi->rentangJam() }} · {{ $sesi->nama_mapel }}
                                                @endif
                                            </td>
                                        </tr>
                                    @else
                                        <tr>
                                            <td class="border-e border-gray-200 px-2.5 py-2 align-middle dark:border-white/10">
                                                @if ($bolehKelola)
                                                    <button
                                                        type="button"
                                                        wire:click="mountAction('ubahSesi', { jadwal_id: {{ $sesi->id }} })"
                                                        class="text-left group"
                                                        title="Klik untuk ubah atau hapus sesi"
                                                    >
                                                        <div class="font-semibold text-gray-900 group-hover:underline dark:text-white">
                                                            {{ $sesi->nama_mapel }}
                                                            @if ($sesi->tingkat)
                                                                <span class="text-[10px] font-normal text-gray-500">(Kls {{ \App\Filament\Resources\Kelas\KelasResource::getTingkatOptions()[$sesi->tingkat] ?? $sesi->tingkat }})</span>
                                                            @endif
                                                        </div>
                                                        <div class="font-mono text-[11px] text-gray-500 dark:text-gray-400">
                                                            {{ $sesi->rentangJam() }}
                                                        </div>
                                                    </button>
                                                @else
                                                    <div class="font-semibold text-gray-900 dark:text-white">{{ $sesi->nama_mapel }}</div>
                                                    <div class="font-mono text-[11px] text-gray-500 dark:text-gray-400">{{ $sesi->rentangJam() }}</div>
                                                @endif
                                            </td>

                                            @foreach ($ruangList as $ruang)
                                                @php
                                                    $plot = $sesi->pengawasSesi->firstWhere('ruang_ujian_id', $ruang->id);
                                                @endphp
                                                <td class="border-e border-gray-200 px-1.5 py-1.5 text-center align-middle last:border-e-0 dark:border-white/10">
                                                    @if ($bolehKelola)
                                                        <button
                                                            type="button"
                                                            wire:click="mountAction('aturPengawas', { jadwal_id: {{ $sesi->id }}, ruang_id: {{ $ruang->id }} })"
                                                            class="inline-flex min-h-8 w-full items-center justify-center rounded-md px-1.5 py-1 text-[11px] transition {{ $plot?->pengawas ? 'bg-emerald-50 font-medium text-emerald-800 ring-1 ring-emerald-200 hover:bg-emerald-100 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/30' : 'text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-white/10 dark:hover:text-gray-200' }}"
                                                            title="{{ $plot?->pengawas ? 'Klik untuk ganti pengawas' : 'Pilih pengawas' }}"
                                                        >
                                                            {{ $plot?->pengawas?->nama ?? '+' }}
                                                        </button>
                                                    @else
                                                        <span class="text-[11px] {{ $plot?->pengawas ? 'font-medium text-gray-800 dark:text-gray-200' : 'text-gray-400' }}">
                                                            {{ $plot?->pengawas?->nama ?? '—' }}
                                                        </span>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</x-filament-panels::page>
