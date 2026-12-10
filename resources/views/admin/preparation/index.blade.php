@extends('layouts.admin')

@section('content')
@php
    $labels = \App\Models\Pt3Preparation::STATUSES;
    $title = $reviewer ? 'Inbox Waspang TIF' : 'Project PT 3';
    $field = 'w-full rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $button = 'inline-flex items-center justify-center rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700';
@endphp
<div class="mx-auto max-w-screen-2xl space-y-5 text-slate-900 dark:text-slate-100">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black">{{ $title }}</h1>
            @if($reviewer)
                <p class="text-sm text-slate-500 dark:text-slate-400">Area {{ auth()->user()->area_id ?: '—' }} · {{ auth()->user()->region ?: '—' }} · {{ auth()->user()->branch ?: '—' }}</p>
            @endif
        </div>
    </header>

    @if($reviewer)
        @include('admin.preparation.inbox-tabs', ['category' => 'internal'])
    @endif

    @if(session('success') || session('error') || $errors->any())
        <div role="status" class="rounded-lg border border-slate-200 bg-white p-4 text-sm dark:border-slate-700 dark:bg-slate-900">
            {{ session('success') ?? session('error') ?? $errors->first() }}
        </div>
    @endif

    <form method="get" class="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <label class="w-full text-xs font-bold sm:w-72">Cari ID IHLD atau Nama Proyek
            <input name="search" value="{{ $search }}" class="mt-1 {{ $field }}">
        </label>
        <label class="w-full text-xs font-bold sm:w-60">Status
            <select name="status" class="mt-1 {{ $field }}">
                <option value="">Semua status</option>
                @foreach($statuses as $option)
                    <option value="{{ $option }}" @selected($status === $option)>{{ $labels[$option] }}</option>
                @endforeach
            </select>
        </label>
        <button class="{{ $button }}">Terapkan</button>
    </form>

    <div class="overflow-x-auto rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr>
                    <th class="px-4 py-3">iHLD LoP ID</th>
                    <th class="px-4 py-3">Nama Proyek</th>
                    <th class="px-4 py-3">Telkomsel Branch</th>
                    <th class="px-4 py-3">Status Order</th>
                    <th class="px-4 py-3">Kelengkapan</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                @forelse($preparations as $preparation)
                    <tr>
                        <td class="whitespace-nowrap px-4 py-3 font-semibold">{{ $preparation->ihld_key }}</td>
                        <td class="px-4 py-3">{{ $preparation->lop->lop_name }}</td>
                        <td class="px-4 py-3">{{ $preparation->district }}</td>
                        <td class="px-4 py-3">{{ $metadataAvailable ? ($preparation->ihldMetadata?->status_order ?? '—') : '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3">
                            {{ $preparation->lop->has_boq_plan && $preparation->lop->package_id ? 'BOQ siap' : 'BOQ belum siap' }}
                            <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $preparation->document_categories_count }}/3 kategori berkas DRM</span>
                        </td>
                        <td class="px-4 py-3">
                            {{ $labels[$preparation->review_status] }}
                            @if($reviewer && $preparation->mitra)
                                <span class="block text-xs text-slate-500 dark:text-slate-400">Mitra · {{ $preparation->mitra->name }}</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if($osp)
                                <details class="min-w-36">
                                    <summary class="cursor-pointer font-semibold">Aksi LOP</summary>
                                    <form action="{{ route('pt3.preparation.kml', $preparation->lop_id) }}" method="post" enctype="multipart/form-data" class="my-3 space-y-2">
                                        @csrf
                                        <input type="file" name="kml_file" aria-label="Pilih KML" accept=".kml,.xml" required class="block w-44 text-xs">
                                        <button class="{{ $button }}">Upload KML</button>
                                    </form>
                                </details>
                            @endif
                            @if($reviewer && $preparation->canAssignMitra())
                                <a class="block font-semibold text-blue-700 dark:text-blue-400" href="{{ route('pt3.preparation.show', $preparation->lop_id) }}#assign-mitra">Assign Mitra</a>
                            @endif
                            <a class="font-semibold text-blue-700 dark:text-blue-400" href="{{ route('pt3.preparation.show', $preparation->lop_id) }}">Detail LOP</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada LOP pada daftar ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $preparations->links() }}
</div>
@endsection
