@extends('layouts.admin')

@section('content')
@php
    $labels = \App\Models\Pt3Preparation::DOCUMENTS;
    $editor = in_array(auth()->user()->role, ['admin_tif', 'superadmin'], true);
    $editable = $editor && in_array($preparation->review_status, ['draft', 'pending', 'returned'], true);
    $lopId = $preparation->lop_id;
    $card = 'rounded-lg border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900';
    $field = 'w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $button = 'inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50';
@endphp
@fragment('preparation-detail')
<div class="mx-auto max-w-5xl space-y-5 text-slate-900 dark:text-slate-100 {{ request()->boolean('modal') ? 'p-5' : '' }}">
    <header>
        @unless(request()->boolean('modal'))
            <a class="text-sm font-semibold text-blue-700 dark:text-blue-400" href="{{ route($editor ? 'admin.data-ihld' : 'pt3.preparation.index') }}">Kembali ke {{ $editor ? 'Data ID IHLD' : 'Inbox Waspang TIF' }}</a>
        @endunless
        <h1 class="mt-1 text-2xl font-black">{{ $preparation->lop->lop_name }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $preparation->ihld_key }} · {{ $preparation->district }}</p>
    </header>

    @if(session('success') || session('error') || $errors->any())
        <div role="status" class="{{ $card }} text-sm">{{ session('success') ?? session('error') ?? $errors->first() }}</div>
    @endif

    <section class="{{ $card }}">
        <dl class="grid gap-4 text-sm sm:grid-cols-4">
            <div><dt class="font-bold">Status Pengajuan</dt><dd>{{ \App\Models\Pt3Preparation::STATUSES[$preparation->review_status] }}</dd></div>
            <div><dt class="font-bold">BOQ / Package</dt><dd>{{ $boqReady ? ($preparation->lop->package?->package_name ?? 'Siap') : 'Belum lengkap' }}</dd></div>
            <div><dt class="font-bold">Masuk Verifikasi</dt><dd>{{ $preparation->submitted_at?->format('d M Y H:i') ?? '—' }}</dd></div>
            <div>
                <dt class="font-bold">Mitra</dt>
                <dd>{{ $preparation->mitra?->name ?? 'Belum ditugaskan' }}</dd>
                @if($preparation->mitra?->mitra_name)
                    <dd class="break-words text-xs text-slate-500 dark:text-slate-400">{{ $preparation->mitra->mitra_name }}</dd>
                @endif
            </div>
        </dl>
        @if($preparation->lop->project?->kml_file)
            @if($editor)
                <a class="mt-4 inline-block text-sm font-semibold text-blue-700 dark:text-blue-400" href="{{ asset('storage/'.$preparation->lop->project->kml_file) }}">Unduh KML</a>
            @else
                <a class="mt-4 inline-block text-sm font-semibold text-blue-700 dark:text-blue-400" href="{{ route('pt3.preparation.view-kml', $lopId) }}">View KML</a>
            @endif
        @endif
        @if($preparation->review_note)
            <p class="mt-4 whitespace-pre-line border-t border-slate-200 pt-3 text-sm dark:border-slate-700"><strong>Catatan verifikasi</strong><br>{{ $preparation->review_note }}</p>
        @endif
    </section>

    <x-lop-sla-summary :sla="$goDeploySla" title="SLA Go Deploy · 35 hari" start-label="BOQ cocok dengan ID IHLD" end-label="GoLive" />

    <section class="{{ $card }} space-y-3">
        <h2 class="font-bold">Berkas Pendukung</h2>
        <ul class="grid gap-2 text-sm sm:grid-cols-3">
            @foreach($labels as $category => $label)
                <li class="rounded-lg bg-slate-50 p-3 dark:bg-slate-800">{{ $label }} · {{ $categories->contains($category) ? 'Tersedia' : 'Belum ada' }}</li>
            @endforeach
        </ul>

        @if($editable && $boqReady)
            <form action="{{ route('pt3.preparation.upload', $lopId) }}" method="post" enctype="multipart/form-data" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                @csrf
                <label class="text-sm font-semibold">Kategori
                    <select name="category" required class="mt-1 {{ $field }}">
                        @foreach($labels as $category => $label)
                            <option value="{{ $category }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm font-semibold">Berkas
                    <input type="file" name="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" required class="mt-1 block max-w-full text-sm">
                </label>
                <button class="{{ $button }}">Upload</button>
            </form>
            @if($preparation->review_status === 'returned')
                <form action="{{ route('pt3.preparation.submit', $lopId) }}" method="post">
                    @csrf
                    <button class="{{ $button }}">Ajukan Ulang</button>
                </form>
            @endif
        @elseif($editable)
            <p class="text-sm text-slate-500 dark:text-slate-400">Hubungkan BOQ Plan dan package terlebih dahulu.</p>
        @endif

        @if($documents->isNotEmpty())
            <ul class="divide-y divide-slate-200 text-sm dark:divide-slate-700">
                @foreach($documents as $document)
                    <li class="flex flex-wrap justify-between gap-3 py-2">
                        <a class="break-all font-semibold text-blue-700 dark:text-blue-400" href="{{ route('pt3.preparation.download', [$lopId, $document->id]) }}">{{ $document->original_name }}</a>
                        <span>{{ $labels[$document->category] }} · {{ $document->created_at->format('d M Y H:i') }}</span>
                    </li>
                @endforeach
            </ul>
            <div data-modal-pagination>{{ $documents->links() }}</div>
        @endif
    </section>

    @if($ihldMetadata)
        <section class="{{ $card }}">
            <h2 class="mb-3 font-bold">Rincian IHLD</h2>
            @include('admin.preparation.ihld-metadata', ['metadata' => $ihldMetadata, 'batch' => $preparation->lop->batch, 'sto' => $preparation->lop->sto])
        </section>
    @endif

    @if(! $editor && $preparation->review_status === 'pending'
        && in_array($preparation->lop->status_progress, \App\Services\Pt3PreparationWorkflow::WAITING_DELIVERY_STAGES, true))
        <section class="{{ $card }}">
            <h2 class="mb-3 font-bold">Verifikasi Go Deploy</h2>
            @include('admin.preparation.review-decision')
        </section>
    @endif

    @if($canAssign)
        <section id="assign-mitra" class="{{ $card }}">
            <h2 class="mb-3 font-bold">Assign Mitra</h2>
            @if($preparation->review_status !== 'verified')
                <p class="mb-3 text-sm text-slate-500 dark:text-slate-400">Penugasan sekaligus menyetujui Go Deploy dan membuka upload eviden untuk Mitra.</p>
            @endif
            <form method="post" action="{{ route('pt3.preparation.assign', $lopId) }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <label class="flex-1 text-sm font-semibold">PIC Mitra
                    <select class="mt-1 {{ $field }}" name="mitra_id" required>
                        <option value="">Pilih akun Mitra</option>
                        @foreach($mitraOptions as $mitra)
                            <option value="{{ $mitra->getKey() }}">{{ $mitra->name }}{{ $mitra->mitra_name ? ' · '.$mitra->mitra_name : '' }}{{ $mitra->branch ? ' · '.$mitra->branch : '' }} · {{ $mitra->active_projects_count }} proyek aktif</option>
                        @endforeach
                    </select>
                </label>
                <button class="{{ $button }}" @disabled($mitraOptions->isEmpty())>Assign Mitra</button>
            </form>
        </section>
    @elseif($canChangeMitra && ! request()->boolean('modal'))
        <section class="{{ $card }}">
            <h2 class="mb-3 font-bold">Penugasan Mitra</h2>
            <div x-data class="flex flex-wrap gap-3">
                <button type="button" class="{{ $button }}" @click="$dispatch('preparation-action', {
                    url: @js(route('pt3.preparation.action-form', [$lopId, 'reassign'])), title: 'Reassign Mitra'
                })">Reassign Mitra</button>
            </div>
            @include('admin.preparation.action-modal')
        </section>
    @endif

    @if($history->isNotEmpty())
        <section class="{{ $card }}">
            <h2 class="mb-3 font-bold">Riwayat Verifikasi</h2>
            <ol class="space-y-2 text-sm">
                @foreach($history as $event)
                    <li><strong>{{ $event->title }}</strong> · {{ $event->created_at->format('d M Y H:i') }}
                        @if($event->description)<p>{{ $event->description }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif
</div>
@endfragment
@endsection
