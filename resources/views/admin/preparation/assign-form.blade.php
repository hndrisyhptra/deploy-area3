<form method="post" action="{{ $assignUrl }}" x-data="{ search: '', selected: '' }">
    @csrf
    <div class="space-y-3 px-5 py-4">
        <p class="text-sm font-semibold">{{ $lopName }}</p>
        @if($approvesGoDeploy)
            <p class="text-sm text-slate-600 dark:text-slate-300">Penugasan sekaligus menyetujui Go Deploy.</p>
        @endif
        <label class="block text-sm font-semibold">Cari Mitra
            <input type="search" x-model.trim="search" placeholder="Cari nama pengguna atau perusahaan Mitra..."
                   class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-950">
        </label>
        <div class="max-h-[38vh] space-y-2 overflow-y-auto" role="group" aria-label="Pilih akun Mitra">
            @foreach($mitraOptions as $mitra)
                <label class="block cursor-pointer" data-search="{{ trim($mitra->name.' '.$mitra->mitra_name) }}"
                       x-show.immediate="$el.dataset.search.toLowerCase().includes(search.toLowerCase()) || selected === @js((string) $mitra->getKey())">
                    <input type="radio" name="mitra_id" value="{{ $mitra->getKey() }}" x-model="selected" class="peer sr-only" required>
                    <span class="block rounded-lg border border-slate-200 px-4 py-3 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-checked:border-blue-500 peer-checked:bg-blue-50 dark:border-slate-700 dark:peer-checked:border-blue-500 dark:peer-checked:bg-blue-950">
                        <span class="block text-sm font-bold">{{ $mitra->name }}</span>
                        <span class="block break-words text-xs text-slate-500 dark:text-slate-400">
                            {{ $mitra->mitra_name ?: 'Mitra' }}{{ $mitra->branch ? ' · '.$mitra->branch : '' }}
                        </span>
                    </span>
                </label>
            @endforeach
            @if($mitraOptions->isEmpty())
                <p class="rounded-lg border border-dashed border-slate-300 p-3 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-300">Belum ada akun Mitra aktif.</p>
            @else
                <p class="rounded-lg border border-dashed border-slate-300 p-3 text-sm text-slate-600 dark:border-slate-700 dark:text-slate-300"
                   x-show.immediate="!selected && ![...$el.parentElement.querySelectorAll('[data-search]')].some(item => item.dataset.search.toLowerCase().includes(search.toLowerCase()))">
                    Mitra tidak ditemukan.
                </p>
            @endif
        </div>
    </div>
    <div class="grid grid-cols-2 gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-700">
        <button type="button" @click="$el.closest('dialog').close()" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold dark:border-slate-700">Batal</button>
        <button type="submit" :disabled="!selected"
                class="rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50 dark:bg-white dark:text-slate-900">Assign Mitra</button>
    </div>
</form>
