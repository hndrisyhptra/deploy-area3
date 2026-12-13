@props(['sla', 'title', 'startLabel', 'endLabel'])

<section class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="text-sm font-bold">{{ $title }}</h2>
        <span @class([
            'rounded-lg px-2 py-1 text-xs font-semibold',
            'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' => !$sla['overdue'],
            'bg-amber-50 text-amber-800 dark:bg-amber-950 dark:text-amber-200' => $sla['overdue'],
        ])>{{ $sla['status'] }}</span>
    </div>
    <dl class="mt-3 grid grid-cols-2 gap-3 text-xs sm:grid-cols-3">
        @foreach([$startLabel => 'startedAt', 'Tenggat' => 'due', $endLabel => 'finishedAt'] as $label => $key)
            <div>
                <dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                <dd class="mt-1 font-semibold">{{ $sla[$key] ?? '—' }}</dd>
            </div>
        @endforeach
    </dl>
</section>
