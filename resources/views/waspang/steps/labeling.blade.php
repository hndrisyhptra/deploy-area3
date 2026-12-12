@extends('layouts.waspang')

@section('content')
@php
    $selectedIds = $labeling->selectedIds ?? [];
    $boqItems = $materialSource['items'];
    $selectedItems = $boqItems->whereIn('id_boq', $selectedIds);
    $reference = $materialSource['source'] === 'survey_round'
        ? 'BOQ Survey Tahap '.$materialSource['round']->round_number
        : 'BOQ Plan';
    $card = 'rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $muted = 'text-xs text-slate-600 dark:text-slate-400';
@endphp

<div class="space-y-4 pb-24">
    @include('waspang.partials.stepper')

    <div class="space-y-4 px-4">
        <section class="{{ $card }}">
            <p class="{{ $muted }}">{{ $project->lop->lop_name ?? $project->project_name }}</p>
            <h2 class="mt-1 text-sm font-bold">Eviden Pelabelan</h2>
            <p class="mt-1 {{ $muted }}">Acuan designator {{ $reference }}.</p>
            <p class="mt-2 text-xs font-semibold">
                @if($labeling->selectedIds === null)
                    Menunggu pilihan item pelabelan
                @elseif($selectedIds === [])
                    Tidak Ada Item Pelabelan
                @else
                    {{ $selectedItems->count() }} item dipilih · {{ \App\View\Pt3ExecutionReview::stepperStatusLabel($labeling->state()) }}
                @endif
            </p>
        </section>

        @if($errors->any() && ! $errors->has('file'))
            <p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">{{ $errors->first() }}</p>
        @endif

        @if($labeling->selectedIds !== null && ! $labeling->selectionMatches($boqItems))
            <p class="{{ $card }} {{ $muted }}">Sebagian item pilihan sudah di luar BOQ aktif. Sesuaikan pilihan pelabelan.</p>
        @endif

        @if($canEdit)
            <details class="{{ $card }}" @if($labeling->selectedIds === null || $errors->has('boq_item_ids')) open @endif>
                <summary class="cursor-pointer text-sm font-bold">{{ $labeling->selectedIds === null ? 'Pilih Item Pelabelan' : 'Ubah Item Pelabelan' }}</summary>

                @if($boqItems->isNotEmpty())
                    <form method="POST" action="{{ route('waspang.projects.labeling.store', $project->getKey()) }}" class="mt-3 space-y-3">
                        @csrf
                        <input type="hidden" name="decision" value="selected">
                        <fieldset class="max-h-64 space-y-1 overflow-y-auto">
                            <legend class="mb-2 {{ $muted }}">Centang designator yang perlu foto pelabelan. Hapus centang untuk mengeluarkan item dari daftar.</legend>
                            @foreach($boqItems as $item)
                                <label class="flex cursor-pointer items-start gap-2 rounded-lg border border-slate-200 p-2 text-xs dark:border-slate-700">
                                    <input type="checkbox" name="boq_item_ids[]" value="{{ $item->getKey() }}"
                                           @checked(in_array((int) $item->getKey(), $selectedIds, true))
                                           class="mt-0.5 rounded border-slate-300 text-[#1565D8]">
                                    <span><strong>{{ $item->designator }}</strong> {{ $item->item_name }}</span>
                                </label>
                            @endforeach
                        </fieldset>
                        <button class="min-h-10 w-full rounded-lg bg-[#1565D8] px-3 text-xs font-bold text-white hover:bg-[#0F4FAF]">Simpan Pilihan</button>
                    </form>
                @else
                    <p class="mt-3 {{ $muted }}">BOQ aktif belum berisi item material.</p>
                @endif

                <form method="POST" action="{{ route('waspang.projects.labeling.store', $project->getKey()) }}" class="mt-3">
                    @csrf
                    <button name="decision" value="not_required" class="min-h-10 w-full rounded-lg border border-slate-300 px-3 text-xs font-bold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
                        Tidak Ada Item Pelabelan
                    </button>
                </form>
            </details>
        @endif

        @foreach($selectedItems as $item)
            @php($photos = $labeling->filesByItem->get($item->getKey(), collect())->sortByDesc('id_evidence'))
            <details class="{{ $card }}" @if($loop->first || $photos->contains('status', 'rejected')) open @endif>
                <summary class="cursor-pointer text-sm font-bold">{{ $item->designator }} · {{ $item->item_name }}</summary>
                <p class="mt-1 {{ $muted }}">{{ $item->quantity_plan }} {{ $item->unit }} · {{ $photos->count() }} foto terlampir</p>
                <div class="mt-3 space-y-3">
                    @include('waspang.partials.evidence-photo-grid', ['photos' => $photos, 'readOnly' => ! $canEdit, 'photoOnly' => true])
                    @if($canEdit)
                        <button type="button" onclick="openUploadModal(@js((string) $item->getKey()), @js($item->item_name), @js($item->designator), @js($item->quantity_plan), @js($item->unit), @js($item->quantity_actual))"
                                class="min-h-9 w-full rounded-lg bg-[#1565D8] px-3 text-xs font-bold text-white hover:bg-[#0F4FAF]">
                            <i aria-hidden="true" class="fa-solid fa-camera mr-1"></i> Upload Eviden Pelabelan
                        </button>
                    @endif
                </div>
            </details>
        @endforeach

        @if($labeling->history()->isNotEmpty())
            <details class="{{ $card }}">
                <summary class="cursor-pointer text-sm font-bold">Riwayat Eviden Finishing</summary>
                <div class="mt-3">
                    @include('waspang.partials.evidence-photo-grid', ['photos' => $labeling->history(), 'readOnly' => true])
                </div>
            </details>
        @endif

        @if($mitraProgress['complete'])
            <a href="{{ route('waspang.projects.review_final', $project->getKey()) }}"
               class="flex min-h-11 items-center justify-center rounded-lg bg-[#1565D8] px-3 text-sm font-bold text-white hover:bg-[#0F4FAF]">
                Review BOQ Final
            </a>
        @endif
    </div>

    @if($canEdit && $selectedItems->isNotEmpty())
        @include('waspang.partials.finishing-upload', ['isLabelingUpload' => true, 'referenceLabel' => 'Volume '.$reference])
    @endif

    @include('waspang.partials.bottom-nav', ['active' => 'inbox'])
</div>
@endsection

@section('scripts')
@stack('finishing-upload-scripts')
@endsection
