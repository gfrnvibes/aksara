@php
    /** @var array<int, array{hari: string, petugas: list<string>}> $rosterMingguan */
    /** @var list<list<array{tanggal: string|null, hari: int|null, is_today: bool, is_minggu: bool, libur: string|null, petugas: list<array{id: int, nama: string, catatan: string|null}>}>> $mingguKalender */
@endphp

<div class="piket-wrap">
    <style>
        .piket-wrap { display: flex; flex-direction: column; gap: 1rem; }
        .piket-card { background: #fff; border: 1px solid var(--gray-200, #e5e7eb); border-radius: 0.75rem; padding: 1rem; }
        .dark .piket-card { background: var(--gray-900, #111827); border-color: var(--gray-800, #1f2937); }
        .piket-card-head { display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; margin-bottom: 0.75rem; flex-wrap: wrap; }
        .piket-card-title { font-size: 0.9375rem; font-weight: 700; color: var(--gray-900, #111827); }
        .dark .piket-card-title { color: #f9fafb; }
        .piket-card-sub { font-size: 0.75rem; color: var(--gray-500, #6b7280); }
        .piket-roster-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 0.5rem; }
        @media (max-width: 1024px) { .piket-roster-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 640px) { .piket-roster-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .piket-roster-day { border: 1px solid var(--gray-200, #e5e7eb); border-radius: 0.5rem; padding: 0.5rem 0.625rem; background: var(--gray-50, #f9fafb); }
        .dark .piket-roster-day { border-color: var(--gray-800, #1f2937); background: var(--gray-800, #1f2937); }
        .piket-roster-day-label { font-size: 0.75rem; font-weight: 700; color: var(--gray-700, #374151); margin-bottom: 0.375rem; }
        .dark .piket-roster-day-label { color: #e5e7eb; }
        .piket-chip { display: inline-block; font-size: 0.6875rem; font-weight: 600; padding: 0.125rem 0.45rem; border-radius: 999px; background: #ecfdf5; color: #065f46; border: 1px solid #a7f3d0; margin: 0.125rem 0.125rem 0 0; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .piket-empty-mini { font-size: 0.6875rem; color: var(--gray-400, #9ca3af); font-style: italic; }

        .piket-cal-nav { display: flex; align-items: center; gap: 0.5rem; }
        .piket-nav-btn { border: 1px solid var(--gray-300, #d1d5db); background: #fff; color: var(--gray-700, #374151); border-radius: 0.5rem; padding: 0.35rem 0.65rem; font-size: 0.75rem; font-weight: 600; cursor: pointer; }
        .piket-nav-btn:hover { background: var(--gray-50, #f9fafb); }
        .dark .piket-nav-btn { background: var(--gray-800, #1f2937); border-color: var(--gray-700, #374151); color: #e5e7eb; }

        .piket-cal-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .piket-cal-table th { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: var(--gray-500, #6b7280); padding: 0.5rem; border-bottom: 1px solid var(--gray-200, #e5e7eb); text-align: center; }
        .piket-cal-table td { border: 1px solid var(--gray-200, #e5e7eb); vertical-align: top; height: 6.25rem; padding: 0.375rem; }
        .dark .piket-cal-table th, .dark .piket-cal-table td { border-color: var(--gray-800, #1f2937); }
        .piket-cell-btn { width: 100%; height: 100%; display: flex; flex-direction: column; align-items: flex-start; gap: 0.25rem; text-align: left; background: transparent; border: none; padding: 0.125rem; border-radius: 0.375rem; cursor: pointer; }
        .piket-cell-btn:hover { background: var(--gray-50, #f9fafb); }
        .dark .piket-cell-btn:hover { background: rgba(255, 255, 255, 0.04); }
        .piket-cell-top { display: flex; align-items: center; justify-content: space-between; width: 100%; }
        .piket-day-num { font-size: 0.75rem; font-weight: 700; color: var(--gray-700, #374151); width: 1.5rem; height: 1.5rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 999px; }
        .dark .piket-day-num { color: #e5e7eb; }
        .piket-day-today { background: #d97706; color: #fff !important; }
        .piket-day-sunday { color: #dc2626 !important; }
        .piket-libur-badge { font-size: 0.625rem; font-weight: 600; color: #b91c1c; background: #fef2f2; border: 1px solid #fecaca; border-radius: 0.25rem; padding: 0.0625rem 0.3rem; max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .piket-petugas-pill { font-size: 0.6875rem; font-weight: 600; color: #065f46; background: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 0.375rem; padding: 0.125rem 0.375rem; width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .piket-cell-muted { background: var(--gray-50, #f9fafb); }
        .dark .piket-cell-muted { background: rgba(17, 24, 39, 0.5); }
    </style>

    <div class="piket-card">
        <div class="piket-card-head">
            <div>
                <div class="piket-card-title">Roster Piket Mingguan ({{ $namaTahunAjaran }})</div>
                <div class="piket-card-sub">Template jadwal default Senin–Sabtu. Klik "Jadwal Mingguan &amp; Generate" di kanan atas untuk mengubah.</div>
            </div>
        </div>

        <div class="piket-roster-grid">
            @foreach ($rosterMingguan as $item)
                <div class="piket-roster-day">
                    <div class="piket-roster-day-label">{{ $item['hari'] }}</div>
                    @if ($item['petugas'] === [])
                        <span class="piket-empty-mini">Belum diatur</span>
                    @else
                        <div>
                            @foreach ($item['petugas'] as $nama)
                                <span class="piket-chip" title="{{ $nama }}">{{ $nama }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    <div class="piket-card">
        <div class="piket-card-head">
            <div>
                <div class="piket-card-title">Kalender Penugasan Piket — {{ $labelBulan }}</div>
                <div class="piket-card-sub">Klik tanggal mana saja pada kalender untuk mengubah atau mengganti petugas piket di hari tersebut.</div>
            </div>

            <div class="piket-cal-nav">
                <button type="button" class="piket-nav-btn" wire:click="bulanSebelumnya">← Sebelumnya</button>
                <button type="button" class="piket-nav-btn" wire:click="bulanIni">Bulan Ini</button>
                <button type="button" class="piket-nav-btn" wire:click="bulanBerikutnya">Berikutnya →</button>
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table class="piket-cal-table">
                <thead>
                    <tr>
                        <th>Sen</th>
                        <th>Sel</th>
                        <th>Rab</th>
                        <th>Kam</th>
                        <th>Jum</th>
                        <th>Sab</th>
                        <th style="color: #dc2626;">Min</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($mingguKalender as $minggu)
                        <tr>
                            @foreach ($minggu as $cell)
                                @if ($cell['tanggal'] === null)
                                    <td class="piket-cell-muted"></td>
                                @else
                                    <td class="{{ ($cell['is_minggu'] || $cell['libur']) ? 'piket-cell-muted' : '' }}">
                                        <button
                                            type="button"
                                            class="piket-cell-btn"
                                            wire:click="mountAction('ubahTanggal', { tanggal: '{{ $cell['tanggal'] }}' })"
                                            title="Klik untuk ubah petugas piket {{ $cell['tanggal'] }}"
                                        >
                                            <div class="piket-cell-top">
                                                <span class="piket-day-num {{ $cell['is_today'] ? 'piket-day-today' : '' }} {{ $cell['is_minggu'] ? 'piket-day-sunday' : '' }}">
                                                    {{ $cell['hari'] }}
                                                </span>
                                                @if ($cell['libur'])
                                                    <span class="piket-libur-badge" title="{{ $cell['libur'] }}">Libur</span>
                                                @endif
                                            </div>

                                            @foreach ($cell['petugas'] as $p)
                                                <span class="piket-petugas-pill" title="{{ $p['nama'] }}{{ $p['catatan'] ? ' — '.$p['catatan'] : '' }}">
                                                    {{ $p['nama'] }}
                                                </span>
                                            @endforeach
                                        </button>
                                    </td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
