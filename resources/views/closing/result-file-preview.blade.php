@extends('layouts.admin')

@section('content')
@php
    $params = [$kind, $category, $record->getKey()];
    $program = \App\Http\Controllers\ResultFileController::CATEGORIES[$category];
@endphp

<section class="mx-auto max-w-screen-xl space-y-4 text-slate-900 dark:text-slate-100">
    <header class="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
        <div>
            <a href="{{ route('result-files.index', ['kind' => $kind, 'category' => $category]) }}"
               class="text-sm font-semibold text-blue-700 hover:underline dark:text-blue-300">← Kembali ke Berkas {{ strtoupper($kind) }}</a>
            <h1 class="mt-1 text-xl font-bold">{{ $record->lop->lop_name }}</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ strtoupper($kind) }} · {{ $program }} · {{ $record->lop->id_ihld ?: '—' }}</p>
        </div>
        <a href="{{ route('result-files.file', [...$params, 'download' => 1]) }}"
           class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">Unduh Word</a>
    </header>

    <section class="space-y-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900" aria-label="Pratinjau dokumen Word">
        <p id="result-file-status" role="status" class="text-sm text-slate-600 dark:text-slate-400">Memuat pratinjau…</p>
        <div id="result-file-preview" class="max-h-[75vh] overflow-auto rounded-lg border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-950"></div>
    </section>
</section>

{{-- Library pratinjau yang digunakan pada Result File Superadmin. --}}
<script defer src="https://cdn.jsdelivr.net/npm/jszip@3.10.1/dist/jszip.min.js"></script>
<script defer src="https://cdn.jsdelivr.net/npm/docx-preview@0.3.3/dist/docx-preview.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', async () => {
        const status = document.getElementById('result-file-status');
        const container = document.getElementById('result-file-preview');

        try {
            if (!window.docx) throw new Error('Preview library unavailable');
            const response = await fetch(@js(route('result-files.file', $params)));
            if (!response.ok) throw new Error('Word file unavailable');
            await window.docx.renderAsync(await response.blob(), container);
            status.hidden = true;
        } catch {
            container.replaceChildren();
            status.textContent = 'Pratinjau gagal dimuat. Gunakan Unduh Word untuk membuka berkas.';
        }
    }, { once: true });
</script>
@endsection
