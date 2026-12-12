<form method="post" action="{{ $assignUrl }}" hidden :hidden="!confirmingReset">
    @csrf
    @method('DELETE')
    <input type="hidden" name="current_mitra_id" value="{{ $currentMitraId }}">

    <div class="space-y-2 px-5 py-4">
        <p class="text-sm font-semibold">{{ $lopName }}</p>
        <p class="text-sm text-slate-600 dark:text-slate-300">
            Lepaskan penugasan dari <strong>{{ $currentMitra?->name ?? 'Mitra saat ini' }}</strong>?
        </p>
        <p class="text-sm text-slate-600 dark:text-slate-300">LOP akan kembali tersedia untuk penugasan. Progres, eviden, dan riwayat tetap tersimpan.</p>
    </div>

    <div class="grid grid-cols-2 gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-700">
        <button type="button" x-ref="cancelReset"
                @click="confirmingReset = false; $nextTick(() => $refs.resetButton.focus())"
                class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-semibold dark:border-slate-700">Kembali</button>
        <button type="submit" class="rounded-lg bg-red-700 px-4 py-2.5 text-sm font-semibold text-white hover:bg-red-800">Reset Assign</button>
    </div>
</form>
