@extends('layouts.admin')

@section('content')
@php
    $fieldsLabel = \App\Models\Pt3ClosingDocument::FIELDS;
    $categories = \App\Models\Pt3ClosingDocument::ATTACHMENTS;
    $title = strtoupper($kind);
    $downloadUrl = $document?->generated_at ? route('closing.pt3.word.download', [$item->getKey(), $kind]) : null;
    $card = 'rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5';
    $field = 'mt-1 block w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100';
    $secondary = 'inline-flex items-center justify-center rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm font-semibold hover:bg-slate-50 disabled:opacity-50 dark:border-slate-600 dark:bg-slate-800 dark:hover:bg-slate-700';
    $primary = 'rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50';
    $groups = [
        'Identitas Dokumen' => ['project', 'contract', 'order', 'mitra', 'number', 'place', 'date'],
        'Penandatangan' => ['signer_tif', 'position_tif', 'signer_mitra', 'position_mitra'],
        'Catatan' => ['notes', 'changes', 'redesign'],
    ];
@endphp

<section class="mx-auto max-w-screen-xl space-y-5 text-slate-900 dark:text-slate-100"
      x-data="pt3ClosingDocument(@js($photos), @js(route('closing.pt3.word.evidence', $item->getKey())), @js(\App\Models\Pt3ClosingDocument::MAX_PHOTOS), @js($downloadUrl && request()->boolean('autodownload')))"
      @pageshow.window="submitting = false" @blur.window="cancelPhotoDrag()"
      @keydown.escape.window="cancelPhotoDrag(); if (!$refs.picker.open) closePicker()">
    <header class="{{ $card }}">
        <a href="{{ route('closing.waspang.index') }}" class="text-sm font-semibold text-blue-700 hover:underline dark:text-blue-300">← Kembali ke Closing</a>
        <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-xl font-bold sm:text-2xl">Generate {{ $title }} PT3</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $item->lop_name }} · {{ $item->id_ihld ?: '—' }} · {{ $item->branch ?: '—' }}</p>
            </div>
            @if($downloadUrl)
                <div class="text-right">
                    <a href="{{ $downloadUrl }}" x-ref="download" class="{{ $secondary }}">Unduh Word terakhir</a>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $document->generated_at->format('d M Y H:i') }}</p>
                </div>
            @endif
        </div>
    </header>

    @if(session('success'))
        <p role="status" class="{{ $card }} text-sm font-medium">{{ session('success') }}</p>
    @endif
    @if($errors->any())
        <ul role="alert" class="list-inside list-disc space-y-1 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route('closing.pt3.word.save', [$item->getKey(), $kind]) }}" enctype="multipart/form-data"
          class="grid gap-5 lg:grid-cols-[minmax(0,2fr)_minmax(15rem,1fr)] lg:items-start"
          @submit="if (submitting) { $event.preventDefault() } else { $refs.intent.value = $event.submitter?.value ?? 'draft'; submitting = true }">
        @csrf
        <input type="hidden" name="revision" value="{{ is_scalar(old('revision')) ? old('revision') : ($document?->revision ?? 0) }}">
        <input type="hidden" name="intent" value="draft" x-ref="intent">

        <div class="min-w-0 space-y-5">
            @foreach($groups as $group => $keys)
                <section class="{{ $card }}">
                    <h2 class="mb-4 text-base font-bold">{{ $group }}</h2>
                    <div class="grid gap-4 {{ $group === 'Catatan' ? '' : 'sm:grid-cols-2' }}">
                        @foreach($keys as $key)
                            @php
                                $value = old('fields.'.$key, $fields[$key] ?? '');
                                $value = is_scalar($value) ? $value : '';
                                $required = in_array($key, ['project', 'mitra', 'place', 'date'], true);
                            @endphp
                            <label class="text-sm font-semibold">
                                {{ $fieldsLabel[$key] }}@if($required) <span class="text-slate-500 dark:text-slate-400">*</span>@endif
                                @if($group === 'Catatan')
                                    <textarea name="fields[{{ $key }}]" rows="3" maxlength="4000" class="{{ $field }}">{{ $value }}</textarea>
                                @else
                                    <input name="fields[{{ $key }}]" type="{{ $key === 'date' ? 'date' : 'text' }}" value="{{ $value }}"
                                           maxlength="240" class="{{ $field }}">
                                @endif
                            </label>
                        @endforeach
                    </div>
                    @if($group === 'Identitas Dokumen')
                        <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">* Wajib saat membuat Word.</p>
                    @endif
                </section>
            @endforeach

            <section class="{{ $card }}" aria-labelledby="pt3-word-boq">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="pt3-word-boq" class="text-base font-bold">BOQ LOP</h2>
                    <span class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $boq->count() }} item</span>
                </div>
                <div class="max-h-64 overflow-auto rounded-lg border border-slate-200 dark:border-slate-700"
                     tabindex="0" role="region" aria-labelledby="pt3-word-boq">
                    <table class="w-full min-w-[29rem] text-left text-sm">
                        <thead class="sticky top-0 bg-slate-100 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-200">
                            <tr>
                                <th scope="col" class="px-3 py-2">Designator</th>
                                <th scope="col" class="px-3 py-2">Uraian</th>
                                <th scope="col" class="px-3 py-2">Satuan</th>
                                <th scope="col" class="px-3 py-2 text-right">Plan</th>
                                <th scope="col" class="px-3 py-2 text-right">Realisasi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                            @forelse($boq as $row)
                                <tr>
                                    <th scope="row" class="px-3 py-2 font-semibold">{{ $row->designator }}</th>
                                    <td class="px-3 py-2">{{ $row->item_name }}</td>
                                    <td class="px-3 py-2">{{ $row->unit }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $row->quantity_plan ?? '—' }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums">{{ $row->quantity_actual ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="px-3 py-4 text-slate-500 dark:text-slate-400">BOQ untuk LOP ini belum tersedia.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="{{ $card }}">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-bold">Foto Lampiran</h2>
                        <p class="text-sm text-slate-500 dark:text-slate-400">Seret pegangan untuk mengurutkan foto dalam tiap kategori.</p>
                    </div>
                    <button type="button" @click="addSlot()" :disabled="slots.length >= limit" class="{{ $secondary }}">+ Tambah Slot Foto</button>
                </div>
                <p x-show="!slots.length" class="rounded-lg border border-dashed border-slate-300 p-4 text-sm text-slate-500 dark:border-slate-700 dark:text-slate-400">
                    Belum ada foto. Tambahkan slot untuk memilih eviden atau mengunggah foto.
                </p>
                <p id="photo-sort-help" class="sr-only">Gunakan panah atas atau bawah untuk mengubah urutan foto dengan keyboard.</p>
                <p aria-live="polite" class="sr-only" x-text="sortAnnouncement"></p>
                <ol x-ref="photoList" class="space-y-3">
                    <template x-for="(slot, index) in slots" :key="slot.key">
                        <li data-photo-slot class="relative rounded-lg border border-slate-200 p-3 dark:border-slate-700"
                            @dragover="overEvidenceSlot($event)" @drop="dropEvidence(slot, $event)"
                            :class="{
                                'opacity-60': draggedKey === slot.key,
                                'ring-2 ring-blue-500': activeSlot?.key === slot.key,
                                'border-dashed ring-1 ring-inset ring-blue-300 dark:ring-blue-600': draggedEvidence,
                            }">
                            <span aria-hidden="true" x-show="dropIndex === index"
                                  class="pointer-events-none absolute -top-2 left-0 right-0 h-1 rounded-lg bg-blue-600"></span>
                            <span aria-hidden="true" x-show="dropIndex === slots.length && index === slots.length - 1"
                                  class="pointer-events-none absolute -bottom-2 left-0 right-0 h-1 rounded-lg bg-blue-600"></span>
                            <input type="hidden" :name="'photos[' + index + '][retained]'" :value="slot.retained">
                            <input type="hidden" :name="'photos[' + index + '][evidence_id]'" :value="slot.evidenceId">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <button type="button" :data-photo-handle="slot.key" :disabled="slots.length < 2"
                                            @pointerdown="startPhotoDrag(slot, $event)" @pointermove="trackPhotoDrag($event)"
                                            @pointerup="finishPhotoDrag($event)" @pointercancel="cancelPhotoDrag($event)"
                                            @lostpointercapture="cancelPhotoDrag($event)"
                                            @keydown.up.prevent="moveSlot(index, index - 1)" @keydown.down.prevent="moveSlot(index, index + 1)"
                                            :aria-label="'Atur urutan foto ' + (index + 1)" aria-describedby="photo-sort-help"
                                            aria-keyshortcuts="ArrowUp ArrowDown" title="Seret untuk mengurutkan foto"
                                            class="inline-flex h-10 w-10 touch-none cursor-grab select-none items-center justify-center rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-600 active:cursor-grabbing disabled:cursor-default disabled:opacity-40 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">
                                        <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="currentColor">
                                            <circle cx="9" cy="5" r="1.5"/><circle cx="15" cy="5" r="1.5"/>
                                            <circle cx="9" cy="12" r="1.5"/><circle cx="15" cy="12" r="1.5"/>
                                            <circle cx="9" cy="19" r="1.5"/><circle cx="15" cy="19" r="1.5"/>
                                        </svg>
                                    </button>
                                    <span class="text-sm font-bold" x-text="'Foto ' + (index + 1)"></span>
                                </div>
                                <button type="button" @click="removeSlot(index)" class="{{ $secondary }}">Hapus</button>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)]">
                                <div class="flex min-h-28 items-center justify-center overflow-hidden rounded-lg border border-dashed border-slate-300 bg-slate-50 dark:border-slate-600 dark:bg-slate-800">
                                    <template x-if="slot.preview">
                                        <img :src="slot.preview" alt="Pratinjau foto lampiran" loading="lazy" class="h-28 w-full object-contain">
                                    </template>
                                    <span x-show="!slot.preview" class="p-2 text-center text-xs text-slate-500 dark:text-slate-400"
                                          x-text="slot.evidenceId ? 'Eviden #' + slot.evidenceId : (slot.name ? 'Foto tambahan' : 'Slot foto kosong')"></span>
                                </div>
                                <div class="space-y-2">
                                    <label class="block text-xs font-semibold">Kategori
                                        <select :name="'photos[' + index + '][category]'" x-model="slot.category" class="{{ $field }}">
                                            @foreach($categories as $value => $category)
                                                <option value="{{ $value }}">{{ $category }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label class="block text-xs font-semibold">Keterangan
                                        <input :name="'photos[' + index + '][caption]'" x-model="slot.caption" maxlength="240" class="{{ $field }}">
                                    </label>
                                </div>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <button type="button" @click="openPicker(slot)" class="{{ $secondary }}">Pilih Eviden</button>
                                <label class="{{ $secondary }} cursor-pointer focus-within:ring-2 focus-within:ring-blue-500">
                                    <input type="file" :name="'photos[' + index + '][file]'" :data-upload="slot.key"
                                           class="sr-only" accept=".jpg,.jpeg,.png,.webp" @change="chooseUpload(slot, $event.target)">
                                    Unggah Foto
                                </label>
                                <span class="min-w-0 break-all text-xs text-slate-500 dark:text-slate-400" x-text="slot.name"></span>
                            </div>
                        </li>
                    </template>
                </ol>
                <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">JPG, PNG, atau WEBP. Maksimal {{ \App\Services\EvidenceUploadLimits::effectiveFileMiB() }} MB per foto tambahan.</p>
            </section>
        </div>

        <aside class="sticky bottom-0 z-10 min-w-0 space-y-3 lg:top-4 lg:bottom-auto" aria-label="Galeri dan aksi dokumen">
            <section class="{{ $card }} hidden space-y-3 lg:block">
                <h2 class="text-base font-bold">Galeri Eviden Disetujui</h2>
                @include('closing.pt3-evidence-gallery', ['inDialog' => false])
            </section>
            <div class="grid grid-cols-2 gap-2 rounded-lg border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-1">
                <button type="submit" value="draft" :disabled="submitting" class="{{ $secondary }}">Simpan Draf</button>
                <button type="submit" value="generate" :disabled="submitting" class="{{ $primary }}">Generate &amp; Unduh Word</button>
            </div>
        </aside>
    </form>

    <dialog x-ref="picker" @click.self="closePicker()" @cancel.prevent="closePicker()" aria-labelledby="pt3-word-picker-title"
            class="m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-3xl overflow-y-auto rounded-lg border border-slate-200 bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white sm:p-5">
        <div class="mb-4 flex items-center justify-between gap-2">
            <h2 id="pt3-word-picker-title" class="text-base font-bold">Pilih Eviden yang Disetujui</h2>
            <button type="button" @click="closePicker()" class="{{ $secondary }}">Tutup</button>
        </div>
        @include('closing.pt3-evidence-gallery', ['inDialog' => true])
    </dialog>
</section>
@endsection
