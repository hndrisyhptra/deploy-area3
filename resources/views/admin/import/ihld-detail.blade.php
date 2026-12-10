@extends('layouts.admin')

@section('content')
@php
    $card = 'rounded-lg border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900';
    $link = 'font-semibold text-blue-700 hover:underline dark:text-blue-300';
@endphp
<div class="mx-auto max-w-5xl space-y-5 text-slate-900 dark:text-slate-100">
    <header>
        <a href="{{ $backUrl }}" class="text-sm {{ $link }}">Kembali ke Data ID IHLD</a>
        <h1 class="mt-1 text-2xl font-black">{{ $item->project_name ?: $item->lop_name }}</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $categoryLabel }} · {{ $item->id_ihld }}</p>
    </header>
    <section class="{{ $card }}">
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            @foreach([
                'Nama LOP' => $item->lop_name, 'Branch' => $item->branch, 'STO' => $item->sto,
                'Batch Program' => $item->batch, 'Status Progress' => \App\Services\IhldData::statusLabel($item->status_progress, $statusOptions),
                'BOQ Plan' => $item->has_boq ? 'Siap' : 'Belum siap',
            ] as $label => $value)
                <div><dt class="font-bold">{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
            @endforeach
        </dl>
    </section>
    @if($metadata?->location)
        <section class="{{ $card }}">
            <h2 class="mb-3 font-bold">Rincian IHLD</h2>
            @include('admin.preparation.ihld-metadata', ['batch' => $item->batch, 'sto' => $item->sto])
        </section>
    @endif
    <div class="flex flex-wrap items-center gap-4 text-sm">
        @if($canOpenPreparation)
            <a href="{{ route('pt3.preparation.show', $item->lop_id) }}" class="{{ $link }}">Buka Preparation</a>
        @endif
        <a href="{{ $projectUrl }}" class="{{ $link }}">Buka Project</a>
    </div>
</div>
@endsection
