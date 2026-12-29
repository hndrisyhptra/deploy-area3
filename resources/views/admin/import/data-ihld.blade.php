@extends('layouts.admin')

@section('content')
@php
    $canDelete = in_array(auth()->user()->role, \App\Services\MasterDataDeletion::ROLES, true);
    $card = 'rounded-lg border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $field = 'w-full rounded-lg border-slate-300 bg-white px-3 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-950 dark:text-white';
    $button = 'inline-flex items-center justify-center gap-2 rounded-lg bg-blue-700 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-800';
    $selectedRegion = $filters['region'] ?? '';
    $branches = $selectedRegion ? $regions[$selectedRegion] : collect($regions)->flatten()->sort();
    $kpis = [
        ['Total ID IHLD', 'total', 'text-slate-900 dark:text-white', 'Jumlah LOP sesuai filter'],
        ['BOQ Siap', 'boq_ready', 'text-indigo-700 dark:text-indigo-300', $category === 'pt3' ? 'Package dan volume BOQ Plan positif' : 'LOP dengan BOQ Plan'],
        ['LOP Aktif', 'active_count', 'text-emerald-700 dark:text-emerald-300', 'LOP di luar status GoLive dan Drop'],
        ['LOP Drop', 'drop_count', 'text-red-700 dark:text-red-300', 'LOP dengan status drop'],
    ];
@endphp

<div class="min-h-screen bg-slate-50 p-4 text-slate-900 dark:bg-slate-950 dark:text-slate-100 md:p-6 -m-4 md:-m-6">
    <div class="mx-auto max-w-7xl space-y-6">
        @include('admin.import.partials.delete-feedback')
        <section class="{{ $card }} p-6">
            <div class="flex flex-wrap items-center justify-between gap-5">
                <h1 class="text-2xl font-black md:text-3xl">Data ID IHLD</h1>
                @if($canImport)
                    <a href="{{ route('admin.import.pid', ['project_type' => $category === 'pt3' ? 'internal' : $category]) }}" class="{{ $button }}">Bulk Import Project</a>
                @endif
            </div>

            <nav aria-label="Kategori project" class="mt-6 inline-flex flex-wrap gap-1 rounded-lg bg-slate-100 p-1 dark:bg-slate-800">
                @foreach($categories as $value => $label)
                    <a href="{{ route('admin.data-ihld', ['category' => $value]) }}" @if($category === $value) aria-current="page" @endif
                       @class([
                           'rounded-lg px-5 py-2.5 text-sm font-bold transition',
                           'bg-white text-blue-700 shadow-sm dark:bg-slate-950 dark:text-blue-300' => $category === $value,
                           'text-slate-600 hover:text-blue-700 dark:text-slate-300 dark:hover:text-blue-300' => $category !== $value,
                       ])>{{ $label }}</a>
                @endforeach
            </nav>

            <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach($kpis as [$label, $key, $color, $description])
                    <div class="{{ $card }} p-5">
                        <p class="text-xs font-bold uppercase {{ $color }}">{{ $label }}</p>
                        <p class="mt-2 text-3xl font-black tabular-nums {{ $color }}">{{ number_format($stats[$key], 0, ',', '.') }}</p>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $description }}</p>
                    </div>
                @endforeach
            </div>
        </section>

        <form method="get" action="{{ route('admin.data-ihld') }}" class="{{ $card }} space-y-5 p-6">
            <input type="hidden" name="category" value="{{ $category }}">
            <label class="block">
                <span class="mb-2 block text-xs font-black uppercase text-slate-500 dark:text-slate-400">Pencarian</span>
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="150"
                       placeholder="Cari ID IHLD, nama proyek, nama LOP, Branch, atau STO" class="{{ $field }} h-12">
            </label>

            <div class="grid gap-4 sm:grid-cols-2 {{ $category === 'pt3' ? 'xl:grid-cols-6' : 'xl:grid-cols-4' }}">
                <label>
                    <span class="mb-2 block text-xs font-black uppercase text-slate-500 dark:text-slate-400">Region</span>
                    <select name="region" class="{{ $field }} h-11" onchange="this.form.elements.branch.value = ''; this.form.submit()">
                        <option value="">Semua Region</option>
                        @foreach(array_keys($regions) as $region)
                            <option value="{{ $region }}" @selected($selectedRegion === $region)>{{ $region }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    <span class="mb-2 block text-xs font-black uppercase text-slate-500 dark:text-slate-400">Branch</span>
                    <select name="branch" class="{{ $field }} h-11" onchange="this.form.submit()">
                        <option value="">Semua Branch</option>
                        @foreach($branches as $branch)
                            <option value="{{ $branch }}" @selected(($filters['branch'] ?? '') === $branch)>{{ $branch }}</option>
                        @endforeach
                    </select>
                </label>
                @if($category === 'pt3')
                    <label>
                        <span class="mb-2 block text-xs font-black uppercase text-slate-500 dark:text-slate-400">Program</span>
                        <select name="program" class="{{ $field }} h-11" onchange="this.form.submit()">
                            <option value="">Semua Program</option>
                            @foreach($programs as $program)
                                <option value="{{ $program }}" @selected(($filters['program'] ?? '') === $program)>{{ $program }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        <span class="mb-2 block text-xs font-black uppercase text-slate-500 dark:text-slate-400">Verifikasi PT3</span>
                        <select name="review_status" class="{{ $field }} h-11" onchange="this.form.submit()">
                            <option value="">Semua Status</option>
                            @foreach($reviewStatuses as $code => $label)
                                <option value="{{ $code }}" @selected(($filters['review_status'] ?? '') === $code)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <label>
                    <span class="mb-2 block text-xs font-black uppercase text-slate-500 dark:text-slate-400">Status Progress</span>
                    <select name="status_progress" class="{{ $field }} h-11" onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        @foreach($statusOptions as $code => $label)
                            <option value="{{ $code }}" @selected(($filters['status_progress'] ?? '') === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    <span class="mb-2 block text-xs font-black uppercase text-slate-500 dark:text-slate-400">Per Halaman</span>
                    <select name="per_page" class="{{ $field }} h-11" onchange="this.form.submit()">
                        @foreach([10, 20, 50] as $size)
                            <option value="{{ $size }}" @selected($lops->perPage() === $size)>{{ $size }} data</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3">
                @if(array_filter(\Illuminate\Support\Arr::except($filters, ['category'])))
                    <a href="{{ route('admin.data-ihld', ['category' => $category]) }}" class="rounded-lg bg-slate-100 px-5 py-2.5 text-sm font-bold dark:bg-slate-800">Reset</a>
                @endif
                @if($canExport)
                    <a href="{{ route('admin.data-ihld.export', ['category' => $category] + $filters) }}"
                       class="rounded-lg border border-slate-200 px-5 py-2.5 text-sm font-bold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800">Download Excel</a>
                @endif
                <button class="{{ $button }}">Cari</button>
            </div>
        </form>

        <section class="{{ $card }} overflow-hidden">
            <header class="border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-sm font-black">Daftar ID IHLD {{ $categories[$category] }}</h2>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-bold uppercase text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                        <tr>
                            <th scope="col" class="px-4 py-3">ID IHLD</th>
                            <th scope="col" class="px-4 py-3">Nama Proyek / LOP</th>
                            <th scope="col" class="px-4 py-3">Branch / STO</th>
                            <th scope="col" class="px-4 py-3">Batch Program</th>
                            <th scope="col" class="px-4 py-3">Status Order</th>
                            <th scope="col" class="px-4 py-3">Status Progress</th>
                            <th scope="col" class="px-4 py-3">BOQ Plan</th>
                            <th scope="col" class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @forelse($lops as $lop)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                                <td class="whitespace-nowrap px-4 py-3 font-bold">{{ $lop->id_ihld }}</td>
                                <td class="min-w-56 px-4 py-3">
                                    <p class="font-semibold">{{ $lop->project_name ?: $lop->lop_name }}</p>
                                    @if($lop->project_name && $lop->lop_name && $lop->project_name !== $lop->lop_name)
                                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $lop->lop_name }}</p>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">
                                    <p>{{ $lop->branch ?: '—' }}</p>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ $lop->sto ?: '—' }}</p>
                                </td>
                                <td class="px-4 py-3">{{ $lop->batch ?: '—' }}</td>
                                <td class="px-4 py-3">{{ $lop->status_order ?: '—' }}</td>
                                <td class="px-4 py-3">{{ \App\Services\IhldData::statusLabel($lop->status_progress, $statusOptions) }}</td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $lop->has_boq ? 'Siap' : 'Belum siap' }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-center">
                                    <a href="{{ route('admin.data-ihld.show', ['category' => $category, 'lop' => $lop->lop_id] + $filters) }}"
                                       class="inline-flex rounded-lg border border-slate-200 p-2 align-middle text-blue-700 hover:bg-blue-50 dark:border-slate-700 dark:text-blue-300 dark:hover:bg-slate-800"
                                       title="Lihat detail" aria-label="Lihat detail ID IHLD {{ $lop->id_ihld }}">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                            <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/>
                                        </svg>
                                    </a>
                                    @if($canDelete)
                                        <button type="button"
                                                @click="$dispatch('master-data-delete', @js([
                                                    'url' => route('admin.data-ihld.destroy', ['category' => $category, 'lop' => $lop->lop_id]),
                                                    'title' => 'Hapus permanen ID IHLD?',
                                                    'label' => $lop->id_ihld . ' · ' . $lop->lop_name,
                                                    'description' => 'LOP, BOQ, penugasan, eviden, dokumen, dan riwayat yang terkait dengan LOP ini akan dihapus.',
                                                ]))"
                                                class="inline-flex rounded-lg border border-red-200 p-2 align-middle text-red-700 hover:bg-red-50 focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950"
                                                title="Hapus LOP" aria-label="Hapus LOP {{ $lop->id_ihld }}">
                                            @include('admin.import.partials.trash-icon')
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada ID IHLD untuk filter ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($lops->hasPages())
                <footer class="border-t border-slate-200 p-4 dark:border-slate-800">{{ $lops->links() }}</footer>
            @endif
        </section>
    </div>
</div>
@if($canDelete)
    @include('admin.import.partials.delete-confirmation')
@endif
@endsection
