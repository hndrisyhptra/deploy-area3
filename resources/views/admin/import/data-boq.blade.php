@extends('layouts.admin')

@section('content')
@php
    $canDelete = in_array(auth()->user()->role, \App\Services\MasterDataDeletion::ROLES, true);
    $reopenLopId = (int) session('reopen_lop', 0);
@endphp
<style>
    .master-data-tooltip { position: relative; }
    .master-data-tooltip::after {
        content: attr(data-tooltip);
        position: absolute;
        left: 50%;
        bottom: calc(100% + 8px);
        transform: translateX(-50%) translateY(4px);
        z-index: 70;
        padding: 6px 9px;
        border-radius: 0.5rem;
        background: #0f172a;
        color: #fff;
        font-size: 11px;
        font-weight: 700;
        line-height: 1;
        white-space: nowrap;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 150ms ease, transform 150ms ease;
    }
    .master-data-tooltip:hover::after,
    .master-data-tooltip:focus-visible::after {
        opacity: 1;
        visibility: visible;
        transform: translateX(-50%) translateY(0);
    }
    .dark .master-data-tooltip::after { background: #f8fafc; color: #0f172a; }
</style>

<div
    x-data="boqDetailModal()"
    class="min-h-screen bg-slate-50 dark:bg-slate-950 -m-4 md:-m-6 p-4 md:p-6"
>
    <div class="max-w-7xl mx-auto space-y-6">
        @include('admin.import.partials.delete-feedback')
        @if(session('boq_item_error') || session('boq_item_success'))
            <p role="status" class="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm dark:border-slate-700 dark:bg-slate-900">
                {{ session('boq_item_error') ?? session('boq_item_success') }}
            </p>
        @endif

        {{-- HEADER --}}
        <div class="rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-6 shadow-sm">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5">
                <div>
                    <p class="text-xs font-black text-blue-700 uppercase tracking-widest">BOQ Monitoring</p>
                    <h1 class="text-2xl md:text-3xl font-black text-slate-900 dark:text-white mt-1">Data BOQ</h1>
                    <p class="text-sm text-slate-500 mt-2 max-w-2xl">
                        Monitoring nilai BOQ per LOP berdasarkan harga package terbaru dari designator package price.
                    </p>
                </div>

                <a href="{{ route('admin.import.boq') }}"
                   class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-lg bg-blue-700 text-white text-sm font-black hover:bg-blue-800 shadow-lg shadow-blue-700/20">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 13v8"/>
                        <path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/>
                        <path d="m8 17 4-4 4 4"/>
                    </svg>
                    <span>Bulk Import BOQ</span>
                </a>
            </div>

            {{-- SUMMARY --}}
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4 mt-6">
                <div class="rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-5 shadow-sm">
                    <p class="text-xs text-slate-500 font-bold uppercase">LOP Dengan BOQ</p>
                    <p class="text-3xl font-black text-slate-900 dark:text-white mt-2">{{ number_format($totalLopBoq ?? 0) }}</p>
                    <p class="text-xs text-slate-500 mt-1">LOP memiliki item BOQ</p>
                </div>

                <div class="rounded-lg bg-white dark:bg-slate-900 border border-indigo-200 dark:border-indigo-900 p-5 shadow-sm">
                    <p class="text-xs text-indigo-700 font-bold uppercase">Total Nilai BOQ</p>
                    <p class="text-xl md:text-2xl font-black text-indigo-700 mt-2">Rp {{ number_format($totalBoqValue ?? 0, 0, ',', '.') }}</p>
                    <p class="text-xs text-slate-500 mt-1">Total jasa + material</p>
                </div>

                <div class="rounded-lg bg-white dark:bg-slate-900 border border-amber-200 dark:border-amber-900 p-5 shadow-sm">
                    <p class="text-xs text-amber-700 font-bold uppercase">Total Jasa</p>
                    <p class="text-xl md:text-2xl font-black text-amber-700 mt-2">Rp {{ number_format($totalJasaValue ?? 0, 0, ',', '.') }}</p>
                    <p class="text-xs text-slate-500 mt-1">Designator type jasa</p>
                </div>

                <div class="rounded-lg bg-white dark:bg-slate-900 border border-emerald-200 dark:border-emerald-900 p-5 shadow-sm">
                    <p class="text-xs text-emerald-700 font-bold uppercase">Total Material</p>
                    <p class="text-xl md:text-2xl font-black text-emerald-700 mt-2">Rp {{ number_format($totalMaterialValue ?? 0, 0, ',', '.') }}</p>
                    <p class="text-xs text-slate-500 mt-1">Designator type material</p>
                </div>
            </div>
        </div>

        {{-- FILTER --}}
        <div class="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 p-6 shadow-sm">
            <form method="GET" action="{{ route('admin.data-boq') }}" id="boqFilterForm">
                <div class="mb-5">
                    <label class="block text-xs font-black text-slate-500 uppercase mb-2">Search</label>
                    <input type="text"
                           name="search"
                           value="{{ $search ?? '' }}"
                           placeholder="Cari PID SAP, Nama LOP, ID IHLD, STO, Branch, Mitra..."
                           class="w-full h-12 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 dark:text-white text-sm px-4">
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-6 gap-4">
                    <div>
                        <label class="block text-xs font-black text-slate-500 uppercase mb-2">Region</label>
                        <select name="region" id="regionSelect" onchange="updateBranchDropdown(); this.form.submit()"
                                class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm">
                            <option value="">Semua Region</option>
                            @foreach($regions ?? [] as $region => $branches)
                                <option value="{{ $region }}" @selected(request('region') === $region)>{{ $region }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-500 uppercase mb-2">Branch</label>
                        <select name="branch" id="branchSelect" onchange="this.form.submit()"
                                class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm">
                            <option value="">Semua Branch</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-500 uppercase mb-2">Program</label>
                        <select name="program" onchange="this.form.submit()"
                                class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm">
                            <option value="">Semua Program</option>
                            @foreach($programs ?? [] as $program)
                                <option value="{{ $program }}" @selected(request('program') === $program)>{{ $program }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-500 uppercase mb-2">Status Progress</label>
                        <select name="status_progress" onchange="this.form.submit()"
                                class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm">
                            <option value="">Semua Status</option>
                            @foreach($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected(request('status_progress') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-500 uppercase mb-2">Package</label>
                        <select name="package" onchange="this.form.submit()"
                                class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm">
                            <option value="">Semua Package</option>
                            @foreach($packages ?? [] as $pkg)
                                <option value="{{ $pkg->id_package }}"
                                    @selected((string) ($package ?? '') === (string) $pkg->id_package)>
                                    {{ $pkg->package_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-slate-500 uppercase mb-2">Per Page</label>
                        <select name="per_page" onchange="this.form.submit()"
                                class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 text-sm">
                            @foreach([10,20,50] as $size)
                                <option value="{{ $size }}" @selected((int) request('per_page', 10) === $size)>{{ $size }} data</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="mt-5 flex flex-col sm:flex-row sm:justify-end gap-3">
                    @if(request('search') || request('region') || request('branch') || request('program') || request('status_progress') || request('package'))
                        <a href="{{ route('admin.data-boq') }}"
                           class="h-11 px-5 rounded-lg bg-slate-100 text-slate-700 text-sm font-bold inline-flex items-center justify-center">
                            Reset
                        </a>
                    @endif
                    <a href="{{ route('admin.data-boq.export', request()->query()) }}"
                       class="h-11 px-5 rounded-lg bg-emerald-600 text-white text-sm font-black hover:bg-emerald-700 inline-flex items-center justify-center gap-2">
                        <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="7 10 12 15 17 10"/>
                            <line x1="12" y1="15" x2="12" y2="3"/>
                        </svg>
                        Download Excel
                    </a>
                    <button type="submit" class="h-11 px-7 rounded-lg bg-blue-600 text-white text-sm font-black hover:bg-blue-700">Cari</button>
                </div>
            </form>
        </div>

        {{-- TABLE --}}
        <div class="bg-white dark:bg-slate-900 rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden shadow-sm">
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white">List BOQ per LOP</h2>
                    <p class="text-xs text-slate-500 mt-1">Nilai dihitung ulang dari harga package terbaru × quantity plan.</p>
                </div>

                <span class="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-xs font-black">
                    {{ number_format($lops->total()) }} data
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 dark:bg-slate-800">
                        <tr>
                            <th class="px-5 py-4 text-left text-xs font-black text-slate-500 uppercase">Nama LOP</th>
                            <th class="px-5 py-4 text-center text-xs font-black text-slate-500 uppercase">ID IHLD</th>
                            <th class="px-5 py-4 text-left text-xs font-black text-slate-500 uppercase">Package</th>
                            <th class="px-5 py-4 text-right text-xs font-black text-slate-500 uppercase">Total Jasa</th>
                            <th class="px-5 py-4 text-right text-xs font-black text-slate-500 uppercase">Total Material</th>
                            <th class="px-5 py-4 text-center text-xs font-black text-slate-500 uppercase">Aksi</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @forelse($lops as $lop)
                            @php
                                $items = $boqItemsByLop->get($lop->id_lop, collect());

                                $materialCount = $items
                                    ->filter(fn ($item) => strtolower($item->type ?? '') === 'material')
                                    ->count();

                                $jasaCount = $items
                                    ->filter(fn ($item) => strtolower($item->type ?? '') === 'jasa')
                                    ->count();

                                $totalJasa = (float) ($lop->total_jasa ?? 0);
                                $totalMaterial = (float) ($lop->total_material ?? 0);
                                $totalPlan = $totalJasa + $totalMaterial;

                                $modalItems = $items->map(function ($item) {
                                    return [
                                        'id_boq' => $item->id_boq,
                                        'designator' => $item->designator ?? '-',
                                        'type' => ucfirst(strtolower($item->type ?? '-')),
                                        'item_name' => $item->item_name ?? '-',
                                        'unit' => $item->unit ?? '-',
                                        'quantity_plan' => (float) ($item->quantity_plan ?? 0),
                                        'quantity_actual' => (float) ($item->quantity_actual ?? 0),
                                        'unit_price' => 'Rp ' . number_format((float) ($item->unit_price ?? 0), 0, ',', '.'),
                                        'total_price' => 'Rp ' . number_format((float) ($item->total_price ?? 0), 0, ',', '.'),
                                    ];
                                })->values();

                                $modalPayload = [
                                    'lopId' => $lop->id_lop,
                                    'customerId' => $lop->customer_id ?? $defaultCustomerId,
                                    'lopName' => $lop->lop_name ?? '-',
                                    'idIhld' => $lop->id_ihld ?? '-',
                                    'pidSap' => $lop->project_pid_sap ?? $lop->pid_sap ?? '-',
                                    'pid' => $lop->project_pid ?? '-',
                                    'packageName' => $lop->package_name ?? '-',
                                    'branch' => $lop->branch ?? '-',
                                    'sto' => $lop->sto ?? '-',
                                    'mitra' => $lop->mitra_name ?? '-',
                                    'totalItem' => $items->count(),
                                    'materialCount' => $materialCount,
                                    'jasaCount' => $jasaCount,
                                    'totalJasa' => 'Rp ' . number_format($totalJasa, 0, ',', '.'),
                                    'totalMaterial' => 'Rp ' . number_format($totalMaterial, 0, ',', '.'),
                                    'totalPlan' => 'Rp ' . number_format($totalPlan, 0, ',', '.'),
                                    'items' => $modalItems,
                                ];
                            @endphp

                            <script>
                                window.__LOP_MODAL_DATA = window.__LOP_MODAL_DATA || {};
                                window.__LOP_MODAL_DATA[{{ (int) $lop->id_lop }}] = @json($modalPayload);
                            </script>

                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/70 transition">
                                <td class="px-5 py-4 min-w-[280px]">
                                    <p class="font-black text-slate-900 dark:text-white">{{ $lop->lop_name ?? '-' }}</p>
                                    <p class="text-xs text-slate-500 mt-1">{{ $lop->branch ?? '-' }} · {{ $lop->sto ?? '-' }}</p>
                                    <p class="text-[11px] text-slate-400 mt-1">
                                        PID SAP: {{ $lop->project_pid_sap ?? $lop->pid_sap ?? '-' }}
                                    </p>
                                </td>

                                <td class="px-5 py-4 text-center whitespace-nowrap">
                                    <span class="px-3 py-1.5 rounded-lg bg-blue-50 text-blue-700 text-xs font-black">
                                        {{ $lop->id_ihld ?? '-' }}
                                    </span>
                                </td>

                                <td class="px-5 py-4 whitespace-nowrap">
                                    <span class="px-3 py-1.5 rounded-lg bg-indigo-50 text-indigo-700 text-xs font-black">
                                        {{ $lop->package_name ?? '-' }}
                                    </span>
                                </td>

                                <td class="px-5 py-4 text-right whitespace-nowrap">
                                    <p class="font-black text-amber-700">Rp {{ number_format($totalJasa, 0, ',', '.') }}</p>
                                    <p class="text-[11px] text-slate-500 mt-1">{{ number_format($jasaCount) }} item jasa</p>
                                </td>

                                <td class="px-5 py-4 text-right whitespace-nowrap">
                                    <p class="font-black text-emerald-700">Rp {{ number_format($totalMaterial, 0, ',', '.') }}</p>
                                    <p class="text-[11px] text-slate-500 mt-1">{{ number_format($materialCount) }} item material</p>
                                </td>

                                <td class="px-5 py-4 text-center whitespace-nowrap">
                                    <button type="button"
                                            @click="open(@js($modalPayload))"
                                            class="master-data-tooltip inline-flex h-9 w-9 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-blue-700 transition hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-300"
                                            data-tooltip="Lihat detail BOQ"
                                            title="Lihat detail BOQ"
                                            aria-label="Lihat detail BOQ">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M2.06 12.35a1 1 0 0 1 0-.7C3.56 7.6 7.44 5 12 5c4.56 0 8.44 2.6 9.94 6.65a1 1 0 0 1 0 .7C20.44 16.4 16.56 19 12 19c-4.56 0-8.44-2.6-9.94-6.65Z"/>
                                            <circle cx="12" cy="12" r="3"/>
                                        </svg>
                                    </button>
                                    @if($canDelete)
                                        <button type="button"
                                                @click="$dispatch('master-data-delete', @js([
                                                    'url' => route('admin.data-boq.destroy', ['lop' => $lop->id_lop]),
                                                    'title' => 'Hapus permanen BOQ Plan?',
                                                    'label' => $modalPayload['idIhld'] . ' · ' . $lop->lop_name,
                                                    'description' => 'Seluruh BOQ Plan, eviden, penugasan, dan data pekerjaan terkait akan dihapus. LOP kembali ke Inisiasi.',
                                                ]))"
                                                class="master-data-tooltip inline-flex h-9 w-9 items-center justify-center rounded-lg border border-red-200 bg-red-50 text-red-700 transition hover:bg-red-100 focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
                                                data-tooltip="Hapus BOQ Plan" title="Hapus BOQ Plan" aria-label="Hapus BOQ Plan {{ $lop->lop_name }}">
                                            @include('admin.import.partials.trash-icon')
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-12 text-center">
                                    <p class="text-sm font-black text-slate-700 dark:text-slate-200">Belum ada data BOQ</p>
                                    <p class="text-xs text-slate-500 mt-1">Silakan import BOQ terlebih dahulu atau ubah filter pencarian.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($lops->hasPages())
                <div class="px-5 py-4 border-t border-slate-200 dark:border-slate-800">
                    {{ $lops->links() }}
                </div>
            @endif
        </div>
    </div>

    {{-- MODAL DETAIL --}}
    <div x-show="show"
         x-cloak
         x-transition.opacity
         @keydown.escape.window="if (!document.querySelector('[data-master-delete-dialog][open]')) close()"
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">

        <div @click.outside="if (!$event.target.closest('[data-master-delete-dialog]')) close()"
             class="bg-white dark:bg-slate-900 w-full max-w-6xl max-h-[90vh] overflow-hidden rounded-lg border border-slate-200 dark:border-slate-800 shadow-2xl">

            @if($reopenLopId)
                <div class="px-6 pt-4">@include('admin.import.partials.delete-feedback')</div>
                @if(session('boq_item_error') || session('boq_item_success'))
                    <p role="status" class="px-6 py-2 text-sm {{ session('boq_item_error') ? 'text-red-700 dark:text-red-300' : 'text-emerald-700 dark:text-emerald-300' }}">
                        {{ session('boq_item_error') ?? session('boq_item_success') }}
                    </p>
                @endif
            @endif
            <div class="border-b border-slate-200 bg-white px-6 py-5 text-slate-900 dark:border-slate-800 dark:bg-slate-900 dark:text-white">
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400">Detail BOQ</p>
                        <h2 class="text-lg md:text-xl font-black leading-snug break-words" x-text="selected.lopName"></h2>
                        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            <span x-text="selected.idIhld"></span> ·
                            <span x-text="selected.pidSap"></span> ·
                            <span x-text="selected.packageName"></span>
                        </p>
                    </div>

                    <button type="button"
                            @click="close()"
                            class="h-10 w-10 shrink-0 rounded-lg border border-slate-200 bg-white text-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-900 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700 dark:hover:text-white"
                            aria-label="Tutup modal detail BOQ">
                        ×
                    </button>
                </div>
            </div>

            <div class="p-5 overflow-y-auto max-h-[72vh] space-y-5">

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-xs text-slate-500 font-bold">Total Item</p>
                        <p class="text-2xl font-black text-slate-900 dark:text-white mt-1" x-text="selected.totalItem"></p>
                    </div>

                    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400">Total Jasa</p>
                        <p class="mt-1 text-lg font-black text-slate-900 dark:text-white" x-text="selected.totalJasa"></p>
                        <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400"><span x-text="selected.jasaCount"></span> item jasa</p>
                    </div>

                    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400">Total Material</p>
                        <p class="mt-1 text-lg font-black text-slate-900 dark:text-white" x-text="selected.totalMaterial"></p>
                        <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400"><span x-text="selected.materialCount"></span> item material</p>
                    </div>

                    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                        <p class="text-xs font-bold text-slate-500 dark:text-slate-400">Total BOQ</p>
                        <p class="mt-1 text-lg font-black text-slate-900 dark:text-white" x-text="selected.totalPlan"></p>
                    </div>
                </div>

                <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-sm">
                        <div>
                            <p class="text-xs text-slate-500 font-bold">ID IHLD</p>
                            <p class="font-black text-slate-900 dark:text-white mt-1" x-text="selected.idIhld"></p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500 font-bold">PID</p>
                            <p class="font-black text-slate-900 dark:text-white mt-1" x-text="selected.pid"></p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500 font-bold">Branch</p>
                            <p class="font-black text-slate-900 dark:text-white mt-1" x-text="selected.branch"></p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500 font-bold">STO</p>
                            <p class="font-black text-slate-900 dark:text-white mt-1" x-text="selected.sto"></p>
                        </div>
                        <div>
                            <p class="text-xs text-slate-500 font-bold">Mitra</p>
                            <p class="font-black text-slate-900 dark:text-white mt-1" x-text="selected.mitra"></p>
                        </div>
                    </div>
                </div>

                <div class="rounded-lg border border-slate-200 dark:border-slate-800 overflow-hidden">
                    <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800">
                        <h3 class="text-sm font-black text-slate-900 dark:text-white">Detail Designator</h3>
                        <p class="text-xs text-slate-500 mt-1">Harga unit menggunakan designator package price terbaru.</p>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-50 dark:bg-slate-800">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-black text-slate-500 uppercase">Designator</th>
                                    <th class="px-4 py-3 text-left text-xs font-black text-slate-500 uppercase">Type</th>
                                    <th class="px-4 py-3 text-left text-xs font-black text-slate-500 uppercase">Item Name</th>
                                    <th class="px-4 py-3 text-center text-xs font-black text-slate-500 uppercase">Unit</th>
                                    <th class="px-4 py-3 text-right text-xs font-black text-slate-500 uppercase">Qty Plan</th>
                                    <th class="px-4 py-3 text-right text-xs font-black text-slate-500 uppercase">Qty Actual</th>
                                    <th class="px-4 py-3 text-right text-xs font-black text-slate-500 uppercase">Harga Satuan</th>
                                    <th class="px-4 py-3 text-right text-xs font-black text-slate-500 uppercase">Total Harga</th>
                                    <th class="px-4 py-3 text-center text-xs font-black text-slate-500 uppercase">Aksi</th>
                                </tr>
                            </thead>

                            <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                                <template x-for="item in selected.items" :key="item.id_boq">
                                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/70">
                                        <td class="px-4 py-3 font-black text-slate-900 dark:text-white whitespace-nowrap" x-text="item.designator"></td>
                                        <td class="px-4 py-3 whitespace-nowrap">
                                            <span class="px-2.5 py-1 rounded-lg text-[11px] font-black"
                                                  :class="String(item.type).toLowerCase() === 'material'
                                                      ? 'bg-emerald-50 text-emerald-700'
                                                      : 'bg-amber-50 text-amber-700'"
                                                  x-text="item.type"></span>
                                        </td>
                                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300 min-w-[320px]" x-text="item.item_name"></td>
                                        <td class="px-4 py-3 text-center text-slate-600 dark:text-slate-300" x-text="item.unit"></td>
                                        <td class="px-4 py-3 text-right font-bold text-slate-900 dark:text-white" x-text="formatNumber(item.quantity_plan)"></td>
                                        <td class="px-4 py-3 text-right font-bold text-slate-900 dark:text-white" x-text="formatNumber(item.quantity_actual)"></td>
                                        <td class="px-4 py-3 text-right text-slate-700 dark:text-slate-300 whitespace-nowrap" x-text="item.unit_price"></td>
                                        <td class="px-4 py-3 text-right font-black text-slate-900 dark:text-white whitespace-nowrap" x-text="item.total_price"></td>
                                        <td class="px-4 py-3 text-center whitespace-nowrap">
                                            @if($canDelete)
                                                <button type="button"
                                                        @click="$dispatch('master-data-delete', {
                                                            url: boqDeleteUrl(selected.lopId, item.id_boq),
                                                            title: 'Hapus permanen item BOQ Plan?',
                                                            label: item.designator + ' · ' + selected.lopName,
                                                            description: 'Item, eviden, dan data Survey yang terhubung akan dihapus. Jika ini item terakhir, data pekerjaan terkait juga dihapus dan LOP kembali ke Inisiasi.',
                                                        })"
                                                        class="master-data-tooltip inline-flex h-9 w-9 items-center justify-center rounded-lg border border-red-200 bg-red-50 text-red-700 transition hover:bg-red-100 focus-visible:ring-2 focus-visible:ring-red-500 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300"
                                                        data-tooltip="Hapus designator"
                                                        title="Hapus designator"
                                                        :aria-label="'Hapus designator ' + item.designator">
                                                    @include('admin.import.partials.trash-icon')
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                </template>

                                <template x-if="selected.items.length === 0">
                                    <tr>
                                        <td colspan="9" class="px-5 py-10 text-center text-sm text-slate-500">Tidak ada detail item BOQ.</td>
                                    </tr>
                                </template>
                            </tbody>

                            <tfoot class="bg-slate-50 dark:bg-slate-800/70">
                                <tr>
                                    <td colspan="7" class="px-4 py-3 text-right text-xs font-black text-slate-500 uppercase">Total BOQ</td>
                                    <td class="px-4 py-3 text-right font-black text-slate-900 dark:text-white whitespace-nowrap" x-text="selected.totalPlan"></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                {{-- TAMBAH ITEM DESIGNATOR --}}
                <div class="overflow-hidden rounded-lg border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                    <div class="border-b border-slate-200 bg-white px-5 py-4 dark:border-slate-800 dark:bg-slate-900">
                        <h3 class="text-sm font-black text-slate-900 dark:text-white">Tambah Item Designator</h3>
                        <p class="text-xs text-slate-500 mt-1">Pilih designator dari katalog, quantity actual dimulai dari 0.</p>
                    </div>

                    <form method="POST" action="{{ route('admin.data-boq.items.store') }}" class="p-5">
                        @csrf
                        <input type="hidden" name="lop_id" :value="selected.lopId">

                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                            <div class="sm:col-span-7">
                                <label class="block text-xs font-black text-slate-500 uppercase mb-2">Designator</label>
                                <div @click.outside="designatorSearchOpen = false">
                                    <input type="text"
                                           x-model="designatorSearch"
                                           @focus="designatorSearchOpen = true"
                                           @input="designatorId = ''"
                                           autocomplete="off"
                                           placeholder="Cari designator / item pekerjaan..."
                                           class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 dark:text-white text-sm">

                                    <input type="hidden" name="designator_id" :value="designatorId">

                                    {{-- Daftar hasil dibiarkan mengikuti alur normal (bukan absolute) supaya
                                         tidak terpotong/hilang oleh overflow-y-auto pada body modal, dan tetap
                                         bisa di-scroll normal seperti bagian lain di dalam modal. --}}
                                    <div x-show="designatorSearchOpen"
                                         style="display: none;"
                                         class="mt-1 w-full max-h-56 overflow-y-auto bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg shadow-lg">
                                        <template x-for="d in filteredDesignators()" :key="d.id">
                                            <button type="button"
                                                    @click="designatorId = d.id; designatorSearch = d.label; designatorSearchOpen = false"
                                                    class="w-full border-b border-slate-50 px-3 py-2.5 text-left text-xs font-medium text-slate-700 last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:text-slate-200 dark:hover:bg-slate-800"
                                                    x-text="d.label">
                                            </button>
                                        </template>
                                        <template x-if="filteredDesignators().length === 0">
                                            <div class="px-3 py-2.5 text-xs text-slate-400">Designator tidak ditemukan</div>
                                        </template>
                                    </div>
                                </div>
                            </div>

                            <div class="sm:col-span-3">
                                <label class="block text-xs font-black text-slate-500 uppercase mb-2">Qty Plan</label>
                                <input type="number" step="1" min="0" max="2147483647" name="quantity_plan" required
                                       class="w-full h-11 px-3 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-950 dark:text-white text-sm">
                            </div>

                            <div class="sm:col-span-2">
                                <button type="submit"
                                        :disabled="!designatorId"
                                        class="h-11 w-full rounded-lg bg-slate-900 text-sm font-black text-white hover:bg-slate-800 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-white">
                                    + Tambah
                                </button>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="flex justify-end">
                    <button type="button"
                            @click="close()"
                            class="h-11 rounded-lg bg-slate-900 px-5 text-sm font-black text-white hover:bg-slate-800 dark:bg-slate-100 dark:text-slate-900 dark:hover:bg-white">
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@if($canDelete)
    @include('admin.import.partials.delete-confirmation')
@endif

@php
    $boqDeleteUrlTemplate = route('admin.data-boq.destroy', ['lop' => '__LOP__', 'item' => '__ID__']);
@endphp

<script>
    const BOQ_DELETE_URL_TEMPLATE = @json($boqDeleteUrlTemplate);
    const REOPEN_LOP_ID = @json($reopenLopId);

    // Region -> Branch cascading dropdown, disamakan persis dengan Data PID.
    const regionMapping = @json($regions ?? []);

    function updateBranchDropdown() {
        const region = document.getElementById('regionSelect').value;
        const branchSelect = document.getElementById('branchSelect');
        const current = @json((string) request('branch'));

        branchSelect.innerHTML = '<option value="">Semua Branch</option>';

        (regionMapping[region] || []).forEach(branch => {
            const option = document.createElement('option');
            option.value = branch;
            option.textContent = branch;
            option.selected = branch.toUpperCase() === current.toUpperCase();
            branchSelect.appendChild(option);
        });
    }

    document.addEventListener('DOMContentLoaded', updateBranchDropdown);

    // Katalog designator untuk fitur search "Tambah Item Designator" di bawah,
    // supaya filter bisa langsung jalan di browser tanpa request tambahan.
    const ALL_DESIGNATORS = @js($designators);

    function boqDetailModal() {
        return {
            show: false,

            // === SEARCH DESIGNATOR (Tambah Item Designator) ===
            designatorSearch: '',
            designatorId: '',
            designatorSearchOpen: false,
            filteredDesignators() {
                const q = this.designatorSearch.trim().toLowerCase();
                return ALL_DESIGNATORS.filter(d => String(d.customerId) === String(this.selected.customerId)
                    && d.label.toLowerCase().includes(q)).slice(0, 50);
            },

            selected: {
                lopId: null,
                customerId: null,
                lopName: '-',
                idIhld: '-',
                pidSap: '-',
                pid: '-',
                packageName: '-',
                branch: '-',
                sto: '-',
                mitra: '-',
                totalItem: 0,
                materialCount: 0,
                jasaCount: 0,
                totalJasa: 'Rp 0',
                totalMaterial: 'Rp 0',
                totalPlan: 'Rp 0',
                items: [],
            },

            init() {
                if (REOPEN_LOP_ID && window.__LOP_MODAL_DATA && window.__LOP_MODAL_DATA[REOPEN_LOP_ID]) {
                    this.open(window.__LOP_MODAL_DATA[REOPEN_LOP_ID]);
                }
            },

            open(data) {
                this.designatorId = '';
                this.designatorSearch = '';
                this.designatorSearchOpen = false;
                this.selected = {
                    ...this.selected,
                    ...data,
                    items: Array.isArray(data.items) ? data.items : [],
                };

                this.show = true;
                document.body.classList.add('overflow-hidden');
            },

            close() {
                this.show = false;
                document.body.classList.remove('overflow-hidden');
            },

            boqDeleteUrl(lopId, idBoq) {
                return BOQ_DELETE_URL_TEMPLATE.replace('__LOP__', lopId).replace('__ID__', idBoq);
            },

            formatNumber(value) {
                value = Number(value || 0);

                return value.toLocaleString('id-ID', {
                    minimumFractionDigits: 0,
                    maximumFractionDigits: 2,
                });
            },
        }
    }
</script>

@endsection
