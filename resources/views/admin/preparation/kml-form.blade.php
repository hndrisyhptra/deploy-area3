<div x-data="{ confirming: false, selectedFile: null, fileError: '' }">
    <div class="space-y-4 px-5 pt-5">
        <div class="min-w-0">
            <p class="break-words font-semibold">{{ $preparation->lop->lop_name }}</p>
            <p class="mt-0.5 text-sm text-slate-500 dark:text-slate-400">ID IHLD {{ $preparation->ihld_key }}</p>
        </div>

        @if($activeKml)
            <div class="flex items-center gap-3 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-slate-700 dark:bg-slate-800/60">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-lg bg-blue-100 text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">
                    <svg aria-hidden="true" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 6.75V15m6-6v8.25m.5 3.5L21 18V4.5l-6 3-6-3-6 3V21l6-3 6.5 2.75Z"/>
                    </svg>
                </span>
                <div class="min-w-0 flex-1">
                    <p class="text-xs font-semibold text-blue-700 dark:text-blue-300">Desain aktif</p>
                    <p class="truncate text-sm font-medium" title="{{ $activeKmlName }}">{{ $activeKmlName }}</p>
                </div>
                <button type="button" x-ref="deleteKml" @click="confirming = true; $nextTick(() => $refs.cancelDeleteKml.focus())"
                        :hidden="confirming"
                        class="h-9 shrink-0 rounded-lg px-3 text-sm font-semibold text-red-700 hover:bg-red-50 focus-visible:outline-2 focus-visible:outline-red-600 dark:text-red-300 dark:hover:bg-red-950/50">
                    Hapus
                </button>
            </div>
        @endif
    </div>

    <form :hidden="confirming" method="post" action="{{ route('pt3.preparation.kml', $preparation->lop_id) }}" enctype="multipart/form-data">
        @csrf
        <div class="space-y-3 px-5 py-4">
            <label class="relative block cursor-pointer rounded-lg border border-dashed border-blue-300 bg-blue-50/50 px-4 py-5 text-center transition hover:border-blue-500 hover:bg-blue-50 focus-within:ring-2 focus-within:ring-blue-500 dark:border-blue-800 dark:bg-blue-950/30 dark:hover:bg-blue-950/60">
                <svg aria-hidden="true" class="mx-auto mb-2 h-6 w-6 text-blue-700 dark:text-blue-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.7">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V4m-4 4 4-4 4 4M4 16v4h16v-4"/>
                </svg>
                <span class="block truncate text-sm font-semibold" x-text="selectedFile?.name || 'Pilih atau seret file KML ke sini'">Pilih atau seret file KML ke sini</span>
                <span class="mt-1 block text-xs text-slate-600 dark:text-slate-400">.kml atau .xml · Maksimal 5 MB</span>
                <input type="file" name="kml_file" accept=".kml,.xml" required aria-label="Pilih file KML"
                       class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                       @change="selectedFile = $event.target.files[0] || null; fileError = selectedFile?.size > 5 * 1024 * 1024 ? 'Ukuran file melebihi 5 MB.' : ''">
            </label>
            <p x-show="fileError" x-text="fileError" role="alert" class="text-sm font-medium text-red-700 dark:text-red-300"></p>
            @if($activeKml)
                <p class="text-sm text-slate-600 dark:text-slate-400">File yang diunggah akan menjadi desain aktif. Versi sebelumnya disimpan di riwayat.</p>
            @endif
        </div>
        <div class="flex justify-end gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-700">
            <button type="button" @click="$el.closest('dialog').close()" class="h-10 rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">Batal</button>
            <button type="submit" x-bind:disabled="!selectedFile || !!fileError"
                    class="h-10 rounded-lg bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800 disabled:cursor-not-allowed disabled:opacity-50">
                {{ $activeKml ? 'Ganti KML' : 'Unggah KML' }}
            </button>
        </div>
    </form>

    @if($activeKml)
        <form :hidden="!confirming" hidden method="post" action="{{ route('pt3.preparation.kml.destroy', $preparation->lop_id) }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="kml_version" value="{{ hash('sha256', $activeKml) }}">
            <div class="px-5 py-4">
                <div class="space-y-1 rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950/40">
                    <p class="text-sm font-semibold text-red-800 dark:text-red-200">Hapus desain KML aktif?</p>
                    <p class="text-sm text-red-800 dark:text-red-200">LOP ini tidak akan menampilkan peta KML aktif sampai file baru diunggah. Versi ini tetap tersimpan di riwayat.</p>
                </div>
            </div>
            <div class="flex justify-end gap-3 border-t border-slate-200 px-5 py-4 dark:border-slate-700">
                <button type="button" x-ref="cancelDeleteKml" @click="confirming = false; $nextTick(() => $refs.deleteKml.focus())"
                        class="h-10 rounded-lg border border-slate-300 px-4 text-sm font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">Batal</button>
                <button type="submit" class="h-10 rounded-lg bg-red-700 px-4 text-sm font-semibold text-white hover:bg-red-800">Hapus KML</button>
            </div>
        </form>
    @endif
</div>
