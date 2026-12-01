@php
    /** @var string $labelBulan */
    /** @var list<list<array{tanggal: string|null, hari: int|null, is_today: bool, is_minggu: bool, agenda: list<array{id: int, nama: string, jenis: string, label_jenis: string, rentang: string}>}>> $mingguKalender */
    /** @var array<int, \App\Enums\JenisAgenda> $jenisKasus */
@endphp

<div class="kal-wrap">
    <style>
        .kal-wrap { display: flex; flex-direction: column; gap: 1rem; }
        .kal-card { background: #fff; border: 1px solid var(--gray-200, #e5e7eb); border-radius: 0.75rem; padding: 1rem; }
        .dark .kal-card { background: var(--gray-900, #111827); border-color: var(--gray-800, #1f2937); }
        .kal-head { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.75rem; flex-wrap: wrap; }
        .kal-title { font-size: 0.9375rem; font-weight: 700; color: var(--gray-900, #111827); }
        .dark .kal-title { color: #f9fafb; }
        .kal-controls { display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap; }
        .kal-select { border: 1px solid var(--gray-300, #d1d5db); background: #fff; color: var(--gray-700, #374151); border-radius: 0.5rem; padding: 0.3rem 0.6rem; font-size: 0.75rem; font-weight: 500; }
        .dark .kal-select { background: var(--gray-800, #1f2937); border-color: var(--gray-700, #374151); color: #e5e7eb; }
        .kal-nav-btn { border: 1px solid var(--gray-300, #d1d5db); background: #fff; color: var(--gray-700, #374151); border-radius: 0.5rem; padding: 0.35rem 0.65rem; font-size: 0.75rem; font-weight: 600; cursor: pointer; }
        .kal-nav-btn:hover { background: var(--gray-50, #f9fafb); }
        .dark .kal-nav-btn { background: var(--gray-800, #1f2937); border-color: var(--gray-700, #374151); color: #e5e7eb; }

        .kal-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .kal-table th { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--gray-500, #6b7280); padding: 0.5rem; border-bottom: 1px solid var(--gray-200, #e5e7eb); text-align: center; }
        .kal-table td { border: 1px solid var(--gray-200, #e5e7eb); vertical-align: top; height: 6.5rem; padding: 0.375rem; }
        .dark .kal-table th, .dark .kal-table td { border-color: var(--gray-800, #1f2937); }
        .kal-cell { width: 100%; height: 100%; display: flex; flex-direction: column; gap: 0.25rem; }
        .kal-cell-top { display: flex; align-items: center; justify-content: space-between; width: 100%; }
        .kal-day-btn { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; border-radius: 999px; font-size: 0.75rem; font-weight: 700; color: var(--gray-700, #374151); border: none; background: transparent; cursor: pointer; }
        .kal-day-btn:hover { background: var(--gray-100, #f3f4f6); }
        .dark .kal-day-btn { color: #e5e7eb; }
        .dark .kal-day-btn:hover { background: rgba(255, 255, 255, 0.08); }
        .kal-day-today { background: #18181b !important; color: #fff !important; }
        .dark .kal-day-today { background: #f4f4f5 !important; color: #18181b !important; }
        .kal-day-sunday { color: #dc2626 !important; }
        .kal-add-mini { opacity: 0; font-size: 0.75rem; font-weight: 600; color: var(--gray-400, #9ca3af); border: none; background: transparent; cursor: pointer; padding: 0 0.25rem; border-radius: 0.25rem; transition: opacity 0.15s; }
        .kal-cell:hover .kal-add-mini { opacity: 1; }
        .kal-add-mini:hover { color: var(--gray-700, #374151); background: var(--gray-100, #f3f4f6); }

        .kal-pill { display: block; width: 100%; text-align: left; font-size: 0.6875rem; font-weight: 600; border-radius: 0.375rem; padding: 0.15rem 0.4rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; border: 1px solid transparent; cursor: pointer; }
        .kal-pill-libur { color: #b91c1c; background: #fef2f2; border-color: #fecaca; }
        .kal-pill-ujian { color: #b45309; background: #fffbeb; border-color: #fde68a; }
        .kal-pill-kegiatan { color: #047857; background: #ecfdf5; border-color: #a7f3d0; }
        .kal-pill-rapat { color: #0369a1; background: #f0f9ff; border-color: #bae6fd; }
        .dark .kal-pill-libur { color: #fca5a5; background: rgba(239, 68, 68, 0.15); border-color: rgba(239, 68, 68, 0.3); }
        .dark .kal-pill-ujian { color: #fcd34d; background: rgba(245, 158, 11, 0.15); border-color: rgba(245, 158, 11, 0.3); }
        .dark .kal-pill-kegiatan { color: #6ee7b7; background: rgba(16, 185, 129, 0.15); border-color: rgba(16, 185, 129, 0.3); }
        .dark .kal-pill-rapat { color: #7dd3fc; background: rgba(14, 165, 233, 0.15); border-color: rgba(14, 165, 233, 0.3); }

        .kal-cell-muted { background: var(--gray-50, #f9fafb); }
        .dark .kal-cell-muted { background: rgba(17, 24, 39, 0.5); }
        .kal-legend { display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.75rem; }
        .kal-legend-item { display: inline-flex; align-items: center; gap: 0.35rem; font-size: 0.75rem; color: var(--gray-600, #4b5563); }
        .dark .kal-legend-item { color: var(--gray-400, #9ca3af); }
        .kal-dot { width: 0.5rem; height: 0.5rem; border-radius: 999px; }
    </style>

    <div class="kal-card">
        <div class="kal-head">
            <div class="kal-title">{{ $labelBulan }}</div>

            <div class="kal-controls">
                <select wire:model.live="filterJenis" class="kal-select" aria-label="Filter jenis agenda">
                    <option value="">Semua Jenis</option>
                    @foreach ($jenisKasus as $jenis)
                        <option value="{{ $jenis->value }}">{{ $jenis->getLabel() }}</option>
                    @endforeach
                </select>
                <button type="button" class="kal-nav-btn" wire:click="bulanSebelumnya">← Sebelumnya</button>
                <button type="button" class="kal-nav-btn" wire:click="bulanIni">Bulan Ini</button>
                <button type="button" class="kal-nav-btn" wire:click="bulanBerikutnya">Berikutnya →</button>
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table class="kal-table">
                <thead>
                    <tr>
                        <th>Sen</th>
                        <th>Sel</th>
                        <th>Rab</th>
                        <th>Kam</th>
                        <th>Jum</th>
                        <th>Sab</th>
                        <th>Min</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($mingguKalender as $minggu)
                        <tr>
                            @foreach ($minggu as $sel)
                                <td class="{{ $sel['tanggal'] === null ? 'kal-cell-muted' : '' }}">
                                    @if ($sel['tanggal'] !== null)
                                        <div class="kal-cell">
                                            <div class="kal-cell-top">
                                                <button
                                                    type="button"
                                                    wire:click="mountAction('buatPadaTanggal', { tanggal: '{{ $sel['tanggal'] }}' })"
                                                    class="kal-day-btn {{ $sel['is_today'] ? 'kal-day-today' : ($sel['is_minggu'] ? 'kal-day-sunday' : '') }}"
                                                    title="Tambah agenda pada {{ $sel['tanggal'] }}"
                                                >
                                                    {{ $sel['hari'] }}
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="mountAction('buatPadaTanggal', { tanggal: '{{ $sel['tanggal'] }}' })"
                                                    class="kal-add-mini"
                                                    title="Tambah agenda"
                                                >
                                                    +
                                                </button>
                                            </div>

                                            @foreach ($sel['agenda'] as $item)
                                                <button
                                                    type="button"
                                                    wire:click="mountAction('kelolaAgenda', { id: {{ $item['id'] }} })"
                                                    class="kal-pill kal-pill-{{ $item['jenis'] }}"
                                                    title="{{ $item['nama'] }} ({{ $item['label_jenis'] }} · {{ $item['rentang'] }})"
                                                >
                                                    {{ $item['nama'] }}
                                                </button>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="kal-legend">
            @foreach ($jenisKasus as $jenis)
                <span class="kal-legend-item">
                    <span class="kal-dot kal-pill-{{ $jenis->value }}"></span>
                    <span>{{ $jenis->getLabel() }}</span>
                </span>
            @endforeach
        </div>
    </div>
</div>
