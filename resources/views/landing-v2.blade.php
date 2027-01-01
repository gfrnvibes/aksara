@php
    $whatsapp = filled($sekolah['whatsapp'])
        ? 'https://wa.me/'.preg_replace('/\D/', '', $sekolah['whatsapp'])
        : null;
    $tautanKontak = $whatsapp ?? '#kontak';
    $tautanPeta = $sekolah['peta'] ?: 'https://www.google.com/maps/search/'.rawurlencode($sekolah['nama'].' '.$sekolah['wilayah']);
    $sosial = array_filter($sekolah['sosial'] ?? []);
    $bagian = array_filter([
        '#visi-misi' => 'Visi & Misi',
        '#organigram' => 'Organigram',
        '#guru' => 'Guru',
        '#prestasi' => 'Prestasi',
        route('galeri.index') => 'Galeri',
        route('perpustakaan.index') => 'Perpustakaan',
        '#spmb' => $spmb ? 'SPMB' : null,
        '#kontak' => 'Kontak',
    ]);
    $kontak = array_filter([
        ['ikon' => 'heroicon-o-map-pin', 'label' => 'Alamat', 'isi' => $sekolah['alamat'], 'url' => $tautanPeta],
        ['ikon' => 'heroicon-o-phone', 'label' => 'Telepon', 'isi' => $sekolah['telepon'], 'url' => filled($sekolah['telepon']) ? 'tel:'.preg_replace('/[^\d+]/', '', $sekolah['telepon']) : null],
        ['ikon' => 'heroicon-o-chat-bubble-left-right', 'label' => 'WhatsApp', 'isi' => $sekolah['whatsapp'], 'url' => $whatsapp],
        ['ikon' => 'heroicon-o-envelope', 'label' => 'Email', 'isi' => $sekolah['email'], 'url' => filled($sekolah['email']) ? 'mailto:'.$sekolah['email'] : null],
    ], fn (array $baris): bool => filled($baris['isi']));
@endphp

<x-layouts::publik
    :title="$sekolah['nama'].' · Profil & Kualitas Madrasah'"
    :description="$sekolah['nama'].', '.$sekolah['jenjang'].' di '.$sekolah['wilayah'].'. Profil kualitas pendidikan, visi misi, struktur organigram, dan direktori guru.'"
    :tautan="$bagian"
>
    <x-slot:kepala>
        <style>
            .marquee-jalur-kanan {
                animation: marquee-kanan var(--durasi, 45s) linear infinite;
            }
            .marquee:hover .marquee-jalur-kanan {
                animation-play-state: paused;
            }
            @keyframes marquee-kanan {
                from { transform: translateX(-50%); }
                to { transform: translateX(0); }
            }
        </style>
    </x-slot:kepala>

    <x-slot:aksi>
        <a href="{{ url('/admin') }}" class="hidden rounded-lg px-3 py-2 text-sm text-stone-600 transition hover:bg-stone-100 hover:text-tinta sm:inline-flex">Masuk</a>
        @if ($spmb)
            <a href="{{ route('ppdb') }}" class="inline-flex items-center gap-1.5 rounded-lg bg-hutan px-4 py-2 text-sm font-medium text-white transition hover:bg-hutan-tua">
                SPMB
                <x-heroicon-m-arrow-right class="size-4" />
            </a>
        @endif
    </x-slot:aksi>

    {{-- 1. Hero & Kualitas Madrasah (Mobile-First, Sharp Editorial) --}}
    <section id="profil" class="relative scroll-mt-16 overflow-hidden border-b border-garis">
        <div class="pola-islami pointer-events-none absolute inset-0 opacity-60" aria-hidden="true"></div>
        <svg class="melayang pointer-events-none absolute top-12 left-[6%] size-8 fill-emas/50 sm:size-10" style="--jeda: -1s" aria-hidden="true"><use href="#bintang" /></svg>
        <svg class="melayang pointer-events-none absolute top-32 right-[8%] hidden size-12 fill-hutan/20 sm:block" style="--jeda: -3s" aria-hidden="true"><use href="#bintang" /></svg>
        <svg class="melayang pointer-events-none absolute right-[20%] bottom-12 hidden size-6 fill-emas/50 lg:block" style="--jeda: -2s" aria-hidden="true"><use href="#bintang" /></svg>

        <div class="relative mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14 lg:py-20">
            <div class="grid items-center gap-8 lg:grid-cols-12 lg:gap-10">
                <div class="lg:col-span-7">
                    <div class="flex flex-wrap items-center gap-2" data-muncul>
                        @if (filled($sekolah['akreditasi']))
                            <span class="inline-flex items-center gap-1.5 rounded-md border border-hutan/30 bg-mint px-2.5 py-1 font-kode text-[11px] font-medium tracking-wider text-hutan uppercase">
                                <x-heroicon-m-check-badge class="size-3.5" />
                                Terakreditasi {{ $sekolah['akreditasi'] }}
                            </span>
                        @endif
                        @if ($tahunAktif)
                            <span class="inline-flex items-center gap-1.5 rounded-md border border-garis bg-kertas px-2.5 py-1 font-kode text-[11px] tracking-wider text-stone-600 uppercase">
                                {{ $tahunAktif->kurikulum->getLabel() }}
                            </span>
                        @endif
                        @if ($spmb)
                            <a href="{{ route('ppdb') }}" class="kilau inline-flex items-center gap-1.5 rounded-md border border-emas/50 bg-emas-muda px-2.5 py-1 font-kode text-[11px] font-medium tracking-wider text-tinta uppercase transition hover:border-emas">
                                SPMB {{ $spmb->nama }} Dibuka
                                <x-heroicon-m-arrow-right class="size-3" />
                            </a>
                        @endif
                    </div>

                    <h1 class="mt-4 font-judul text-3xl leading-[1.1] font-semibold tracking-tight text-tinta sm:mt-5 sm:text-5xl lg:text-6xl" data-muncul style="--jeda: .1s">
                        Pendidikan Berkarakter, <span class="text-hutan">Unggul Ilmu &amp; Akhlak.</span>
                    </h1>

                    <p class="mt-4 max-w-2xl text-sm leading-relaxed text-stone-600 sm:mt-5 sm:text-lg" data-muncul style="--jeda: .2s">
                        {{ $sekolah['tentang'] }}
                    </p>

                    <div class="mt-6 flex flex-wrap items-center gap-2.5 sm:mt-7 sm:gap-3" data-muncul style="--jeda: .3s">
                        @if ($spmb)
                            <a href="{{ route('ppdb') }}" class="denyut inline-flex h-11 items-center gap-2 rounded-lg bg-hutan px-5 text-sm font-medium text-white shadow-sm transition hover:bg-hutan-tua">
                                Daftar SPMB Sekarang
                                <x-heroicon-m-arrow-right class="size-4" />
                            </a>
                        @else
                            <a href="{{ $tautanKontak }}" @if ($whatsapp) target="_blank" rel="noopener" @endif class="denyut inline-flex h-11 items-center gap-2 rounded-lg bg-hutan px-5 text-sm font-medium text-white shadow-sm transition hover:bg-hutan-tua">
                                Hubungi Madrasah
                                <x-heroicon-m-chat-bubble-left-right class="size-4" />
                            </a>
                        @endif
                        <a href="#organigram" class="inline-flex h-11 items-center gap-2 rounded-lg border border-garis bg-kertas px-4 text-sm font-medium text-tinta transition hover:border-hutan/40 hover:bg-mint/40 sm:px-5">
                            <x-heroicon-o-users class="size-4 text-hutan" />
                            Organigram &amp; Guru
                        </a>
                    </div>
                </div>

                {{-- Kartu Kualitas & Data Pendukung Sekolah --}}
                <div class="lg:col-span-5" data-muncul style="--jeda: .2s">
                    <div class="rounded-xl border border-garis bg-kertas p-4 shadow-sm sm:p-6">
                        <div class="flex items-center justify-between gap-2 border-b border-garis pb-3.5 sm:pb-4">
                            <div>
                                <p class="font-kode text-[10px] tracking-[0.14em] text-stone-500 uppercase sm:text-[11px]">Profil Kualitas Madrasah</p>
                                <h2 class="mt-0.5 font-judul text-lg font-semibold text-tinta sm:mt-1 sm:text-xl">{{ $sekolah['nama'] }}</h2>
                            </div>
                            @if (filled($sekolah['npsn']))
                                <span class="shrink-0 rounded-md border border-garis bg-stone-50 px-2 py-1 font-kode text-[11px] text-stone-600">NPSN {{ $sekolah['npsn'] }}</span>
                            @endif
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-2.5 sm:mt-5 sm:gap-3">
                            <div class="rounded-lg border border-garis bg-stone-50/70 p-3 sm:p-3.5">
                                <p class="font-judul text-2xl font-semibold text-hutan sm:text-3xl"><span data-hitung="{{ $statistik['siswa'] }}">{{ $statistik['siswa'] }}</span></p>
                                <p class="mt-0.5 text-[11px] font-medium text-stone-600 sm:text-xs">Siswa Aktif</p>
                            </div>
                            <div class="rounded-lg border border-garis bg-stone-50/70 p-3 sm:p-3.5">
                                <p class="font-judul text-2xl font-semibold text-tinta sm:text-3xl"><span data-hitung="{{ $statistik['gtk'] }}">{{ $statistik['gtk'] }}</span></p>
                                <p class="mt-0.5 text-[11px] font-medium text-stone-600 sm:text-xs">GTK ({{ $statistik['sertifikasi_persen'] }}% Sertifikasi)</p>
                            </div>
                            <div class="rounded-lg border border-garis bg-stone-50/70 p-3 sm:p-3.5">
                                <p class="font-judul text-2xl font-semibold text-tinta sm:text-3xl"><span data-hitung="{{ $statistik['kelas'] }}">{{ $statistik['kelas'] }}</span></p>
                                <p class="mt-0.5 text-[11px] font-medium text-stone-600 sm:text-xs">Rombongan Belajar</p>
                            </div>
                            <div class="rounded-lg border border-garis bg-stone-50/70 p-3 sm:p-3.5">
                                <p class="font-judul text-2xl font-semibold text-tinta sm:text-3xl"><span data-hitung="{{ $statistik['mapel'] }}">{{ $statistik['mapel'] }}</span></p>
                                <p class="mt-0.5 text-[11px] font-medium text-stone-600 sm:text-xs">Mata Pelajaran</p>
                            </div>
                        </div>

                        <div class="mt-3.5 flex items-center justify-between rounded-lg border border-hutan/20 bg-mint/40 px-3.5 py-2.5 text-xs sm:mt-4 sm:px-4 sm:py-3">
                            <span class="font-medium text-tinta">Perpustakaan Digital</span>
                            <a href="{{ route('perpustakaan.index') }}" class="inline-flex items-center gap-1 font-semibold text-hutan hover:underline">
                                {{ $statistik['buku'] }} E-Book
                                <x-heroicon-m-arrow-right class="size-3.5" />
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 2. Visi & Misi --}}
    <section id="visi-misi" class="scroll-mt-16 border-b border-garis bg-stone-50/60 py-10 sm:py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="max-w-2xl" data-muncul>
                <p class="font-kode text-[11px] tracking-[0.16em] text-hutan uppercase">Arah Pendidikan</p>
                <h2 class="mt-1.5 font-judul text-2xl font-semibold tracking-tight text-tinta sm:mt-2 sm:text-4xl">Visi &amp; Misi Madrasah</h2>
            </div>

            <div class="mt-6 grid gap-5 sm:mt-8 sm:gap-6 lg:grid-cols-12">
                <div class="relative flex flex-col justify-between overflow-hidden rounded-xl border border-garis bg-tinta p-5 text-white/85 sm:p-7 lg:col-span-5" data-muncul>
                    <div class="pola-islami-terang pointer-events-none absolute inset-0" aria-hidden="true"></div>
                    <svg class="putar-lambat pointer-events-none absolute -top-16 -right-16 size-48 fill-white/5" aria-hidden="true"><use href="#bintang" /></svg>
                    <svg class="melayang pointer-events-none absolute right-6 bottom-6 size-7 fill-emas/60" aria-hidden="true"><use href="#bintang" /></svg>
                    <div class="relative">
                        <span class="inline-block rounded-md bg-white/15 px-2.5 py-1 font-kode text-[11px] tracking-wider text-emas-muda uppercase">Visi Madrasah</span>
                        <p class="mt-4 font-judul text-xl leading-snug font-medium text-white sm:mt-5 sm:text-3xl">
                            &ldquo;{{ $sekolah['visi'] }}&rdquo;
                        </p>
                    </div>
                    <p class="relative mt-5 border-t border-white/15 pt-3.5 text-xs leading-relaxed text-white/75 sm:mt-6 sm:pt-4">
                        Menjadi landasan seluruh program intrakurikuler, kokurikuler, dan pembiasaan ibadah harian di {{ $sekolah['nama'] }}.
                    </p>
                </div>

                <div class="rounded-xl border border-garis bg-kertas p-5 sm:p-7 lg:col-span-7" data-muncul style="--jeda: .1s">
                    <span class="inline-block rounded-md border border-garis bg-stone-50 px-2.5 py-1 font-kode text-[11px] tracking-wider text-stone-600 uppercase">Misi Madrasah</span>
                    <div class="mt-4 grid gap-3 sm:mt-5 sm:grid-cols-2 sm:gap-4">
                        @foreach ($sekolah['misi'] as $idx => $item)
                            <div class="rounded-lg border border-garis p-3.5 sm:p-4">
                                <div class="flex items-center gap-2.5">
                                    <span class="grid size-6 shrink-0 place-items-center rounded-md bg-mint font-kode text-xs font-semibold text-hutan">{{ str_pad((string) ($idx + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                    <h3 class="text-sm font-semibold text-tinta">{{ $item['judul'] ?? '' }}</h3>
                                </div>
                                <p class="mt-2 text-xs leading-relaxed text-stone-600">{{ $item['isi'] ?? '' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 3. Struktur Organigram Madrasah --}}
    <section id="organigram" class="scroll-mt-16 border-b border-garis bg-kertas py-10 sm:py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div data-muncul>
                <p class="font-kode text-[11px] tracking-[0.16em] text-hutan uppercase">Tata Kelola</p>
                <h2 class="mt-1.5 font-judul text-2xl font-semibold tracking-tight text-tinta sm:mt-2 sm:text-4xl">Struktur Organigram Madrasah</h2>
                <p class="mt-1.5 text-sm text-stone-600 sm:mt-2">Susunan pimpinan, staf tata usaha, wali kelas, dan pembina tahun ajaran {{ $tahunAktif?->nama ?? 'berjalan' }}.</p>
            </div>

            <div class="mt-6 rounded-xl border border-garis bg-stone-50/50 p-4 sm:mt-10 sm:p-8" data-muncul style="--jeda: .1s">
                <div class="flex flex-col items-center">
                    <div class="w-full max-w-xs rounded-lg border-2 border-hutan bg-hutan px-4 py-3.5 text-center text-white shadow-sm sm:px-5 sm:py-4">
                        <p class="font-kode text-[10px] tracking-widest text-white/80 uppercase">Kepala Madrasah</p>
                        <p class="mt-1 font-judul text-base font-semibold sm:text-lg">{{ $organigram['kepala']['nama'] }}</p>
                        <p class="mt-0.5 text-xs text-white/75">{{ $organigram['kepala']['keterangan'] }}</p>
                    </div>
                    <div class="h-6 w-px bg-stone-300 sm:h-7"></div>
                </div>

                @if ($organigram['struktural'] !== [])
                    <div class="relative mx-auto max-w-5xl border-t border-stone-300 pt-5 sm:pt-6">
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 sm:gap-3 lg:grid-cols-3">
                            @foreach ($organigram['struktural'] as $node)
                                <div class="rounded-lg border border-garis bg-kertas px-3.5 py-3 shadow-2xs sm:px-4 sm:py-3.5">
                                    <p class="font-kode text-[10px] tracking-wider text-hutan uppercase">{{ $node['jabatan'] }}</p>
                                    <p class="mt-1 text-sm font-semibold text-tinta">{{ $node['nama'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($organigram['koordinator'] !== [])
                    <div class="mt-5 grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($organigram['koordinator'] as $node)
                            <div class="rounded-lg border border-garis bg-kertas px-3.5 py-2.5">
                                <p class="font-kode text-[10px] tracking-wider text-stone-500 uppercase">{{ $node['jabatan'] }}</p>
                                <p class="mt-0.5 text-xs font-semibold text-tinta sm:text-sm">{{ $node['nama'] }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="mt-6 grid gap-5 border-t border-garis pt-6 sm:mt-8 sm:gap-6 sm:pt-7 lg:grid-cols-2">
                    <div>
                        <p class="font-kode text-[11px] tracking-wider text-stone-500 uppercase">Wali Kelas ({{ count($organigram['wali_kelas']) }})</p>
                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 sm:gap-2.5">
                            @forelse ($organigram['wali_kelas'] as $wk)
                                <div class="flex items-center justify-between rounded-lg border border-garis bg-kertas px-3 py-2.5">
                                    <span class="rounded bg-mint px-2 py-0.5 font-kode text-[11px] font-semibold text-hutan">{{ $wk['kelas'] }}</span>
                                    <span class="ml-2 truncate text-xs font-medium text-tinta">{{ $wk['nama'] }}</span>
                                </div>
                            @empty
                                <p class="text-xs text-stone-500">Data wali kelas belum diatur.</p>
                            @endforelse
                        </div>
                    </div>

                    <div>
                        <p class="font-kode text-[11px] tracking-wider text-stone-500 uppercase">Pembina Ekstrakurikuler ({{ count($organigram['pembina']) }})</p>
                        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2 sm:gap-2.5">
                            @forelse ($organigram['pembina'] as $pb)
                                <div class="flex items-center justify-between rounded-lg border border-garis bg-kertas px-3 py-2.5">
                                    <span class="rounded bg-stone-100 px-2 py-0.5 font-kode text-[11px] font-medium text-stone-700">{{ $pb['ekskul'] }}</span>
                                    <span class="ml-2 truncate text-xs font-medium text-tinta">{{ $pb['nama'] }}</span>
                                </div>
                            @empty
                                <p class="text-xs text-stone-500">Data pembina ekstrakurikuler belum diatur.</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 4. Direktori Guru (2 Baris Marquee Looping Berlawanan Arah, Slot Foto) --}}
    <section id="guru" class="scroll-mt-16 overflow-hidden border-b border-garis bg-stone-50/60 py-10 sm:py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="flex flex-wrap items-end justify-between gap-3" data-muncul>
                <div>
                    <p class="font-kode text-[11px] tracking-[0.16em] text-hutan uppercase">Tenaga Pendidik</p>
                    <h2 class="mt-1.5 font-judul text-2xl font-semibold tracking-tight text-tinta sm:mt-2 sm:text-4xl">Daftar Guru</h2>
                    <p class="mt-1 text-xs text-stone-600 sm:mt-2 sm:text-sm">Pendidik aktif yang membimbing dan mendampingi siswa sehari-hari.</p>
                </div>
                <span class="rounded-md border border-garis bg-kertas px-2.5 py-1 font-kode text-[11px] text-stone-600 sm:px-3 sm:py-1.5 sm:text-xs">{{ count($guruList) }} Guru</span>
            </div>
        </div>

        @php
            $guruCollect = collect($guruList);
            $tengah = (int) ceil($guruCollect->count() / 2);
            $guruBaris1 = $guruCollect->slice(0, max(1, $tengah))->values();
            $guruBaris2 = $guruCollect->slice($tengah)->values();
            if ($guruBaris2->isEmpty()) {
                $guruBaris2 = $guruBaris1;
            }
            $durasiBaris1 = max(24, $guruBaris1->count() * 6);
            $durasiBaris2 = max(24, $guruBaris2->count() * 6);
        @endphp

        @if ($guruCollect->isNotEmpty())
            <div class="mt-6 space-y-4 sm:mt-8">
                {{-- Baris 1: Kiri ke Kanan --}}
                <div class="marquee overflow-hidden" style="--durasi: {{ $durasiBaris1 }}s">
                    <div class="marquee-jalur-kanan flex w-max gap-3 sm:gap-4">
                        @foreach ([1, 2] as $_)
                            @foreach ($guruBaris1 as $guru)
                                <div class="group flex w-40 shrink-0 flex-col overflow-hidden rounded-xl border border-garis bg-kertas transition hover:border-hutan/40 sm:w-52">
                                    <div class="relative aspect-4/5 w-full overflow-hidden border-b border-garis bg-stone-100">
                                        @if (filled($guru['foto']))
                                            <img src="{{ $guru['foto'] }}" alt="{{ $guru['nama'] }}" class="size-full object-cover transition duration-300 group-hover:scale-105">
                                        @else
                                            <div class="pola-islami absolute inset-0 opacity-40" aria-hidden="true"></div>
                                            <div class="relative flex size-full flex-col items-center justify-center p-3 text-center">
                                                <div class="grid size-12 place-items-center rounded-full border border-hutan/20 bg-mint font-judul text-lg font-semibold text-hutan sm:size-16 sm:text-2xl">
                                                    {{ $guru['inisial'] }}
                                                </div>
                                                <span class="mt-2 font-kode text-[9px] tracking-wider text-stone-400 uppercase">Foto Guru</span>
                                            </div>
                                        @endif
                                        @if ($guru['sertifikasi'])
                                            <span class="absolute top-2 right-2 rounded bg-hutan/90 px-1.5 py-0.5 font-kode text-[9px] font-medium text-white uppercase backdrop-blur-xs">Sertifikasi</span>
                                        @endif
                                    </div>
                                    <div class="flex flex-1 flex-col justify-between p-3 sm:p-4">
                                        <div>
                                            <h3 class="line-clamp-2 text-xs font-semibold text-tinta sm:text-sm">{{ $guru['nama'] }}</h3>
                                            @if (filled($guru['pendidikan']) || filled($guru['prodi']))
                                                <p class="mt-1 line-clamp-1 text-[10px] text-stone-500 sm:text-xs">
                                                    {{ collect([$guru['pendidikan'], $guru['prodi']])->filter()->implode(' · ') }}
                                                </p>
                                            @endif
                                        </div>
                                        @if ($guru['wali_kelas'] !== [])
                                            <div class="mt-2 border-t border-garis pt-2">
                                                <span class="inline-block rounded bg-emas-muda px-1.5 py-0.5 font-kode text-[10px] font-medium text-tinta">
                                                    Wali {{ implode(', ', $guru['wali_kelas']) }}
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>

                {{-- Baris 2: Kanan ke Kiri (Kebalikannya) --}}
                <div class="marquee overflow-hidden" style="--durasi: {{ $durasiBaris2 }}s">
                    <div class="marquee-jalur flex w-max gap-3 sm:gap-4">
                        @foreach ([1, 2] as $_)
                            @foreach ($guruBaris2 as $guru)
                                <div class="group flex w-40 shrink-0 flex-col overflow-hidden rounded-xl border border-garis bg-kertas transition hover:border-hutan/40 sm:w-52">
                                    <div class="relative aspect-4/5 w-full overflow-hidden border-b border-garis bg-stone-100">
                                        @if (filled($guru['foto']))
                                            <img src="{{ $guru['foto'] }}" alt="{{ $guru['nama'] }}" class="size-full object-cover transition duration-300 group-hover:scale-105">
                                        @else
                                            <div class="pola-islami absolute inset-0 opacity-40" aria-hidden="true"></div>
                                            <div class="relative flex size-full flex-col items-center justify-center p-3 text-center">
                                                <div class="grid size-12 place-items-center rounded-full border border-hutan/20 bg-mint font-judul text-lg font-semibold text-hutan sm:size-16 sm:text-2xl">
                                                    {{ $guru['inisial'] }}
                                                </div>
                                                <span class="mt-2 font-kode text-[9px] tracking-wider text-stone-400 uppercase">Foto Guru</span>
                                            </div>
                                        @endif
                                        @if ($guru['sertifikasi'])
                                            <span class="absolute top-2 right-2 rounded bg-hutan/90 px-1.5 py-0.5 font-kode text-[9px] font-medium text-white uppercase backdrop-blur-xs">Sertifikasi</span>
                                        @endif
                                    </div>
                                    <div class="flex flex-1 flex-col justify-between p-3 sm:p-4">
                                        <div>
                                            <h3 class="line-clamp-2 text-xs font-semibold text-tinta sm:text-sm">{{ $guru['nama'] }}</h3>
                                            @if (filled($guru['pendidikan']) || filled($guru['prodi']))
                                                <p class="mt-1 line-clamp-1 text-[10px] text-stone-500 sm:text-xs">
                                                    {{ collect([$guru['pendidikan'], $guru['prodi']])->filter()->implode(' · ') }}
                                                </p>
                                            @endif
                                        </div>
                                        @if ($guru['wali_kelas'] !== [])
                                            <div class="mt-2 border-t border-garis pt-2">
                                                <span class="inline-block rounded bg-emas-muda px-1.5 py-0.5 font-kode text-[10px] font-medium text-tinta">
                                                    Wali {{ implode(', ', $guru['wali_kelas']) }}
                                                </span>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </section>

    {{-- 5. Prestasi Siswa & Ekstrakurikuler --}}
    <section id="prestasi" class="scroll-mt-16 border-b border-garis bg-kertas py-10 sm:py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="grid gap-8 lg:grid-cols-12 lg:gap-10">
                <div class="lg:col-span-7" data-muncul>
                    <p class="font-kode text-[11px] tracking-[0.16em] text-hutan uppercase">Capaian Murid</p>
                    <h2 class="mt-1.5 font-judul text-2xl font-semibold tracking-tight text-tinta sm:mt-2 sm:text-3xl">Prestasi Siswa</h2>

                    @if ($prestasi !== [])
                        <div class="mt-5 grid gap-3 sm:mt-6 sm:grid-cols-2">
                            @foreach ($prestasi as $item)
                                <div class="rounded-xl border border-garis bg-stone-50/50 p-4">
                                    <div class="flex items-center justify-between text-[11px]">
                                        <span class="rounded bg-emas-muda px-2 py-0.5 font-kode font-medium text-tinta uppercase">{{ $item['tingkat'] }}</span>
                                        <span class="font-kode text-stone-500">{{ $item['tahun'] }}</span>
                                    </div>
                                    <h3 class="mt-2.5 text-sm font-semibold text-tinta">{{ $item['judul'] }}</h3>
                                    <p class="mt-1 text-xs text-stone-600">
                                        {{ $item['siswa'] }}
                                        @if (filled($item['peringkat'])) · {{ $item['peringkat'] }} @endif
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="mt-5 rounded-xl border border-dashed border-garis p-5 text-xs text-stone-500 sm:mt-6 sm:p-6 sm:text-sm">
                            Catatan prestasi siswa akan tampil di sini seiring pendataan kejuaraan madrasah.
                        </div>
                    @endif
                </div>

                <div class="lg:col-span-5" data-muncul style="--jeda: .1s">
                    <p class="font-kode text-[11px] tracking-[0.16em] text-hutan uppercase">Pengembangan Diri</p>
                    <h2 class="mt-1.5 font-judul text-2xl font-semibold tracking-tight text-tinta sm:mt-2 sm:text-3xl">Ekstrakurikuler</h2>

                    <div class="mt-5 space-y-2.5 sm:mt-6">
                        @foreach ($ekstrakurikuler as $eks)
                            <div class="flex items-center justify-between rounded-lg border border-garis bg-stone-50/60 px-3.5 py-2.5 sm:px-4 sm:py-3">
                                <div>
                                    <p class="text-sm font-semibold text-tinta">{{ $eks['nama'] }}</p>
                                    @if (filled($eks['pembina']))
                                        <p class="text-xs text-stone-500">Pembina: {{ $eks['pembina'] }}</p>
                                    @endif
                                </div>
                                <span class="rounded-md px-2 py-0.5 font-kode text-[10px] font-medium uppercase {{ $eks['wajib'] ? 'bg-hutan text-white' : 'border border-garis bg-kertas text-stone-600' }}">
                                    {{ $eks['wajib'] ? 'Wajib' : 'Pilihan' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- 6. Galeri Kegiatan --}}
    <section id="galeri" class="scroll-mt-16 border-b border-garis bg-stone-50/50 py-10 sm:py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="flex items-end justify-between gap-4" data-muncul>
                <div>
                    <p class="font-kode text-[11px] tracking-[0.16em] text-hutan uppercase">Dokumentasi</p>
                    <h2 class="mt-1.5 font-judul text-2xl font-semibold tracking-tight text-tinta sm:mt-2 sm:text-3xl">Galeri Kegiatan</h2>
                </div>
                <a href="{{ route('galeri.index') }}" class="inline-flex items-center gap-1 text-xs font-medium text-hutan hover:underline sm:text-sm">
                    Semua galeri
                    <x-heroicon-m-arrow-right class="size-4" />
                </a>
            </div>

            @if ($galeri->isNotEmpty())
                <div class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
                    @foreach ($galeri as $foto)
                        <a href="{{ route('galeri.index') }}" class="group overflow-hidden rounded-xl border border-garis bg-kertas" data-muncul style="--jeda: {{ $loop->index * 80 }}ms">
                            <div class="aspect-4/3 overflow-hidden bg-stone-100">
                                <img src="{{ $foto['url'] }}" alt="{{ $foto['judul'] }}" class="size-full object-cover transition duration-300 group-hover:scale-105">
                            </div>
                            <div class="p-3 sm:p-3.5">
                                <p class="font-kode text-[10px] text-stone-500">{{ $foto['tanggal'] }}</p>
                                <h3 class="mt-1 line-clamp-1 text-xs font-semibold text-tinta sm:text-sm">{{ $foto['judul'] }}</h3>
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="mt-6 rounded-xl border border-dashed border-garis bg-kertas p-6 text-center text-xs text-stone-500 sm:text-sm">
                    Dokumentasi kegiatan madrasah dapat dilihat di halaman <a href="{{ route('galeri.index') }}" class="font-medium text-hutan underline">Galeri Kegiatan</a>.
                </div>
            @endif
        </div>
    </section>

    {{-- 7. SPMB Aktif (Background disamakan dengan SPMB versi 1) --}}
    @if ($spmb)
        <section id="spmb" class="relative scroll-mt-16 overflow-hidden border-b border-garis bg-tinta px-4 py-14 text-white/80 sm:px-6 sm:py-20">
            <div class="pola-islami-terang pointer-events-none absolute inset-0" aria-hidden="true"></div>
            <svg class="putar-lambat pointer-events-none absolute -top-20 -left-20 size-72 fill-white/5" aria-hidden="true"><use href="#bintang" /></svg>
            <svg class="melayang pointer-events-none absolute right-[12%] bottom-10 size-10 fill-emas/70" aria-hidden="true"><use href="#bintang" /></svg>
            <div class="relative mx-auto flex max-w-7xl flex-col items-start justify-between gap-6 lg:flex-row lg:items-center" data-muncul="skala">
                <div>
                    <span class="inline-block rounded-md bg-white/15 px-2.5 py-1 font-kode text-[11px] tracking-wider text-emas-muda uppercase">SPMB {{ $spmb->nama }} Dibuka</span>
                    <h2 class="mt-3 font-judul text-2xl font-semibold text-white sm:text-4xl">Penerimaan Murid Baru {{ $sekolah['nama_singkat'] }}</h2>
                    <p class="mt-2 max-w-xl text-sm text-white/80">Daftarkan putra-putri Anda secara daring atau unduh formulir pendaftaran resmi langsung melalui portal SPMB.</p>
                </div>
                <a href="{{ route('ppdb') }}" class="denyut inline-flex h-12 shrink-0 items-center gap-2 rounded-lg bg-emas-muda px-6 text-sm font-semibold text-tinta transition hover:scale-[1.03]">
                    Buka Portal SPMB
                    <x-heroicon-m-arrow-right class="size-4" />
                </a>
            </div>
        </section>
    @endif

    {{-- 8. Kontak --}}
    <section id="kontak" class="scroll-mt-16 bg-stone-50/70 py-10 sm:py-16">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="rounded-xl border border-garis bg-kertas p-5 sm:p-8" data-muncul>
                <div class="grid gap-6 lg:grid-cols-12 lg:gap-8">
                    <div class="lg:col-span-5">
                        <p class="font-kode text-[11px] tracking-[0.16em] text-hutan uppercase">Hubungi Kami</p>
                        <h2 class="mt-1.5 font-judul text-2xl font-semibold text-tinta sm:mt-2 sm:text-3xl">{{ $sekolah['nama'] }}</h2>
                        <p class="mt-2 text-xs leading-relaxed text-stone-600 sm:text-sm">Silakan kunjungi madrasah atau hubungi kontak resmi untuk informasi pendaftaran, kurikulum, dan layanan administrasi.</p>

                        <div class="mt-5 flex flex-wrap gap-2">
                            @if ($whatsapp)
                                <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-lg bg-hutan px-4 py-2.5 text-sm font-medium text-white transition hover:bg-hutan-tua">
                                    WhatsApp Resmi
                                </a>
                            @endif
                            <a href="{{ $tautanPeta }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-lg border border-garis px-4 py-2.5 text-sm font-medium text-tinta transition hover:bg-stone-50">
                                Buka Google Maps
                            </a>
                        </div>
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2 lg:col-span-7">
                        @foreach ($kontak as $item)
                            <a href="{{ $item['url'] ?? '#kontak' }}" @if (str_starts_with((string) ($item['url'] ?? ''), 'http')) target="_blank" rel="noopener" @endif class="rounded-lg border border-garis bg-stone-50/60 p-4 transition hover:border-hutan/40">
                                <p class="font-kode text-[10px] tracking-wider text-stone-500 uppercase">{{ $item['label'] }}</p>
                                <p class="mt-1 text-sm font-medium text-tinta">{{ $item['isi'] }}</p>
                            </a>
                        @endforeach

                        @if ($sosial !== [])
                            <div class="rounded-lg border border-garis bg-stone-50/60 p-4">
                                <p class="font-kode text-[10px] tracking-wider text-stone-500 uppercase">Media Sosial</p>
                                <div class="mt-1.5 flex flex-wrap gap-3">
                                    @foreach ($sosial as $label => $url)
                                        <a href="{{ $url }}" target="_blank" rel="noopener" class="text-sm font-medium text-hutan hover:underline">{{ $label }}</a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </section>
</x-layouts::publik>
