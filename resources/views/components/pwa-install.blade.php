@props(['variant' => 'button'])
@php($helpTitleId = 'pwa-help-title-'.\Illuminate\Support\Str::random(6))

{{-- Tombol "Install Aplikasi" IMPACT (PWA).
     variant="banner" : kartu ajakan di dashboard, bisa ditutup 7 hari.
     variant="button" : baris tombol permanen (profil, login).
     Tersembunyi bila aplikasi sudah terpasang/dibuka dari layar utama.
     Bila browser tidak menyediakan prompt (iOS Safari, Chrome yang belum
     memenuhi syarat), tombol membuka panduan langkah manual. --}}
<div x-data="pwaInstall('{{ $variant }}')" x-show="visible" style="display: none" {{ $attributes }}>
    @if($variant === 'banner')
        <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <img src="{{ asset('images/pwa/icon-192.png') }}" alt="" class="h-11 w-11 shrink-0 rounded-lg border border-slate-100 dark:border-slate-700">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold text-slate-900 dark:text-slate-100">Pasang IMPACT di HP</p>
                <p class="mt-0.5 text-xs leading-snug text-slate-500 dark:text-slate-400">Buka langsung dari layar utama, tampil penuh tanpa bar browser.</p>
            </div>
            <button type="button" @click="install()"
                    class="shrink-0 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700">
                Install
            </button>
            <button type="button" @click="dismiss()" aria-label="Tutup ajakan install" title="Tutup"
                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
    @else
        <button type="button" @click="install()"
                class="flex w-full items-center gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 text-left hover:bg-slate-50 dark:border-slate-800 dark:bg-slate-900 dark:hover:bg-slate-800">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-400">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="2.5" width="10" height="19" rx="2"/><path d="M11 18h2"/></svg>
            </span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-bold text-slate-900 dark:text-slate-100">Install Aplikasi IMPACT</span>
                <span class="block text-xs text-slate-500 dark:text-slate-400">Simpan di layar utama HP seperti aplikasi.</span>
            </span>
            <svg class="h-4 w-4 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg>
        </button>
    @endif

    {{-- Panduan manual bila prompt install tidak tersedia --}}
    <template x-teleport="body">
        <div x-show="helpOpen" style="display: none" x-transition.opacity
             class="fixed inset-0 z-[9990] flex items-end justify-center bg-slate-900/60 p-3"
             role="dialog" aria-modal="true" aria-labelledby="{{ $helpTitleId }}"
             @click.self="helpOpen = false" @keydown.escape.window="helpOpen = false">
            <div class="w-full max-w-md rounded-lg bg-white p-5 shadow-xl dark:bg-slate-900">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="{{ $helpTitleId }}" class="text-base font-bold text-slate-900 dark:text-slate-100">Cara install IMPACT</h2>
                    <button type="button" @click="helpOpen = false" aria-label="Tutup panduan"
                            class="flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                    </button>
                </div>

                <ol x-show="platform === 'ios'" class="mt-4 space-y-3 text-sm text-slate-700 dark:text-slate-300">
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">1</span><span>Buka halaman ini di <b>Safari</b>.</span></li>
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">2</span><span>Ketuk tombol <b>Bagikan</b> <svg class="inline h-4 w-4 align-[-2px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 15V4m0 0L8 8m4-4l4 4M6 12v7a1 1 0 001 1h10a1 1 0 001-1v-7"/></svg> di bawah layar.</span></li>
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">3</span><span>Pilih <b>Tambah ke Layar Utama</b>, lalu ketuk <b>Tambah</b>.</span></li>
                </ol>

                <ol x-show="platform !== 'ios'" class="mt-4 space-y-3 text-sm text-slate-700 dark:text-slate-300">
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">1</span><span>Buka halaman ini di <b>Google Chrome</b>.</span></li>
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">2</span><span>Ketuk menu <b><svg class="inline h-4 w-4 align-[-2px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="5" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="12" cy="19" r="1"/></svg></b> di kanan atas.</span></li>
                    <li class="flex gap-3"><span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-bold text-white">3</span><span>Pilih <b>Instal aplikasi</b> atau <b>Tambahkan ke layar utama</b>, lalu konfirmasi.</span></li>
                </ol>

                <p class="mt-4 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">
                    Setelah terpasang, buka IMPACT dari ikon di layar utama. Login tetap memakai akun yang sama.
                </p>
            </div>
        </div>
    </template>
</div>
