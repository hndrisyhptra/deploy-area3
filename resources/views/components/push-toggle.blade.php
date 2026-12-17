@props(['variant' => 'row'])

{{-- Aktifkan / matikan / uji push notification di perangkat ini.
     variant="banner" : ajakan di dashboard (hilang bila sudah aktif, bisa ditutup 3 hari).
     variant="row"    : baris permanen di profil / menu akun.
     Tersembunyi bila konfigurasi Firebase web belum diisi di server. --}}
<div x-data="pushToggle('{{ $variant }}')" x-show="visible" style="display: none" {{ $attributes }}>
    @if($variant === 'banner')
        <div class="rounded-lg border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center gap-3">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-slate-900 dark:text-slate-100">Aktifkan notifikasi</p>
                    <p class="mt-0.5 text-xs leading-snug text-slate-500 dark:text-slate-400" x-text="needsInstall ? status : 'Tugas baru, eviden ditolak, dan pengingat tenggat SLA muncul walau aplikasi ditutup.'"></p>
                </div>
                <button type="button" @click="enable()" x-show="!needsInstall" :disabled="busy"
                        class="shrink-0 rounded-lg bg-blue-600 px-3 py-2 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-60">
                    Aktifkan
                </button>
                <button type="button" @click="dismiss()" aria-label="Tutup ajakan notifikasi" title="Tutup"
                        class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <p x-show="message" x-text="message" class="mt-2 text-xs" :class="error ? 'text-red-600' : 'text-emerald-600'" role="status"></p>
        </div>
    @else
        <div class="rounded-lg border border-slate-200 bg-white px-4 py-3 dark:border-slate-800 dark:bg-slate-900">
            <div class="flex items-center gap-3">
                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                </span>
                <span class="min-w-0 flex-1">
                    <span class="block text-sm font-bold text-slate-900 dark:text-slate-100">Notifikasi</span>
                    <span class="block text-xs text-slate-500 dark:text-slate-400" x-text="status"></span>
                </span>
            </div>
            <p x-show="soundHint" x-text="soundHint" class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-200"></p>
            <div class="mt-3 flex flex-wrap gap-2" x-show="supported && !needsInstall && permission !== 'denied'">
                <button type="button" x-show="!active || permission !== 'granted'" @click="enable()" :disabled="busy"
                        class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-60">Aktifkan</button>
                <button type="button" x-show="active && permission === 'granted'" @click="test()" :disabled="busy"
                        class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-60 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800">Kirim uji</button>
                <button type="button" x-show="active && !required" @click="disable()" :disabled="busy"
                        class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-500 hover:bg-slate-50 disabled:opacity-60 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800">Matikan</button>
            </div>
            <p x-show="message" x-text="message" class="mt-2 text-xs" :class="error ? 'text-red-600' : 'text-emerald-600'" role="status"></p>
        </div>
    @endif
</div>
