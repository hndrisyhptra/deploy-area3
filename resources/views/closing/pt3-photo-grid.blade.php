<section data-attachment="{{ $attachment }}" class="{{ $card }} min-w-0 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-bold">{{ $categories[$attachment] }}</h3>
        @unless($isLact)
        <button type="button" @click="addSlot('{{ $attachment }}')"
                :disabled="photoCount >= limit || slotsByCategory['{{ $attachment }}'].length >= limit"
                aria-label="Tambah slot {{ $categories[$attachment] }}" title="Tambah slot {{ $categories[$attachment] }}"
                class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-slate-200 text-slate-700 hover:bg-slate-100 disabled:opacity-40 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">
            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
        </button>
        @endunless
    </div>
    <ol data-photo-grid class="grid gap-3 {{ $columns }}">
        <template x-for="(slot, index) in slotsByCategory['{{ $attachment }}']" :key="slot.key">
            <li data-photo-slot :data-filled-photo="hasPhoto(slot) ? slot.key : null" class="min-w-0 space-y-1.5">
                @if($isLact)
                    @if($bautSignature)
                        <input type="hidden" name="photo_order[]" :value="slot.retained">
                    @endif
                @else
                <input type="hidden" :name="'photos[' + slot.key + '][category]'" :value="slot.category" :disabled="!hasPhoto(slot)">
                <input type="hidden" :name="'photos[' + slot.key + '][retained]'" :value="slot.retained" :disabled="!hasPhoto(slot)">
                <input type="hidden" :name="'photos[' + slot.key + '][evidence_id]'" :value="slot.evidenceId" :disabled="!hasPhoto(slot)">
                @endif
                <div class="relative overflow-hidden rounded-lg border bg-slate-50 dark:bg-slate-800/60"
                     :class="{
                         'border-dashed border-slate-300 dark:border-slate-600': !hasPhoto(slot),
                         'border-slate-200 dark:border-slate-700': hasPhoto(slot),
                         'ring-2 ring-blue-500 ring-inset': activeSlot?.key === slot.key || dropKey === slot.key,
                         'opacity-50': draggedKey === slot.key,
                         'border-blue-400 dark:border-blue-500': draggedEvidence,
                     }"
                     @dragover="overEvidenceSlot($event)" @drop="dropEvidence(slot, $event)">
                    <button type="button" @click="openPicker(slot)" @disabled($isLact)
                            :aria-label="'Pilih Eviden {{ $categories[$attachment] }} {{ $attachment === 'opm' ? 'titik' : 'foto' }} ' + (index + 1)"
                            class="flex h-28 w-full items-center justify-center rounded-lg text-xs font-medium text-slate-500 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-blue-600 dark:text-slate-400">
                        <template x-if="slot.preview">
                            <img :src="slot.preview" :alt="slot.caption" draggable="false" loading="lazy" class="h-full w-full object-contain">
                        </template>
                        <span x-show="!slot.preview" class="p-2 text-center">
                            <span class="hidden lg:inline">Tarik foto ke sini</span><span class="lg:hidden">Pilih Eviden</span>
                        </span>
                    </button>
                    <button type="button" :data-photo-handle="slot.key" x-show="hasPhoto(slot)"
                            @pointerdown="startPhotoDrag(slot, $event)" @pointermove="trackPhotoDrag($event)"
                            @pointerup="finishPhotoDrag($event)" @pointercancel="cancelPhotoDrag($event)"
                            @lostpointercapture="cancelPhotoDrag($event)"
                            @keydown.left.prevent="moveToAdjacentPhoto(slot, -1)" @keydown.up.prevent="moveToAdjacentPhoto(slot, -1)"
                            @keydown.right.prevent="moveToAdjacentPhoto(slot, 1)" @keydown.down.prevent="moveToAdjacentPhoto(slot, 1)"
                            :aria-label="'Atur urutan {{ $categories[$attachment] }} ' + (index + 1)" aria-describedby="photo-sort-help"
                            aria-keyshortcuts="ArrowUp ArrowDown ArrowLeft ArrowRight" title="Seret untuk mengurutkan foto"
                            class="absolute left-1 top-1 inline-flex h-8 w-8 touch-none cursor-grab select-none items-center justify-center rounded-lg bg-slate-900/80 text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400 active:cursor-grabbing">
                        <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                            <circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/>
                            <circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/>
                            <circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/>
                        </svg>
                    </button>
                    @unless($isLact)
                    <button type="button" @click="clearSlot(slot)" x-show="hasPhoto(slot)"
                            :aria-label="'Kosongkan slot {{ $categories[$attachment] }} ' + (index + 1)" title="Kosongkan slot"
                            class="absolute right-1 top-1 inline-flex h-8 w-8 items-center justify-center rounded-lg bg-slate-900/80 text-white hover:bg-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-400">
                        <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                    @endunless
                </div>
                @if($isLact)
                    <p x-show="slot.caption" x-text="slot.caption" class="break-words text-xs text-slate-600 dark:text-slate-300"></p>
                @else
                <div class="flex flex-wrap items-center justify-between gap-x-1 text-xs">
                    <span class="font-semibold text-slate-600 dark:text-slate-300"
                          x-text="'{{ $attachment === 'opm' ? 'Titik' : 'Foto' }} ' + (index + 1)"></span>
                    <label class="relative cursor-pointer rounded-lg px-1 py-1 font-semibold text-blue-700 hover:bg-blue-50 focus-within:ring-2 focus-within:ring-blue-500 dark:text-blue-300 dark:hover:bg-slate-800">
                        <input type="file" :name="slot.uploadUrl ? 'photos[' + slot.key + '][file]' : null" :data-upload="slot.key"
                               :aria-label="'Unggah foto {{ $categories[$attachment] }} ' + (index + 1)" class="sr-only"
                               accept=".jpg,.jpeg,.png,.webp" @change="chooseUpload(slot, $event.target)">
                        Unggah
                    </label>
                </div>
                <input x-show="hasPhoto(slot)" type="text" :name="'photos[' + slot.key + '][caption]'" x-model="slot.caption"
                       :disabled="!hasPhoto(slot)" :aria-label="'Keterangan {{ $categories[$attachment] }} ' + (index + 1)"
                       maxlength="240" placeholder="Keterangan" class="block w-full min-w-0 rounded-lg border-slate-300 bg-white px-2 py-1.5 text-xs dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100">
                @endif
            </li>
        </template>
    </ol>
</section>
