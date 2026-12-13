@extends('layouts.admin')

@section('content')
@php
    $fieldsLabel = \App\Models\Pt3ClosingDocument::FIELDS;
    $categories = \App\Models\Pt3ClosingDocument::ATTACHMENTS;
    $isLact = $kind === 'lact';
    $choices = $isLact ? \App\Models\Pt3ClosingDocument::LACT_CHOICES : [];
    $mainAttachments = ['ut', 'work'];
    $technicalAttachments = ['otdr', 'mancore', 'abd', 'kml'];
    $additionalAttachments = array_diff(array_keys($categories), $mainAttachments, $technicalAttachments, ['opm']);
    $defaultSlots = array_replace(array_fill_keys(array_keys($categories), 1), [
        'ut' => 2, 'work' => 2, 'opm' => 4,
    ]);
    $shownAttachments = $isLact ? array_unique(array_column($photos, 'category')) : array_keys($categories);
    if ($isLact) {
        $defaultSlots = array_fill_keys(array_keys($categories), 0);
    }
    $hasAdditionalPhotos = array_intersect(array_column($photos, 'category'), $additionalAttachments) !== [];
    $showAdditional = array_intersect($shownAttachments, $additionalAttachments) !== [];
    $shownTechnical = array_intersect($technicalAttachments, $shownAttachments);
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
    if ($isLact) {
        $fieldsLabel += \App\Models\Pt3ClosingDocument::LACT_FIELDS;
        $fieldsLabel['signer_mitra'] = 'Nama Waspang';
        $fieldsLabel['position_mitra'] = 'Jabatan Waspang';
        $groups['Penandatangan'] = ['signer_mitra', 'nik_waspang', 'position_mitra'];
        $groups['Catatan'] = ['notes', 'changes'];
        $groups['Hasil Pemeriksaan CT'] = ['ct_specification', 'ct_ut'];
        $groups['Berita Acara Redesign'] = [
            'redesign_date', 'redesign_order_value', 'redesign_initial_ports', 'redesign_initial_cpp',
            'redesign_value', 'redesign_ports', 'redesign_prelim', 'redesign_cpp',
            'signer_tif', 'position_tif', 'signer_telkomsel', 'position_telkomsel', 'redesign',
        ];
    }
@endphp

<section class="mx-auto max-w-screen-xl space-y-5 text-slate-900 dark:text-slate-100"
      x-data="pt3ClosingDocument(@js($photos), @js($categories), @js($defaultSlots), @js($isLact ? null : route('closing.pt3.word.evidence', $item->getKey())), @js(\App\Models\Pt3ClosingDocument::MAX_PHOTOS), @js($downloadUrl && request()->boolean('autodownload')))"
      @pageshow.window="submitting = false" @blur.window="cancelPhotoDrag()"
      @keydown.escape.window="cancelPhotoDrag(); if ($refs.picker && !$refs.picker.open) closePicker()">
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
                @if($group === 'Berita Acara Redesign')
                    <details class="{{ $card }}" @if(collect($keys)->contains(fn ($key) => filled(old('fields.'.$key, $fields[$key] ?? null)))) open @endif>
                    <summary class="mb-4 cursor-pointer text-base font-bold">{{ $group }}</summary>
                @else
                    <section class="{{ $card }}">
                    <h2 class="mb-4 text-base font-bold">{{ $group }}</h2>
                @endif
                    <div class="grid gap-4 {{ $group === 'Catatan' ? '' : 'sm:grid-cols-2' }}">
                        @foreach($keys as $key)
                            @php
                                $value = old('fields.'.$key, $fields[$key] ?? '');
                                $value = is_scalar($value) ? $value : '';
                                $required = in_array($key, ['project', 'mitra', 'place', 'date'], true);
                            @endphp
                            <label class="text-sm font-semibold">
                                {{ $fieldsLabel[$key] }}@if($required) <span class="text-slate-500 dark:text-slate-400">*</span>@endif
                                @if(in_array($key, ['notes', 'changes', 'redesign'], true))
                                    <textarea name="fields[{{ $key }}]" rows="3" maxlength="4000" class="{{ $field }}">{{ $value }}</textarea>
                                @elseif(isset($choices[$key]))
                                    <select name="fields[{{ $key }}]" class="{{ $field }}">
                                        <option value="">Pilih hasil pemeriksaan</option>
                                        @foreach($choices[$key] as $option => $label)
                                            <option value="{{ $option }}" @selected($value === $option)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input name="fields[{{ $key }}]" type="{{ in_array($key, ['date', 'redesign_date'], true) ? 'date' : 'text' }}" value="{{ $value }}"
                                           maxlength="240" class="{{ $field }}">
                                @endif
                            </label>
                        @endforeach
                    </div>
                    @if($group === 'Identitas Dokumen')
                        <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">* Wajib saat membuat Word.</p>
                    @endif
                @if($group === 'Berita Acara Redesign')
                    </details>
                @else
                    </section>
                @endif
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
                                <th scope="col" class="px-3 py-2 text-right">{{ $isLact ? 'DRM (Plan)' : 'Plan' }}</th>
                                <th scope="col" class="px-3 py-2 text-right">{{ $isLact ? 'Actual' : 'Realisasi' }}</th>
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

            @if($kind === 'lact')
                <input type="hidden" name="baut_signature" value="{{ $bautSignature }}">
                @if(!$bautSignature)
                    <section class="{{ $card }} space-y-2">
                        <p class="text-sm text-slate-600 dark:text-slate-300">
                            {{ $bautUpdated
                                ? 'Lampiran BAUT lama telah diedit setelah Word dibuat. Generate BAUT kembali sebelum membuat LACT.'
                                : 'Generate BAUT untuk LOP ini agar lampirannya siap dipakai di LACT.' }}
                        </p>
                        <a class="{{ $secondary }}" href="{{ route('closing.pt3.word.edit', [$item->getKey(), 'baut']) }}">Buka Editor BAUT</a>
                    </section>
                @endif
            @endif
            <section aria-labelledby="pt3-attachments" class="space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <h2 id="pt3-attachments" class="text-base font-bold">{{ $isLact ? 'Foto Lampiran BAUT' : 'Foto Lampiran' }}</h2>
                        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                            {{ $isLact ? 'Foto terisi dari pilihan BAUT. Seret pegangan untuk mengatur urutannya di LACT.'
                                : 'Isi slot sesuai jenis lampiran. Gunakan pegangan pada foto untuk mengatur urutannya.' }}
                        </p>
                    </div>
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400" x-text="photoCount + (@js($isLact) ? '' : ' / ' + limit) + ' foto'"></span>
                </div>
                <p id="photo-sort-help" class="sr-only">Gunakan tombol panah untuk memindahkan foto dalam grid lampiran.</p>
                <p aria-live="polite" class="sr-only" x-text="sortAnnouncement"></p>

                @foreach(array_intersect($mainAttachments, $shownAttachments) as $attachment)
                    @include('closing.pt3-photo-grid', ['columns' => 'grid-cols-2'])
                @endforeach

                @if(in_array('opm', $shownAttachments, true))
                    @include('closing.pt3-photo-grid', ['attachment' => 'opm', 'columns' => 'grid-cols-2 xl:grid-cols-4'])
                @endif

                @if($shownTechnical)
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach($shownTechnical as $attachment)
                            @include('closing.pt3-photo-grid', ['columns' => 'grid-cols-1'])
                        @endforeach
                    </div>
                @endif

                @if($showAdditional)
                <details class="rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" @if($hasAdditionalPhotos) open @endif>
                    <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-slate-700 dark:text-slate-200">Lampiran lainnya</summary>
                    <div class="grid gap-3 p-3 pt-0 sm:grid-cols-2">
                        @foreach(array_intersect($additionalAttachments, $shownAttachments) as $attachment)
                            @include('closing.pt3-photo-grid', ['columns' => 'grid-cols-1'])
                        @endforeach
                    </div>
                </details>
                @endif
                @if(!$isLact)
                    <p class="text-xs text-slate-500 dark:text-slate-400">JPG, PNG, atau WEBP. Maksimal {{ \App\Services\EvidenceUploadLimits::effectiveFileMiB() }} MB per foto tambahan.</p>
                @elseif($photos === [])
                    <p class="text-sm text-slate-500 dark:text-slate-400">Belum ada foto lampiran yang dipilih di BAUT.</p>
                @endif
            </section>
        </div>

        <aside class="sticky bottom-0 z-10 min-w-0 space-y-3 lg:top-4 lg:bottom-auto" aria-label="Galeri dan aksi dokumen">
            @if($kind === 'baut')
            <section class="{{ $card }} hidden space-y-3 lg:block">
                <h2 class="text-base font-bold">Galeri Eviden Disetujui</h2>
                @include('closing.pt3-evidence-gallery', ['inDialog' => false])
            </section>
            @endif
            <div class="grid grid-cols-2 gap-2 rounded-lg border border-slate-200 bg-white p-3 shadow-sm dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-1">
                <button type="submit" value="draft" :disabled="submitting || @js($item->closing->rekon_at !== null)" class="{{ $secondary }}">Simpan Draf</button>
                <button type="submit" value="generate" :disabled="submitting || @js($item->closing->rekon_at !== null || ($kind === 'lact' && !$bautSignature))" class="{{ $primary }}">Generate &amp; Unduh Word</button>
            </div>
        </aside>
    </form>

    @unless($isLact)
    <dialog x-ref="picker" @click.self="closePicker()" @cancel.prevent="closePicker()" aria-labelledby="pt3-word-picker-title"
            class="m-auto max-h-[85dvh] w-[calc(100%-2rem)] max-w-3xl overflow-y-auto rounded-lg border border-slate-200 bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-white sm:p-5">
        <div class="mb-4 flex items-center justify-between gap-2">
            <h2 id="pt3-word-picker-title" class="text-base font-bold">Pilih Eviden yang Disetujui</h2>
            <button type="button" @click="closePicker()" class="{{ $secondary }}">Tutup</button>
        </div>
        @include('closing.pt3-evidence-gallery', ['inDialog' => true])
    </dialog>
    @endunless
</section>
@endsection
