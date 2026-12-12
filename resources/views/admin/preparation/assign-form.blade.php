<div x-data="{ search: '', selected: '', confirmingReset: false }">
    <form method="post" action="{{ $assignUrl }}" :hidden="confirmingReset">
        @csrf
        @isset($currentMitraId)
            @method('PATCH')
            <input type="hidden" name="current_mitra_id" value="{{ $currentMitraId }}">
        @endisset
        <div class="space-y-3 px-5 py-4">
            <p class="text-sm font-semibold">{{ $lopName }}</p>
            @isset($currentMitraId)
                <p class="text-sm text-slate-600 dark:text-slate-300">
                    Mitra saat ini <strong>{{ $currentMitra?->name ?? 'Akun sebelumnya' }}</strong>
                </p>
            @endisset
            @if($approvesGoDeploy)
                <p class="text-sm text-slate-600 dark:text-slate-300">Penugasan sekaligus menyetujui Go Deploy.</p>
            @endif
            <label class="block text-sm font-semibold">Cari Mitra
                <input type="search" x-model.trim="search" placeholder="Cari nama pengguna atau perusahaan Mitra..."
                       class="mt-1 w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-950">
            </label>
            <div class="max-h-[38vh] space-y-2 overflow-y-auto" role="group" aria-label="Pilih akun Mitra">
                @foreach($mitraOptions as $mitra)
                    <label class="block cursor-pointer" data-search="{{ trim($mitra->name.' '.$mitra->mitra_name.' '.$mitra->branch) }}"
                           data-project-count="{{ $mitra->active_projects_count }}"
                           x-show.immediate="$el.dataset.search.toLowerCase().includes(search.toLowerCase()) || selected === @js((string) $mitra->getKey())">
                        <input type="radio" name="mitra_id" value="{{ $mitra->getKey() }}" x-model="selected" class="peer sr-only" required>
                        <span class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 px-4 py-3 peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-checked:border-blue-500 peer-checked:bg-blue-50 dark:border-slate-700 dark:peer-checked:border-blue-500 dark:peer-checked:bg-blue-950">
                            <span aria-hidden="true" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-blue-700 text-xs font-bold text-white">
                                {{ \Illuminate\Support\Str::of($mitra->name)->explode(' ')->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('') }}
                            </span>
                            <span class="min-w-28 flex-1">
                                <span class="block break-words text-sm font-bold">{{ $mitra->name }}</span>
                                <span class="block break-words text-xs text-slate-500 dark:text-slate-400">
                                    {{ $mitra->mitra_name ?: 'Mitra' }}{{ $mitra->branch ? ' · '.$mitra->branch : '' }}
                                </span>
                            </span>
                            <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold tabular-nums text-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                {{ $mitra->active_projects_count }} proyek aktif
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
        <div class="grid grid-cols-2 gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-700 {{ isset($currentMitraId) ? 'sm:grid-cols-[auto_1fr_1fr]' : '' }}">
            @isset($currentMitraId)
                <button type="button" x-ref="resetButton"
                        @click="confirmingReset = true; $nextTick(() => $refs.cancelReset.focus())"
                        class="col-span-2 rounded-lg border border-red-200 px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950 sm:col-span-1">
                    Reset Assign
                </button>
            @endisset
            <button type="button" @click="$el.closest('dialog').close()" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold dark:border-slate-700">Batal</button>
            <button type="submit" :disabled="!selected"
                    class="rounded-lg bg-slate-900 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50 dark:bg-white dark:text-slate-900">
                {{ isset($currentMitraId) ? 'Reassign Mitra' : 'Assign Mitra' }}
            </button>
        </div>
    </form>
    @isset($currentMitraId)
        @include('admin.preparation.reset-assign-form')
    @endisset
</div>
