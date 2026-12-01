<header class="fi-header flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
    <div>
        <h1 class="fi-header-heading">
            {{ $this->getHeading() }}
        </h1>
    </div>

    <div class="fi-header-actions-ctn flex flex-wrap items-center justify-end gap-1.5">
        @if ($panels !== [])
            <span class="mr-0.5 text-[11px] font-semibold tracking-wide text-gray-500 uppercase dark:text-gray-400">
                Pindah Panel
            </span>
            @foreach ($panels as $panel)
                <x-filament::button
                    tag="a"
                    size="sm"
                    color="gray"
                    outlined
                    :icon="$panel['ikon']"
                    :href="$panel['url']"
                >
                    {{ $panel['label'] }}
                </x-filament::button>
            @endforeach
        @endif

        <x-filament::button
            tag="a"
            size="sm"
            color="gray"
            icon="heroicon-o-globe-alt"
            :href="route('home')"
            target="_blank"
            rel="noopener"
        >
            Website
        </x-filament::button>
        <x-filament::button
            tag="a"
            size="sm"
            color="gray"
            icon="heroicon-o-book-open"
            :href="route('perpustakaan.index')"
            target="_blank"
            rel="noopener"
        >
            Perpustakaan
        </x-filament::button>
    </div>
</header>
