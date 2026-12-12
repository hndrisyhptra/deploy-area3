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
