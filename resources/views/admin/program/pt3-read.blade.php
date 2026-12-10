@extends('layouts.admin')

@section('content')
@php
    $reviewLabels = \App\Models\Pt3Preparation::STATUSES;
    $field = 'w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $button = 'inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700';
@endphp
<div class="mx-auto max-w-screen-2xl space-y-5 text-slate-900 dark:text-slate-100">
    <h1 class="text-2xl font-black">Project PT 3</h1>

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
                            {{ $lop->has_boq_plan && $lop->package_id ? 'BOQ siap' : 'BOQ belum siap' }}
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
                            @if($preparation)
                                <a class="whitespace-nowrap font-semibold text-blue-700 dark:text-blue-400" href="{{ route('pt3.preparation.show', $lop->id_lop) }}">Detail LOP</a>
                                <details class="min-w-36">
                                    <summary class="cursor-pointer whitespace-nowrap text-xs font-semibold">Upload KML</summary>
                                    <form action="{{ route('pt3.preparation.kml', $lop->id_lop) }}" method="post" enctype="multipart/form-data" class="my-3 space-y-2">
                                        @csrf
                                        <input type="file" name="kml_file" aria-label="Pilih KML untuk {{ $lop->lop_name }}" accept=".kml,.xml" required class="block w-44 text-xs">
                                        <button class="{{ $button }}">Upload</button>
                                    </form>
                                </details>
                            @else
                                <a class="whitespace-nowrap font-semibold text-blue-700 dark:text-blue-400" href="{{ route('program.pt3', ['lop_id' => $lop->id_lop]) }}#detail-pt3">Detail LOP</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada LOP pada daftar ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $lops->links() }}

    @if($legacyBoq)
        <section id="detail-pt3" class="scroll-mt-4 rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
            <header class="border-b border-slate-200 p-4 dark:border-slate-700">
                <h2 class="font-semibold">BOQ Plan · {{ $selectedLop->lop_name ?: $selectedLop->project->project_name }}</h2>
                <p class="text-sm text-slate-500 dark:text-slate-400">Package {{ $selectedLop->package?->package_name ?? '—' }}</p>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs dark:bg-slate-800">
                        <tr>
                            <th scope="col" class="px-4 py-3">Designator</th>
                            <th scope="col" class="px-4 py-3">Item</th>
                            <th scope="col" class="px-4 py-3">Satuan</th>
                            <th scope="col" class="px-4 py-3">Volume Plan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        @forelse($legacyBoq as $item)
                            <tr>
                                <td class="px-4 py-3">{{ $item->designator }}</td>
                                <td class="px-4 py-3">{{ $item->item_name }}</td>
                                <td class="px-4 py-3">{{ $item->unit }}</td>
                                <td class="px-4 py-3">{{ $item->quantity_plan ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada BOQ Plan untuk LOP ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($legacyBoq->hasPages())
                <div class="p-4">{{ $legacyBoq->fragment('detail-pt3')->links() }}</div>
            @endif
        </section>
    @endif
</div>
@endsection
