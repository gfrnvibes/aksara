@php
    $bulanIniMulai = today()->startOfMonth()->toDateString();
    $bulanIniSelesai = today()->toDateString();
    $bulanLaluMulai = today()->subMonthNoOverflow()->startOfMonth()->toDateString();
    $bulanLaluSelesai = today()->subMonthNoOverflow()->endOfMonth()->toDateString();
    $tahunIniMulai = today()->startOfYear()->toDateString();

    $aktif = match (true) {
        $this->periodeMulai === $bulanIniMulai && $this->periodeSelesai === $bulanIniSelesai => 'bulan-ini',
        $this->periodeMulai === $bulanLaluMulai && $this->periodeSelesai === $bulanLaluSelesai => 'bulan-lalu',
        $this->periodeMulai === $tahunIniMulai && $this->periodeSelesai === $bulanIniSelesai => 'tahun-ini',
        default => null,
    };
@endphp

<header class="fi-header flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h1 class="fi-header-heading">
            {{ $this->getHeading() }}
        </h1>
    </div>

    <div class="fi-header-actions-ctn flex flex-wrap items-center justify-end gap-2">
        <div class="inline-flex items-center gap-1" role="group" aria-label="Pilihan periode cepat">
            <x-filament::button
                size="sm"
                :color="$aktif === 'bulan-ini' ? 'primary' : 'gray'"
                :outlined="$aktif !== 'bulan-ini'"
                wire:click="pilihPeriode('bulan-ini')"
            >
                Bulan ini
            </x-filament::button>
            <x-filament::button
                size="sm"
                :color="$aktif === 'bulan-lalu' ? 'primary' : 'gray'"
                :outlined="$aktif !== 'bulan-lalu'"
                wire:click="pilihPeriode('bulan-lalu')"
            >
                Bulan lalu
            </x-filament::button>
            <x-filament::button
                size="sm"
                :color="$aktif === 'tahun-ini' ? 'primary' : 'gray'"
                :outlined="$aktif !== 'tahun-ini'"
                wire:click="pilihPeriode('tahun-ini')"
            >
                Tahun ini
            </x-filament::button>
        </div>

        <style>
            .rk-rentang { display: inline-flex; align-items: center; gap: .375rem; height: 2rem; padding: 0 .625rem; border-radius: .5rem; background: #fff; box-shadow: 0 0 0 1px rgb(3 7 18 / .1); white-space: nowrap; }
            .dark .rk-rentang { background: rgb(255 255 255 / .05); box-shadow: 0 0 0 1px rgb(255 255 255 / .2); }
            .rk-rentang:focus-within { box-shadow: 0 0 0 2px var(--primary-500); }
            .rk-rentang svg { width: 1rem; height: 1rem; flex-shrink: 0; color: var(--gray-400); }
            .rk-rentang input[type=date] { width: 5.75rem; margin: 0; padding: 0; border: 0; outline: 0; box-shadow: none; background: transparent; font-size: .75rem; line-height: 1rem; font-weight: 500; color: var(--gray-950); cursor: pointer; font-variant-numeric: tabular-nums; }
            .dark .rk-rentang input[type=date] { color: #fff; color-scheme: dark; }
            .rk-rentang input[type=date]::-webkit-calendar-picker-indicator { display: none; }
            .rk-rentang input[type=date]::-webkit-datetime-edit { padding: 0; }
            .rk-rentang .rk-pisah { font-size: .75rem; color: var(--gray-400); user-select: none; }
        </style>

        <label class="rk-rentang" for="mulai">
            <x-filament::icon icon="heroicon-o-calendar-days" />
            <input
                id="mulai"
                type="date"
                wire:model="mulai"
                wire:change="terapkan"
                x-on:click="$el.showPicker?.()"
                aria-label="Dari tanggal"
                required
            />
            <span class="rk-pisah">–</span>
            <input
                id="selesai"
                type="date"
                wire:model="selesai"
                wire:change="terapkan"
                x-on:click="$el.showPicker?.()"
                aria-label="Sampai tanggal"
                required
            />
        </label>

        <x-filament::button
            tag="a"
            size="sm"
            color="gray"
            outlined
            icon="heroicon-o-arrow-down-tray"
            :href="route('keuangan.laporan', ['mulai' => $this->periodeMulai, 'selesai' => $this->periodeSelesai])"
        >
            Ekspor CSV
        </x-filament::button>
    </div>
</header>

@if ($errors->has('mulai') || $errors->has('selesai'))
    <div class="mt-2 flex flex-wrap gap-3 text-xs text-danger-600 dark:text-danger-400">
        @error('mulai')<span>{{ $message }}</span>@enderror
        @error('selesai')<span>{{ $message }}</span>@enderror
    </div>
@endif
