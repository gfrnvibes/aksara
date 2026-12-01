@php
    $kartu = $this->kartuAksesCepat();
@endphp

@if ($kartu !== [])
    <x-filament-widgets::widget>
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-4">
            @foreach ($kartu as $item)
                <a
                    href="{{ $item['url'] }}"
                    class="group flex flex-col justify-between rounded-xl border border-gray-200 bg-white p-3 shadow-2xs transition hover:-translate-y-0.5 hover:border-gray-400 hover:shadow-sm dark:border-white/10 dark:bg-gray-900 dark:hover:border-white/25"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="truncate text-xs font-medium text-gray-500 group-hover:text-gray-900 dark:text-gray-400 dark:group-hover:text-white">
                            {{ $item['judul'] }}
                        </span>
                        <x-filament::icon :icon="$item['ikon']" class="size-4 shrink-0 text-gray-400 transition group-hover:text-gray-900 dark:text-gray-500 dark:group-hover:text-white" />
                    </div>
                    <div class="mt-1.5 truncate text-base font-semibold tracking-tight text-gray-900 dark:text-white">
                        {{ $item['nilai'] }}
                    </div>
                    <div class="mt-0.5 truncate text-[11px] text-gray-500 dark:text-gray-400">
                        {{ $item['keterangan'] }}
                    </div>
                </a>
            @endforeach
        </div>
    </x-filament-widgets::widget>
@endif
