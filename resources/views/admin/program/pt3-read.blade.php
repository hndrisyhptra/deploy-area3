@extends('layouts.admin')

@section('content')
@php
    $reviewLabels = \App\Models\Pt3Preparation::STATUSES;
    $field = 'w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $button = 'inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700';
@endphp
<div class="mx-auto max-w-screen-2xl space-y-5 text-slate-900 dark:text-slate-100">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-black">Project PT 3</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.import.pid', ['project_type' => 'internal']) }}" class="{{ $button }}">
                Bulk Import Project
            </a>
            <a href="{{ route('admin.import.boq') }}"
               class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800">
                Bulk Import BOQ
            </a>
        </div>
    </div>

    @if(session('success') || session('error') || $errors->any())
        <p role="status" class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900">
            {{ session('success') ?? session('error') ?? $errors->first() }}
        </p>
    @endif

    <form method="get" action="{{ route('program.pt3') }}" class="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <label class="w-full text-xs font-bold sm:w-72">Cari Project atau LOP
            <input name="search" value="{{ $search }}" placeholder="ID IHLD, nama, branch, atau STO" class="mt-1 {{ $field }}">
        </label>
        <label class="w-full text-xs font-bold sm:w-60">Status progres
            <select name="status_progress" class="mt-1 {{ $field }}">
                <option value="">Semua status</option>
                @foreach($statusOptions as $code => $label)
                    <option value="{{ $code }}" @selected($status === $code)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="{{ $button }}">Terapkan</button>
        @if($search !== '' || $status !== '' || $lopId)
            <a href="{{ route('program.pt3') }}" class="rounded-lg px-4 py-2.5 text-sm font-semibold hover:bg-slate-100 dark:hover:bg-slate-800">Reset</a>
        @endif
    </form>

    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr>
                    <th scope="col" class="px-4 py-3">Project dan LOP</th>
                    <th scope="col" class="px-4 py-3">Branch / STO</th>
                    <th scope="col" class="px-4 py-3">Kelengkapan</th>
                    <th scope="col" class="px-4 py-3">Status progres</th>
                    <th scope="col" class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                @forelse($lops as $lop)
                    @php($preparation = $hasPreparation ? $lop->preparation : null)
                    <tr>
                        <td class="min-w-56 px-4 py-3">
                            <p class="font-semibold">{{ $lop->lop_name ?: $lop->project->project_name }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $lop->id_ihld ?: '—' }} · {{ $lop->project->program }}</p>
                            @if($lop->lop_name && $lop->lop_name !== $lop->project->project_name)
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $lop->project->project_name }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $lop->branch ?: '—' }} / {{ $lop->sto ?: '—' }}</td>
                        <td class="px-4 py-3">
                            {{ $lop->boq_plan_ready ? 'BOQ siap' : 'BOQ belum siap' }}
                            @if($preparation)
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $preparation->document_categories_count }} kategori berkas pendukung</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            {{ $statusOptions[$lop->status_progress] ?? ($lop->status_progress ?: '—') }}
                            @if($preparation && isset($reviewLabels[$preparation->review_status]))
                                <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $reviewLabels[$preparation->review_status] }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @include('admin.preparation.row-actions', [
                                'menuId' => 'pt3-actions-'.$lop->id_lop,
                                'detailModalUrl' => $preparation
                                    ? route('pt3.preparation.show', ['lop' => $lop->id_lop, 'modal' => 1])
                                    : route('program.pt3', ['lop_id' => $lop->id_lop, 'modal' => 1]),
                                'uploadKmlUrl' => $preparation ? route('pt3.preparation.kml-form', $lop->id_lop) : null,
                                'kmlActionLabel' => $lop->project->kml_file ? 'Kelola KML' : 'Upload KML',
                            ])
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada LOP pada daftar ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $lops->links() }}

    @fragment('legacy-boq-detail')
    @if($legacyBoq)
        <section id="detail-pt3" class="scroll-mt-4 rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
            <header class="border-b border-slate-200 p-4 dark:border-slate-700">
                <h2 class="font-semibold">BOQ Plan · {{ $selectedLop->lop_name ?: $selectedLop->project->project_name }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">Package {{ $selectedLop->package?->package_name ?? '—' }}</p>
            </header>
            @include('admin.program.partials.lop-boq-plan', ['items' => $legacyBoq->fragment('detail-pt3')])
        </section>
    @endif
    @endfragment
</div>

@include('admin.preparation.action-modal', ['wide' => true])
@endsection
