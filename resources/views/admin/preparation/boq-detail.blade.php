<section class="space-y-4 p-5">
    <header>
        <h3 class="text-lg font-bold">{{ $lop->lop_name }}</h3>
        <p class="text-sm text-slate-500 dark:text-slate-400">{{ $lop->id_ihld ?: '—' }} · {{ $lop->branch ?: '—' }}</p>
    </header>
    <div class="overflow-hidden rounded-lg border border-slate-200 dark:border-slate-700">
        <h4 class="border-b border-slate-200 p-4 text-sm font-semibold dark:border-slate-700">
            {{ $round ? 'BOQ Survey Tahap '.$round->round_number : 'BOQ Plan' }}
        </h4>
        @include('admin.program.partials.lop-boq-plan', ['showSurvey' => $round !== null])
    </div>
</section>
