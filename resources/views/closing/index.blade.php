@extends('layouts.admin')

@section('content')
@php
    $baseRoute = $admin ? 'closing.admin.index' : 'closing.waspang.index';
    $title = $admin ? 'Req Uji Terima' : 'Closing CT, UT, LACT & Rekon BAUT';
    $card = 'rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900';
    $field = 'rounded-lg border-slate-300 bg-white text-sm dark:border-slate-700 dark:bg-slate-800 dark:text-white';
    $stepLabels = array_map(fn (array $step) => $step[0], \App\Models\LopClosing::VERIFICATIONS);
@endphp

<section class="mx-auto max-w-screen-2xl space-y-5 text-slate-900 dark:text-white"
         x-data="closingCaseModal(@js(\App\Services\EvidenceUploadLimits::effectiveFileBytes()))">
    <header @class(['flex items-center gap-3', $card => !$admin, 'p-4 sm:p-5' => !$admin])>
        @unless($admin)
            <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300">
                <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 5H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-3M9 5v1h6V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1zM9 13l2 2 4-4"/>
                </svg>
            </span>
        @endunless
        <h1 class="text-xl font-bold sm:text-2xl">{{ $title }}</h1>
    </header>

    @if(session('success'))
        <div role="status" class="{{ $card }} px-4 py-3 text-sm font-medium">{{ session('success') }}</div>
    @endif

    <nav class="flex flex-wrap gap-2" aria-label="Saring status Closing">
        @foreach(['active' => $admin ? 'Menunggu Persetujuan' : 'Dalam Proses', 'history' => $admin ? 'Sudah Disetujui' : 'Selesai'] as $value => $label)
            <a href="{{ route($baseRoute, ['tab' => $value, 'category' => $category, 'search' => $search]) }}"
               @if($tab === $value) aria-current="page" @endif
               @class(['rounded-lg border px-4 py-2 text-sm font-semibold transition', 'border-blue-600 bg-blue-600 text-white' => $tab === $value, 'border-slate-200 bg-white hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800' => $tab !== $value])>{{ $label }}</a>
        @endforeach
    </nav>

    <form method="GET" action="{{ route($baseRoute) }}" class="{{ $card }} flex flex-wrap items-end gap-3 p-4">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label class="w-full text-xs font-semibold sm:w-72">Cari nama LOP atau ID IHLD
            <input name="search" value="{{ $search }}" class="{{ $field }} mt-1 block w-full">
        </label>
        <label class="w-full text-xs font-semibold sm:w-auto">Kategori
            <select name="category" class="{{ $field }} mt-1 block w-full">
                <option value="">Semua kategori</option>
                @foreach(['pt3' => 'PT 3', 'pt2' => 'PT 2', 'pt2_untsel' => 'PT 2 UNTSEL'] as $value => $label)
                    <option value="{{ $value }}" @selected($category === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">Terapkan</button>
    </form>

    <div class="{{ $card }} overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <thead class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr>
                    <th scope="col" class="px-4 py-3">LOP / ID IHLD</th>
                    <th scope="col" class="px-4 py-3">Kategori</th>
                    <th scope="col" class="px-4 py-3">Branch</th>
                    <th scope="col" class="px-4 py-3">Diajukan oleh</th>
                    <th scope="col" class="whitespace-nowrap px-4 py-3">{{ $admin ? 'Status' : 'Progres Closing' }}</th>
                    <th scope="col" class="whitespace-nowrap px-4 py-3">SLA Closing · 7 hari</th>
                    <th scope="col" class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                @forelse($cases as $closing)
                    @php
                        $type = $closing->lop_id ? 'pt3' : 'pt2';
                        $item = $closing->lop ?? $closing->pt2Lop;
                        $program = $type === 'pt3' ? 'PT 3' : ($item?->project?->program === \App\Models\Pt2Project::PROGRAM_UNTSEL ? 'PT 2 UNTSEL' : 'PT 2');
                        $next = $closing->nextStep();
                        $sla = $closingSlas->get($closing->getKey());
                    @endphp
                    <tr class="transition hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="px-4 py-3 font-semibold">{{ $item?->lop_name ?? '—' }}<span class="block text-xs font-normal text-slate-500 dark:text-slate-400">{{ $item?->id_ihld ?? '—' }}</span></td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $program }}</td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $item?->branch ?? '—' }}</td>
                        <td class="px-4 py-3">{{ $closing->requester?->name ?? '—' }}<span class="block text-xs text-slate-500 dark:text-slate-400">{{ $closing->request_at?->format('d M Y H:i') }}</span></td>
                        <td class="whitespace-nowrap px-4 py-3">
                            @unless($admin)
                                <ol class="mb-1 flex items-center gap-1.5" aria-label="Tahapan Closing">
                                    @foreach($stepLabels as $step => $label)
                                        @php($done = $closing->{$step.'_at'} !== null)
                                        <li title="{{ $label }} {{ $done ? 'selesai' : ($next === $step ? 'dalam proses' : 'belum dibuka') }}"
                                            @if($next === $step) aria-current="step" @endif
                                            @class([
                                                'inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold',
                                                'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => $next === $step,
                                                'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' => $done,
                                                'text-slate-500 dark:text-slate-400' => !$done && $next !== $step,
                                            ])>
                                            @if($done)
                                                <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>
                                            @endif
                                            {{ $label }}<span class="sr-only"> {{ $done ? 'selesai' : ($next === $step ? 'dalam proses' : 'belum dibuka') }}</span>
                                        </li>
                                    @endforeach
                                </ol>
                            @endunless
                            <span @class(['text-xs text-slate-500 dark:text-slate-400' => !$admin])>{{ $closing->statusLabel() }}</span>
                        </td>
                        <td class="min-w-36 px-4 py-3 text-xs">
                            @if($sla)
                                <span @class([
                                    'font-semibold',
                                    'text-amber-800 dark:text-amber-300' => $sla['overdue'],
                                ])>{{ $sla['status'] }}</span>
                                @if($sla['due'])
                                    <span class="block text-slate-500 dark:text-slate-400">Tenggat {{ $sla['due'] }}</span>
                                @endif
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if($item)
                                @include('closing.case-action')
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada LOP pada daftar ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $cases->links() }}
    @include('closing.approval-modal')
</section>
@endsection
