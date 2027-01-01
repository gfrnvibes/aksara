@php
    $akunDemo = \Database\Seeders\DemoSeeder::daftarAkunDemo();
@endphp

<div
    x-data="{
        isi(email, password) {
            const emailInput = document.querySelector('input[type=email], input[id*=email]');
            const passInput = document.querySelector('input[type=password], input[id*=password]');
            if (emailInput) {
                emailInput.value = email;
                emailInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (passInput) {
                passInput.value = password;
                passInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }
    }"
    class="mt-6 rounded-xl border border-amber-300/70 bg-amber-50/80 p-4 text-xs text-amber-950 dark:border-amber-500/30 dark:bg-amber-950/30 dark:text-amber-100"
>
    <div class="mb-2 flex items-center justify-between gap-2">
        <span class="font-semibold">Akun Demo Siap Pakai</span>
        <span class="rounded-full bg-amber-200/80 px-2 py-0.5 text-[11px] font-medium text-amber-900 dark:bg-amber-500/20 dark:text-amber-200">
            Password: {{ \Database\Seeders\DemoSeeder::DEMO_PASSWORD }}
        </span>
    </div>
    <p class="mb-3 text-[11px] opacity-80">
        Klik peran di bawah untuk mengisi form otomatis. Data demo direset setiap pukul 03:00 WIB.
    </p>
    <div class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
        @foreach ($akunDemo as $akun)
            <button
                type="button"
                x-on:click="isi(@js($akun['email']), @js($akun['password']))"
                class="flex flex-col rounded-lg border border-amber-300/60 bg-white/90 px-2.5 py-1.5 text-left transition hover:border-amber-500 hover:bg-amber-100/60 dark:border-amber-500/30 dark:bg-zinc-900/70 dark:hover:bg-amber-900/30"
            >
                <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $akun['peran'] }}</span>
                <span class="font-mono text-[10px] text-zinc-600 dark:text-zinc-400">{{ $akun['email'] }}</span>
            </button>
        @endforeach
    </div>
</div>
