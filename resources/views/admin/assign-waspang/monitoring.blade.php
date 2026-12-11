@extends('layouts.admin')

@section('content')
@php
    $field = 'mt-1 h-10 w-full rounded-lg border-slate-300 bg-white px-3 text-sm dark:border-slate-700 dark:bg-slate-950 dark:text-slate-100';
    $statusLabels = ['go_deploy' => 'Verifikasi Go Deploy', 'fi_ogp_golive' => 'FI-OGP GoLive', 'golive' => 'GoLive'];
@endphp
<div class="mx-auto max-w-screen-2xl space-y-5">
    <header>
        <h1 class="text-2xl font-bold tracking-tight text-slate-950 dark:text-white">Monitoring Assign</h1>
        <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">Pantau LOP yang sudah ditugaskan ke Mitra.</p>
    </header>

    <form method="get" action="{{ route('monitoring-assign.index') }}"
          class="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <label class="w-full text-xs font-semibold text-slate-700 sm:w-72 dark:text-slate-300">
            Cari LOP atau Mitra
            <input name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="ID IHLD, LOP, atau perusahaan Mitra" class="{{ $field }}">
        </label>
        <label class="min-w-36 flex-1 text-xs font-semibold text-slate-700 sm:flex-none dark:text-slate-300">
            Kategori
            <select name="category" class="{{ $field }}">
                <option value="">Semua Kategori</option>
                @foreach($categories as $category)
                    <option value="{{ $category }}" @selected(($filters['category'] ?? '') === $category)>{{ $category }}</option>
                @endforeach
            </select>
        </label>
        <label class="min-w-36 flex-1 text-xs font-semibold text-slate-700 sm:flex-none dark:text-slate-300">
            Branch
            <select name="branch" class="{{ $field }}">
                <option value="">Semua Branch</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch }}" @selected(($filters['branch'] ?? '') === $branch)>{{ $branch }}</option>
                @endforeach
            </select>
        </label>
        <button class="h-10 rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
        @if(array_filter($filters))
            <a href="{{ route('monitoring-assign.index') }}" class="inline-flex h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold dark:border-slate-700">Reset</a>
        @endif
    </form>

    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <h2 class="border-b border-slate-200 px-4 py-3 text-sm font-semibold text-slate-800 dark:border-slate-800 dark:text-slate-100">
            {{ number_format($items->total()) }} LOP Ditugaskan
        </h2>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    <tr>
                        <th scope="col" class="px-4 py-3">LOP / ID IHLD</th>
                        <th scope="col" class="px-4 py-3">Kategori / Branch</th>
                        <th scope="col" class="px-4 py-3">Tahapan</th>
                        <th scope="col" class="px-4 py-3">Mitra</th>
                        <th scope="col" class="whitespace-nowrap px-4 py-3">Nomor HP Mitra</th>
                        <th scope="col" class="px-4 py-3">Penugasan</th>
                        <th scope="col" class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-slate-700 dark:divide-slate-800 dark:text-slate-200">
                    @forelse($items as $item)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/60">
                            <td class="min-w-52 px-4 py-3">
                                <p class="font-semibold">{{ $item->lop_name ?: $item->project_name }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $item->id_ihld ?: '—' }}</p>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $item->category }}<p class="text-xs text-slate-500 dark:text-slate-400">{{ $item->branch ?: '—' }}</p></td>
                            <td class="min-w-36 px-4 py-3">{{ $statusLabels[$item->status_progress ?? ''] ?? (\Illuminate\Support\Str::headline($item->status_progress ?? '') ?: '—') }}</td>
                            <td class="min-w-36 px-4 py-3">
                                <p class="font-medium">{{ $item->mitra_name }}</p>
                                @if($item->mitra_company)
                                    <p class="break-words text-xs text-slate-500 dark:text-slate-400">{{ $item->mitra_company }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $item->phone_number ?: '—' }}</td>
                            <td class="min-w-36 px-4 py-3">
                                {{ $item->assigned_by ?: '—' }}
                                @if($item->assigned_at)
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ \Illuminate\Support\Carbon::parse($item->assigned_at)->timezone('Asia/Jakarta')->format('d M Y, H:i') }} WIB</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if($item->id_ihld)
                                    <a class="font-semibold text-blue-700 hover:underline dark:text-blue-300"
                                       href="{{ route('admin.data-ihld.show', [match ($item->category) { 'PT 3' => 'pt3', 'PT 2' => 'pt2', default => 'pt2_untsel' }, $item->lop_id]) }}">Detail LOP</a>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada LOP ditugaskan yang cocok dengan filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
            <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-800">{{ $items->links() }}</div>
        @endif
    </section>
</div>
@endsection
