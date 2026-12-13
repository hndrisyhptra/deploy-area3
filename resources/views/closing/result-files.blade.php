@extends('layouts.admin')

@section('content')
@php
    $categories = \App\Http\Controllers\ResultFileController::CATEGORIES;
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900';
    $button = 'inline-flex items-center justify-center rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800';
@endphp

<section class="mx-auto max-w-screen-xl space-y-4 text-slate-900 dark:text-slate-100">
    <header class="{{ $card }} px-4 py-4 sm:px-5">
        <h1 class="text-xl font-bold">Berkas {{ strtoupper($kind) }}</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $locationLabel }}</p>
    </header>

    <div class="{{ $card }} space-y-4 p-4">
        <nav aria-label="Kategori Project" class="flex flex-wrap gap-2">
            @foreach($categories as $key => $label)
                <a href="{{ route('result-files.index', ['kind' => $kind, 'category' => $key, 'search' => $search ?: null]) }}"
                   @if($key === $category) aria-current="page" @endif
                   @class([
                       'rounded-lg px-3 py-2 text-sm font-semibold',
                       'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => $key === $category,
                       'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => $key !== $category,
                   ])>{{ $label }}</a>
            @endforeach
        </nav>

        <form method="GET" action="{{ route('result-files.index', $kind) }}" class="flex flex-wrap items-center gap-2">
            <input type="hidden" name="category" value="{{ $category }}">
            <input type="search" name="search" value="{{ $search }}" maxlength="100"
                   aria-label="Cari nama LOP atau ID IHLD" placeholder="Cari nama LOP atau ID IHLD"
                   class="min-w-0 flex-1 rounded-lg border-slate-300 bg-white text-sm dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 sm:max-w-sm">
            <button type="submit" class="{{ $button }}">Cari</button>
        </form>
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <table class="w-full min-w-[38rem] text-left text-sm">
            <thead class="bg-slate-50 text-xs font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-200">
                <tr>
                    <th scope="col" class="px-4 py-3">Nama LOP</th>
                    <th scope="col" class="px-4 py-3">ID IHLD</th>
                    <th scope="col" class="px-4 py-3">Branch</th>
                    <th scope="col" class="px-4 py-3">Waktu Generate</th>
                    <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                @forelse($records as $record)
                    @php
                        $lop = $record->lop;
                        $params = [$kind, $category, $record->getKey()];
                    @endphp
                    <tr>
                        <th scope="row" class="px-4 py-3 font-semibold">{{ $lop->lop_name }}</th>
                        <td class="px-4 py-3">{{ $lop->id_ihld ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $lop->branch ?: ($category === 'pt3' ? '—' : ($lop->project?->branch ?: '—')) }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $record->generated_at?->format('d M Y H:i') ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                <a class="{{ $button }}" href="{{ route('result-files.show', $params) }}">Preview</a>
                                <a class="inline-flex whitespace-nowrap rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700"
                                   href="{{ route('result-files.file', [...$params, 'download' => 1]) }}">Unduh Word</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada berkas yang sesuai.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $records->links() }}
</section>
@endsection
