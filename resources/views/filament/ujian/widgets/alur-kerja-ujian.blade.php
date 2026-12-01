@php
    $langkah = $this->langkah();
@endphp

<x-filament-widgets::widget>
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-2xs dark:border-white/10 dark:bg-gray-900">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-gray-900 dark:text-white">Panduan Alur Kerja Ujian (3 Langkah)</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400">Ikuti urutan berikut dari menyiapkan soal hingga mencetak dokumen dan mengisi nilai.</p>
            </div>
        </div>

        <div class="grid gap-3 md:grid-cols-3">
            @foreach ($langkah as $item)
                <div class="flex flex-col justify-between rounded-xl border border-gray-200 bg-gray-50/70 p-3.5 dark:border-white/10 dark:bg-white/5">
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="rounded-md bg-emerald-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                                {{ $item['nomor'] }}
                            </span>
                            <x-filament::icon :icon="$item['ikon']" class="size-4 text-emerald-600 dark:text-emerald-400" />
                        </div>
                        <h3 class="mt-2 text-sm font-semibold text-gray-900 dark:text-white">{{ $item['judul'] }}</h3>
                        <p class="mt-1 text-xs leading-relaxed text-gray-600 dark:text-gray-300">{{ $item['keterangan'] }}</p>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2 pt-2 border-t border-gray-200/70 dark:border-white/10">
                        <a
                            href="{{ $item['aksi_url'] }}"
                            class="inline-flex items-center rounded-lg bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700"
                        >
                            {{ $item['aksi_label'] }}
                        </a>
                        @if ($item['sekunder_label'] && $item['sekunder_url'])
                            <a
                                href="{{ $item['sekunder_url'] }}"
                                class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-100 dark:border-white/15 dark:bg-gray-800 dark:text-gray-200"
                            >
                                {{ $item['sekunder_label'] }}
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</x-filament-widgets::widget>
