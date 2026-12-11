<section class="space-y-4 p-5">
    <header>
        <h3 class="text-lg font-bold">{{ $lop->project->project_name ?: $lop->lop_name }}</h3>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $lop->lop_name }} · {{ $lop->id_ihld ?: '—' }}</p>
        @if($lop->project->pid || $lop->project->pid_sap || $lop->pid_sap)
            <p class="text-sm text-slate-500 dark:text-slate-400">PID {{ $lop->project->pid ?: '—' }} · PID SAP {{ $lop->project->pid_sap ?: ($lop->pid_sap ?: '—') }}</p>
        @endif
    </header>
    <dl class="grid grid-cols-2 gap-4 rounded-lg border border-slate-200 p-4 text-sm sm:grid-cols-3 dark:border-slate-700">
        @foreach([
            'Branch' => $lop->branch ?: $lop->project->branch,
            'STO' => $lop->sto,
            'Status Progress' => $statusLabel,
            'Tahapan' => $progress['stageLabel'].' · '.$progress['progress'].'%',
            'Mitra' => $lop->mitra_name ?: $lop->project->mitra_name,
            'Ditugaskan Kepada' => $lop->assignment?->teknisi?->name,
            'Perusahaan Pelaksana' => $lop->assignment?->teknisi?->mitra_name,
        ] as $label => $value)
            <div><dt class="font-semibold">{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
        @endforeach
    </dl>
    <div class="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
        <h4 class="border-b border-slate-200 p-4 text-sm font-semibold dark:border-slate-700">BOQ Plan</h4>
        @include('admin.program.partials.lop-boq-plan')
    </div>
</section>
