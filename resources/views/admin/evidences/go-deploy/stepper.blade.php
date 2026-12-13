@php
    $stage = $project->lop?->status_progress;
    $stepRoutes = [
        'persiapan_instalasi' => ['Persiapan Instalasi', 'admin.evidences.review.project'],
        'instalasi' => ['Instalasi', 'admin.evidences.review.instalasi'],
        'pengukuran' => ['Pengukuran', 'admin.evidences.review.pengukuran'],
        'finishing' => ['Finishing', 'admin.evidences.review.finishing'],
        'fi_ogp_golive' => ['FI-OGP', 'admin.evidences.review.golive'],
        'golive' => ['GoLive', 'admin.evidences.review.golive'],
    ];

    $steps = [];
    foreach ($stepRoutes as $code => [$label, $routeName]) {
        $isGoLive = $code === 'golive';
        $state = $stepperStates[$code];
        $steps[] = [
            $label,
            route($routeName, $project->getKey()).($isGoLive ? '#verifikasi-sdi' : ''),
            $state === 'approved',
            ! $isGoLive && request()->routeIs($routeName),
            match (true) {
                $code === 'fi_ogp_golive' && $state === 'approved' => 'Dokumen disubmit',
                $isGoLive && $state === 'approved' => 'GoLive selesai',
                default => \App\View\Pt3ExecutionReview::stepperStatusLabel($state),
            },
        ];
    }
@endphp

<section class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm dark:border-gray-800 dark:bg-gray-900">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="break-words text-lg font-bold text-slate-950 dark:text-white">{{ $project->lop?->lop_name ?: $project->project_name }}</h1>
            <p class="mt-1 flex flex-wrap gap-x-2 text-xs text-slate-600 dark:text-slate-400">
                @foreach([$project->lop?->id_ihld, $project->lop?->branch, $project->assignment?->waspang?->name, $project->assignment?->waspang?->mitra_name] as $value)
                    @if($value)<span>{{ $value }}</span>@endif
                @endforeach
            </p>
        </div>
        <a href="{{ route('admin.evidences.approval') }}" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold dark:border-slate-700">Kembali ke Approval</a>
    </div>
    @if(in_array($stage, ['hold', 'drop'], true))
        <p role="status" class="mt-4 text-sm font-semibold text-slate-700 dark:text-slate-300">{{ $stage === 'hold' ? 'LOP ditahan' : 'LOP Drop' }}</p>
    @endif
    @include('admin.evidences.partials.step-links', ['stepperLabel' => 'Tahapan Go Deploy'])
</section>

@php
    $closingLop = $project->lop;
    $closing = $closingLop?->relationLoaded('closing') ? $closingLop->getRelation('closing') : null;
    $closingUrl = $closing?->appointment_at ? route('closing.show', ['pt3', $closingLop->getKey()]) : null;
@endphp
@if($closingLop && \App\Services\LopClosingWorkflow::isGolive($closingLop))
    <x-lop-sla-summary :sla="\App\Services\LopSla::closing($closingLop, $closing)" title="SLA Closing · 7 hari" start-label="GoLive" end-label="Rekon BAUT" />
@endif
<section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-bold text-slate-900 dark:text-white">Tahapan Closing</h2>
        <p class="text-xs font-semibold text-slate-600 dark:text-slate-300">{{ $closing?->statusLabel() ?? 'Dimulai setelah GoLive dan permintaan Mitra' }}</p>
    </div>
    <ol class="mt-4 flex flex-wrap gap-2" aria-label="Tahapan Closing">
        @foreach(\App\Models\LopClosing::STEPS as $key => [$label])
            @php($done = (bool) $closing?->{$key.'_at'})
            <li @if($closing?->nextStep() === $key) aria-current="step" @endif class="grow rounded-lg border border-slate-200 px-3 py-2 text-xs dark:border-slate-700">
                <p class="font-semibold">{{ $loop->iteration }}. {{ $label }}</p>
                <p class="mt-1 text-slate-500 dark:text-slate-400">{{ $done ? 'Selesai' : ($closing?->nextStep() === $key ? 'Dalam antrean' : 'Belum dibuka') }}</p>
            </li>
        @endforeach
    </ol>
    @if($closingUrl)
        <a href="{{ $closingUrl }}" class="mt-3 inline-flex rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-blue-700 dark:border-slate-700 dark:text-blue-300">Buka Closing</a>
    @endif
</section>
