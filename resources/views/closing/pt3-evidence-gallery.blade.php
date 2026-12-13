<div class="space-y-3">
    <div class="flex items-center gap-2">
        <input type="search" x-model="search" maxlength="100" @keydown.enter.prevent="loadEvidence(1)"
               @if($inDialog) autofocus @else x-ref="gallerySearch" @endif
               aria-label="Cari eviden" placeholder="Cari tahap atau foto"
               class="min-w-0 flex-1 rounded-lg border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100">
        <button type="button" @click="loadEvidence(1)" :disabled="loading" class="{{ $secondary }}">Cari</button>
    </div>

    @unless($inDialog)
        <div class="flex items-start justify-between gap-2 text-xs text-slate-600 dark:text-slate-300" aria-live="polite">
            <p x-text="targetSlotNumber ? 'Pilih eviden untuk Foto ' + targetSlotNumber + '.' : (selectedPhoto ? 'Eviden dipilih. Klik Pilih Eviden pada slot tujuan.' : 'Seret foto ke slot lampiran atau pilih lewat tombol Pilih Eviden.')"></p>
            <button type="button" x-show="targetSlotNumber || selectedPhoto" @click="closePicker()"
                    class="shrink-0 font-semibold text-blue-700 hover:underline dark:text-blue-300">Batal pilih</button>
        </div>
    @endunless

    <p x-show="loading" role="status" class="text-sm text-slate-500 dark:text-slate-400">Memuat eviden…</p>
    <p x-show="loadError" role="alert" class="text-sm text-red-700 dark:text-red-300">Eviden gagal dimuat. Coba cari kembali.</p>
    <p x-show="loaded && !loading && !loadError && !choices.length" class="text-sm text-slate-500 dark:text-slate-400">Belum ada foto yang cocok.</p>

    <div class="space-y-2 overflow-y-auto {{ $inDialog ? 'max-h-[55dvh]' : 'max-h-[min(46vh,30rem)] pr-1' }}">
        <template x-for="group in groupedEvidence" :key="group.stage">
            <details open class="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
                <summary class="cursor-pointer bg-slate-50 px-3 py-2 text-xs font-semibold capitalize dark:bg-slate-800">
                    <span x-text="group.stage"></span>
                    <span class="float-right text-slate-500 dark:text-slate-400" x-text="group.photos.length + ' foto'"></span>
                </summary>
                <ul class="grid grid-cols-2 gap-2 p-2 {{ $inDialog ? 'sm:grid-cols-3' : '' }}">
                    <template x-for="photo in group.photos" :key="photo.id">
                        <li class="min-w-0">
                            <button type="button" @click="choose(photo)" :aria-pressed="selectedPhoto?.id === photo.id"
                                    @unless($inDialog) draggable="true" @dragstart="startEvidenceDrag(photo, $event)" @dragend="draggedEvidence = null" @endunless
                                    :class="{'border-blue-500 ring-1 ring-blue-500': selectedPhoto?.id === photo.id}"
                                    class="block h-full w-full rounded-lg border border-slate-200 p-1.5 text-left hover:border-blue-400 dark:border-slate-700 {{ $inDialog ? '' : 'cursor-grab active:cursor-grabbing' }}">
                                <img :src="photo.url" alt="" loading="lazy" draggable="false"
                                     class="mb-1.5 h-20 w-full rounded-lg bg-slate-100 object-contain dark:bg-slate-800">
                                <span class="line-clamp-2 break-words text-xs font-semibold" x-text="photo.label"></span>
                            </button>
                        </li>
                    </template>
                </ul>
            </details>
        </template>
    </div>

    <div x-show="!loading && !loadError && (page > 1 || more)" class="flex flex-wrap justify-end gap-2">
        <button type="button" x-show="page > 1" @click="loadEvidence(page - 1)" class="{{ $secondary }}">Sebelumnya</button>
        <button type="button" x-show="more" @click="loadEvidence(page + 1)" class="{{ $secondary }}">Berikutnya</button>
    </div>
</div>
