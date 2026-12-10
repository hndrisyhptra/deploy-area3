@extends('layouts.pm')

@section('content')
<div class="space-y-6" x-data="matrixDetailModal()">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white tracking-tight">Dashboard Monitoring</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">Rangkuman performa konstruksi LOP, kinerja Waspang, dan kendala lapangan secara real-time.</p>
        </div>
        <div class="flex items-center gap-2 text-sm font-semibold text-gray-600 dark:text-gray-400 bg-white dark:bg-gray-900 px-4 py-2 rounded-xl border border-gray-200 dark:border-gray-800 shadow-sm">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="text-indigo-500"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <span>Data Terkini: {{ now()->translatedFormat('d F Y') }}</span>
        </div>
    </div>

    @include('partials.dashboard-project-filters')

    @php
        $stageColors = [
            'drop' => 'text-rose-600 dark:text-rose-400',
            'hold' => 'text-orange-600 dark:text-orange-400',
            'survey' => 'text-amber-600 dark:text-amber-400',
            'perizinan' => 'text-amber-600 dark:text-amber-400',
            'drm' => 'text-indigo-600 dark:text-indigo-400',
            'go_deploy' => 'text-indigo-600 dark:text-indigo-400',
            'instalasi' => 'text-blue-600 dark:text-blue-400',
            'fi_ogp_golive' => 'text-purple-600 dark:text-purple-400',
            'golive' => 'text-emerald-600 dark:text-emerald-400',
        ];
        $totalForPercent = $totalLop ?? 0;
        $pctOf = fn ($value) => $totalForPercent > 0 ? round(($value / $totalForPercent) * 100) : 0;

        $pipelineSteps = [
            [
                'metric' => 'boq_ready',
                'label' => 'BOQ Ready',
                'value' => $boqReady ?? 0,
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5 lucide lucide-package-open"><path d="M12 22v-9"/><path d="M15.17 2.21a1.67 1.67 0 0 1 1.63 0L21 4.57a1.93 1.93 0 0 1 0 3.36L8.82 14.79a1.655 1.655 0 0 1-1.64 0L3 12.43a1.93 1.93 0 0 1 0-3.36z"/><path d="M20 13v3.87a2.06 2.06 0 0 1-1.11 1.83l-6 3.08a1.93 1.93 0 0 1-1.78 0l-6-3.08A2.06 2.06 0 0 1 4 16.87V13"/><path d="M21 12.43a1.93 1.93 0 0 0 0-3.36L8.83 2.2a1.64 1.64 0 0 0-1.63 0L3 4.57a1.93 1.93 0 0 0 0 3.36l12.18 6.86a1.636 1.636 0 0 0 1.63 0z"/></svg>',
                'icon_bg' => 'bg-blue-50 dark:bg-blue-500/10',
                'icon_text' => 'text-blue-600 dark:text-blue-400',
                'bar' => 'bg-blue-500',
                'sub' => ['metric' => 'belum_boq', 'label' => 'Belum BOQ', 'value' => max($totalForPercent - ($boqReady ?? 0), 0)],
            ],
            [
                'metric' => 'assigned',
                'label' => 'Sudah Assign',
                'value' => $assignedLop ?? 0,
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5 lucide lucide-user-check"><path d="m16 11 2 2 4-4"/><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>',
                'icon_bg' => 'bg-indigo-50 dark:bg-indigo-500/10',
                'icon_text' => 'text-indigo-600 dark:text-indigo-400',
                'bar' => 'bg-indigo-500',
                'sub' => ['metric' => 'unassigned', 'label' => 'Belum Assign', 'value' => max($totalForPercent - ($assignedLop ?? 0), 0)],
            ],
            [
                'metric' => 'waiting',
                'label' => 'On Progress',
                'value' => $onProgress ?? 0,
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5 lucide lucide-activity"><path d="M22 12h-2.48a2 2 0 0 0-1.93 1.46l-2.35 8.36a.25.25 0 0 1-.48 0L9.24 2.18a.25.25 0 0 0-.48 0l-2.35 8.36A2 2 0 0 1 4.48 12H2"/></svg>',
                'icon_bg' => 'bg-sky-50 dark:bg-sky-500/10',
                'icon_text' => 'text-sky-600 dark:text-sky-400',
                'bar' => 'bg-sky-500',
                'sub' => null,
            ],
            [
                'metric' => 'completed',
                'label' => 'GoLive',
                'value' => $completedApproval ?? 0,
                'icon' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5 lucide lucide-circle-check-big"><path d="M21.801 10A10 10 0 1 1 17 3.335"/><path d="m9 11 3 3L22 4"/></svg>',
                'icon_bg' => 'bg-emerald-50 dark:bg-emerald-500/10',
                'icon_text' => 'text-emerald-600 dark:text-emerald-400',
                'bar' => 'bg-emerald-500',
                'sub' => null,
            ],
        ];
    @endphp

    <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-2xl p-6 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-5">
            <div>
                <h2 class="text-lg font-bold text-gray-900 dark:text-white">Ringkasan &amp; Alur Progress Project</h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">Klik angka untuk lihat daftar LOP-nya.</p>
            </div>

            <button type="button"
                    @click="show({type:'assignment', region:'', branch:'', metric:''})"
                    class="flex items-center gap-3 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-xl px-4 py-2.5 self-start sm:self-auto hover:border-indigo-300 dark:hover:border-indigo-700 transition text-left">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-500/10 flex items-center justify-center shrink-0 text-indigo-600 dark:text-indigo-400">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="w-5 h-5 lucide lucide-file-spreadsheet"><path d="M6 22a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h8a2.4 2.4 0 0 1 1.704.706l3.588 3.588A2.4 2.4 0 0 1 20 8v12a2 2 0 0 1-2 2z"/><path d="M14 2v5a1 1 0 0 0 1 1h5"/><path d="M8 13h2"/><path d="M14 13h2"/><path d="M8 17h2"/><path d="M14 17h2"/></svg>
                </div>
                <div>
                    <p class="text-[10px] font-bold uppercase text-gray-400 leading-none">Total LOP PT 3</p>
                    <p class="text-xl font-black text-gray-900 dark:text-white leading-tight mt-1 hover:underline decoration-2 underline-offset-2">{{ number_format($totalLop ?? 0) }}</p>
                </div>
            </button>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach($pipelineSteps as $step)
                @php
                    $percent = $pctOf($step['value']);
                    $subPercent = $step['sub'] ? $pctOf($step['sub']['value']) : null;
                @endphp
                <div class="rounded-xl border border-gray-200 dark:border-gray-800 bg-white dark:bg-gray-900 p-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl {{ $step['icon_bg'] }} {{ $step['icon_text'] }} flex items-center justify-center shrink-0">
                            {!! $step['icon'] !!}
                        </div>
                        <p class="text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">{{ $step['label'] }}</p>
                    </div>

                    <div class="mt-3 flex items-end justify-between gap-3">
                        <button type="button" class="text-left"
                                @click="show({type:'assignment', region:'', branch:'', metric:'{{ $step['metric'] }}'})">
                            <p class="text-2xl font-black text-gray-900 dark:text-white leading-none hover:underline decoration-2 underline-offset-2">{{ number_format($step['value']) }}</p>
                            <p class="text-[10px] text-gray-400 mt-1">{{ $percent }}% dari total</p>
                        </button>

                        @if($step['sub'])
                            <button type="button" class="text-right"
                                    @click.stop="show({type:'assignment', region:'', branch:'', metric:'{{ $step['sub']['metric'] }}'})">
                                <p class="text-sm font-bold text-gray-500 dark:text-gray-400 hover:underline decoration-2 underline-offset-2">{{ number_format($step['sub']['value']) }}</p>
                                <p class="text-[10px] text-gray-400 mt-0.5">{{ $step['sub']['label'] }} · {{ $subPercent }}%</p>
                            </button>
                        @endif
                    </div>

                    <div class="mt-3 h-1.5 rounded-full bg-gray-100 dark:bg-gray-800 overflow-hidden">
                        <div class="h-full rounded-full {{ $step['bar'] }}" style="width: {{ min($percent, 100) }}%"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-2xl p-5 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-gray-200">Download Semua LOP</h2>
            <p class="text-xs text-gray-400 mt-1">Unduh seluruh data LOP (lintas program & region) dalam format Excel.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @foreach($categories as $category => $projectRoute)
                <a href="{{ route($projectRoute.'.export') }}"
                   class="h-11 px-5 rounded-2xl bg-blue-700 hover:bg-blue-800 text-white text-sm font-black inline-flex items-center justify-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Download {{ $category }}
                </a>
            @endforeach
        </div>
    </div>

    @if($regularPrograms->contains('PT 3'))
        @include('partials.dashboard-project-deployment', ['reportCategory' => 'PT 3'])
    @endif

    {{-- TABEL REKAP ASSIGNMENT & STATUS PROJECT REGULAR (KLIK ANGKA UNTUK DETAIL) --}}
    <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-2xl overflow-hidden shadow-sm">
        <div class="px-6 py-5 border-b border-gray-200 dark:border-gray-800 bg-gray-50/50 dark:bg-gray-950/50">
            <h2 class="text-sm font-black uppercase tracking-wider text-gray-800 dark:text-gray-200">Rekap Assignment &amp; Status Project</h2>
            <p class="text-xs text-gray-400 mt-1">Klik nama Region untuk detail per Branch. Klik angka untuk melihat daftar LOP.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs border-collapse">
                <thead class="bg-gray-100/60 dark:bg-gray-950/60 text-gray-400 font-bold uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="px-6 py-3 text-left">Breakdown (Region / Branch)</th>
                        <th class="px-3 py-3 text-center">Total LOP</th>
                        <th class="px-3 py-3 text-center">Assign</th>
                        <th class="px-3 py-3 text-center">Blm Assign</th>
                        <th class="px-3 py-3 text-center">In Review</th>
                        <th class="px-3 py-3 text-center">Complete (Done)</th>
                        <th class="px-6 py-3 text-right">Progress Rate</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @forelse($statsByRegion ?? [] as $i => $reg)
                        <tr class="cursor-pointer bg-white dark:bg-gray-900 hover:bg-gray-50 dark:hover:bg-gray-800/50 transition" onclick="toggleRegion('pm-region-{{ $i }}', 'pm-icon-{{ $i }}')">
                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    <div class="w-5 h-5 flex items-center justify-center rounded bg-blue-100 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400">
                                        <svg id="pm-icon-{{ $i }}" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="transition-transform duration-200"><path d="m9 18 6-6-6-6"/></svg>
                                    </div>
                                    <span class="font-black text-gray-800 dark:text-gray-200 text-sm">{{ $reg['region'] }}</span>
                                </div>
                            </td>
                            <td class="px-3 py-4 text-center font-black text-gray-700 dark:text-gray-300 text-sm">
                                <span class="cursor-pointer hover:underline decoration-2 underline-offset-2" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:'', metric:'total'})">{{ $reg['total'] }}</span>
                            </td>
                            <td class="px-3 py-4 text-center"><span class="cursor-pointer px-3 py-1 rounded-lg bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-400 font-black hover:bg-blue-100" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:'', metric:'assigned'})">{{ $reg['assigned'] }}</span></td>
                            <td class="px-3 py-4 text-center"><span class="cursor-pointer px-3 py-1 rounded-lg bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-400 font-black hover:bg-rose-100" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:'', metric:'unassigned'})">{{ $reg['total'] - $reg['assigned'] }}</span></td>
                            <td class="px-3 py-4 text-center"><span class="cursor-pointer px-3 py-1 rounded-lg bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-400 font-black hover:bg-amber-100" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:'', metric:'waiting'})">{{ $reg['waiting'] }}</span></td>
                            <td class="px-3 py-4 text-center"><span class="cursor-pointer px-3 py-1 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-400 font-black hover:bg-emerald-100" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:'', metric:'completed'})">{{ $reg['completed'] }}</span></td>
                            <td class="px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-3">
                                    <div class="w-24 h-2 bg-gray-100 dark:bg-gray-800 rounded-full overflow-hidden">
                                        <div class="h-full bg-emerald-500 rounded-full" style="width: {{ $reg['percent'] }}%"></div>
                                    </div>
                                    <span class="font-black text-gray-800 dark:text-gray-200">{{ $reg['percent'] }}%</span>
                                </div>
                            </td>
                        </tr>

                        @foreach($reg['branches'] as $br)
                            <tr class="hidden bg-gray-50/50 dark:bg-gray-950/50 hover:bg-gray-100/50 transition pm-region-{{ $i }}">
                                <td class="px-6 py-3 pl-[3.25rem]">
                                    <span class="font-bold text-gray-600 dark:text-gray-400">&bull; {{ $br['name'] }}</span>
                                </td>
                                <td class="px-3 py-3 text-center font-bold text-gray-600 dark:text-gray-400">
                                    <span class="cursor-pointer hover:underline decoration-2 underline-offset-2" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:@js($br['name']), metric:'total'})">{{ $br['total'] }}</span>
                                </td>
                                <td class="px-3 py-3 text-center"><span class="cursor-pointer text-blue-600 dark:text-blue-400 font-bold hover:underline" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:@js($br['name']), metric:'assigned'})">{{ $br['assigned'] }}</span></td>
                                <td class="px-3 py-3 text-center"><span class="cursor-pointer text-rose-600 dark:text-rose-400 font-bold hover:underline" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:@js($br['name']), metric:'unassigned'})">{{ $br['total'] - $br['assigned'] }}</span></td>
                                <td class="px-3 py-3 text-center"><span class="cursor-pointer text-amber-600 dark:text-amber-400 font-bold hover:underline" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:@js($br['name']), metric:'waiting'})">{{ $br['waiting'] }}</span></td>
                                <td class="px-3 py-3 text-center"><span class="cursor-pointer text-emerald-600 dark:text-emerald-400 font-bold hover:underline" @click.stop="show({type:'assignment', region:@js($reg['region']), branch:@js($br['name']), metric:'completed'})">{{ $br['completed'] }}</span></td>
                                <td class="px-6 py-3 text-right font-black text-gray-500 dark:text-gray-400">{{ $br['percent'] }}%</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-10 text-center text-gray-400 font-medium">Tidak ada data statistik tersedia.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @foreach($regularPrograms->reject(fn ($program) => $program === 'PT 3') as $reportCategory)
        @include('partials.dashboard-project-deployment')
    @endforeach

    @foreach($regularPrograms->reject(fn ($program) => $program === 'PT 3') as $matrixCategory)
    {{-- MATRIX PROGRESS PROJECT PT 2 --}}
    <div class="bg-white dark:bg-gray-900 border border-indigo-200 dark:border-indigo-900 rounded-2xl overflow-hidden shadow-sm">
        <div class="px-6 py-5 border-b border-indigo-100 dark:border-indigo-900 bg-indigo-50/50 dark:bg-indigo-950/20">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="text-sm font-black uppercase tracking-wider text-indigo-900 dark:text-indigo-300">Matriks Progress Project {{ $matrixCategory }}</h2>
                    <p class="text-xs text-gray-400 mt-1">Rekap progres LOP {{ $matrixCategory }} per wilayah.</p>
                </div>
                <span class="px-3 py-1.5 rounded-xl bg-indigo-100 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-400 text-[10px] font-black shrink-0">{{ $matrixCategory }}</span>
            </div>
        </div>
        <div class="overflow-x-auto pb-4">
            <table class="w-full text-xs border-collapse">
                <thead class="bg-indigo-50/50 dark:bg-indigo-950/20 text-gray-400 font-bold uppercase tracking-wider text-[10px]">
                    <tr>
                        <th class="px-6 py-4 text-left border-r border-indigo-100 dark:border-indigo-900 whitespace-nowrap">Region / Branch</th>
                        <th class="px-4 py-4 text-center text-blue-600">Preparation</th>
                        <th class="px-4 py-4 text-center text-amber-600">Instalasi</th>
                        <th class="px-4 py-4 text-center text-emerald-600">Finishing / Go-Live</th>
                        <th class="px-4 py-4 text-center text-indigo-700">Total</th>
                        <th class="px-6 py-4 text-right">% Finish</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-indigo-100/70 dark:divide-indigo-900/50">
                    @forelse($matrixPt2ByCategory[$matrixCategory] ?? [] as $i => $reg)
                        @php
                            $regionStats = $reg['stats'] ?? ['preparation' => 0, 'instalasi' => 0, 'finishing' => 0, 'total' => 0, 'percent' => 0];
                            $regionSlug = \Illuminate\Support\Str::slug($matrixCategory.' '.$reg['region']);
                        @endphp
                        <tr class="cursor-pointer bg-white dark:bg-gray-900 hover:bg-indigo-50/40 dark:hover:bg-indigo-950/20 transition" onclick="toggleRegion('pm-matrix-pt2-{{ $regionSlug }}', 'pm-icon-pt2-{{ $regionSlug }}')">
                            <td class="px-6 py-4 border-r border-indigo-100 dark:border-indigo-900">
                                <div class="flex items-center gap-3">
                                    <div class="w-5 h-5 flex items-center justify-center rounded bg-indigo-100 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400">
                                        <svg id="pm-icon-pt2-{{ $regionSlug }}" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" class="transition-transform duration-200"><path d="m9 18 6-6-6-6"/></svg>
                                    </div>
                                    <span class="font-black text-gray-800 dark:text-gray-200">{{ $reg['region'] }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-4 text-center font-black text-blue-700 dark:text-blue-400"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:'', metric:'preparation_phase'})">{{ $regionStats['preparation'] ?? 0 }}</span></td>
                            <td class="px-4 py-4 text-center font-black text-amber-700 dark:text-amber-400"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:'', metric:'installation_phase'})">{{ $regionStats['instalasi'] ?? 0 }}</span></td>
                            <td class="px-4 py-4 text-center font-black text-emerald-700 dark:text-emerald-400"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:'', metric:'finish_phase'})">{{ $regionStats['finishing'] ?? 0 }}</span></td>
                            <td class="px-4 py-4 text-center font-black text-indigo-700 dark:text-indigo-400"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:'', metric:'total'})">{{ $regionStats['total'] ?? 0 }}</span></td>
                            <td class="px-6 py-4">
                                <div class="flex items-center justify-end gap-3">
                                    <div class="w-24 h-2 bg-gray-100 dark:bg-gray-800 rounded-full overflow-hidden">
                                        <div class="h-full bg-emerald-500 rounded-full" style="width: {{ min($regionStats['percent'] ?? 0, 100) }}%"></div>
                                    </div>
                                    <span class="font-black text-indigo-700 dark:text-indigo-400">{{ $regionStats['percent'] ?? 0 }}%</span>
                                </div>
                            </td>
                        </tr>

                        @foreach($reg['branches'] ?? [] as $branch)
                            @php
                                $branchStats = $branch['stats'] ?? ['preparation' => 0, 'instalasi' => 0, 'finishing' => 0, 'total' => 0, 'percent' => 0];
                            @endphp
                            <tr class="hidden bg-gray-50/70 dark:bg-gray-950/50 pm-matrix-pt2-{{ $regionSlug }}">
                                <td class="px-6 py-3 pl-[3.25rem] border-r border-indigo-100 dark:border-indigo-900">
                                    <span class="font-bold text-gray-600 dark:text-gray-400">&bull; {{ $branch['name'] }}</span>
                                </td>
                                <td class="px-4 py-3 text-center text-blue-600 dark:text-blue-400 font-bold"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:@js($branch['name']), metric:'preparation_phase'})">{{ $branchStats['preparation'] ?? 0 }}</span></td>
                                <td class="px-4 py-3 text-center text-amber-600 dark:text-amber-400 font-bold"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:@js($branch['name']), metric:'installation_phase'})">{{ $branchStats['instalasi'] ?? 0 }}</span></td>
                                <td class="px-4 py-3 text-center text-emerald-600 dark:text-emerald-400 font-bold"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:@js($branch['name']), metric:'finish_phase'})">{{ $branchStats['finishing'] ?? 0 }}</span></td>
                                <td class="px-4 py-3 text-center text-indigo-600 dark:text-indigo-400 font-black"><span class="cursor-pointer hover:underline" @click.stop="show({type:'pt2', category: @js($matrixCategory), region:@js($reg['region']), branch:@js($branch['name']), metric:'total'})">{{ $branchStats['total'] ?? 0 }}</span></td>
                                <td class="px-6 py-3 text-right text-indigo-600 dark:text-indigo-400 font-black">{{ $branchStats['percent'] ?? 0 }}%</td>
                            </tr>
                        @endforeach
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-gray-400 font-medium">Tidak ada data {{ $matrixCategory }} tersedia.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    @endforeach

    {{-- MODAL DETAIL LOP (KLIK ANGKA PADA TABEL MATRIX) --}}
    <div x-show="open" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         style="display: none;">
        <div class="absolute inset-0 bg-slate-900/50 backdrop-blur-sm" @click="close()"></div>

        <div class="relative bg-white dark:bg-gray-900 w-full max-w-4xl max-h-[85vh] rounded-[2rem] shadow-2xl flex flex-col overflow-hidden"
             x-show="open" x-transition>

            <div class="px-6 py-5 border-b border-gray-200 dark:border-gray-800 flex items-start justify-between gap-4 bg-gray-50/50 dark:bg-gray-950/50">
                <div>
                    <p class="text-[10px] font-black text-blue-700 dark:text-blue-400 uppercase tracking-widest">Detail LOP</p>
                    <h3 class="text-sm md:text-base font-black text-gray-900 dark:text-white mt-1" x-text="title"></h3>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-1">
                        <span x-text="count"></span> LOP ditemukan
                    </p>
                </div>
                <button type="button" @click="close()"
                        class="w-9 h-9 shrink-0 rounded-xl bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 text-gray-500 hover:bg-gray-100 hover:text-gray-700 flex items-center justify-center transition">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                </button>
            </div>

            <div class="overflow-y-auto flex-1">
                <template x-if="loading">
                    <div class="flex items-center justify-center py-16">
                        <div class="w-8 h-8 border-4 border-blue-200 border-t-blue-600 rounded-full animate-spin"></div>
                    </div>
                </template>

                <template x-if="!loading && error">
                    <div class="px-6 py-10 text-center text-sm font-semibold text-red-500" x-text="error"></div>
                </template>

                <template x-if="!loading && !error && rows.length === 0">
                    <div class="px-6 py-10 text-center text-sm text-gray-400 font-medium">Tidak ada LOP untuk kategori ini.</div>
                </template>

                <template x-if="!loading && !error && rows.length > 0">
                    <table class="w-full text-xs border-collapse">
                        <thead class="bg-gray-100/60 dark:bg-gray-950/60 text-gray-500 dark:text-gray-400 font-bold uppercase tracking-wider text-[10px] sticky top-0">
                            <tr>
                                <th class="px-4 py-3 text-left">No</th>
                                <th class="px-4 py-3 text-left">ID IHLD / PID</th>
                                <th class="px-4 py-3 text-left">Project / LOP</th>
                                <th class="px-4 py-3 text-left">Branch / STO</th>
                                <th class="px-4 py-3 text-left">Kategori</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200/60 dark:divide-gray-800">
                            <template x-for="row in rows" :key="row.no">
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50 transition">
                                    <td class="px-4 py-3 text-gray-500 dark:text-gray-400 font-semibold" x-text="row.no"></td>
                                    <td class="px-4 py-3 font-bold text-gray-700 dark:text-gray-300" x-text="row.pid"></td>
                                    <td class="px-4 py-3">
                                        <p class="font-bold text-gray-800 dark:text-gray-200" x-text="row.project_name"></p>
                                        <p class="text-gray-500 dark:text-gray-400" x-text="row.lop_name"></p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="font-semibold text-gray-700 dark:text-gray-300" x-text="row.branch"></p>
                                        <p class="text-gray-400" x-text="row.sto"></p>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400 font-semibold" x-text="row.program"></td>
                                    <td class="px-4 py-3">
                                        <span class="px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-400 font-black text-[10px]" x-text="row.status_label"></span>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <a :href="row.detail_url" target="_blank"
                                           class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-gray-900 text-white text-[10px] font-bold hover:bg-gray-700 transition">
                                            Lihat
                                        </a>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </template>
            </div>
            @include('partials.dashboard-project-pagination')
        </div>
    </div>
</div>

@include('partials.dashboard-project-script')

@endsection
