<div class="space-y-4 px-5 py-4">
    <div>
        <p class="text-sm font-semibold">{{ $preparation->lop->lop_name }}</p>
        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $preparation->ihld_key }} · {{ $preparation->district }}</p>
    </div>
    <p class="text-sm {{ $boqReady ? 'text-slate-600 dark:text-slate-300' : 'text-amber-700 dark:text-amber-300' }}">
        {{ $boqReady ? 'BOQ Plan dan package sudah siap.' : 'BOQ Plan dan package perlu dilengkapi sebelum persetujuan.' }}
    </p>
    <x-lop-sla-summary :sla="$goDeploySla" title="SLA Go Deploy · 35 hari" start-label="BOQ cocok dengan ID IHLD" end-label="GoLive" />
    <ul class="divide-y divide-slate-200 rounded-lg border border-slate-200 text-sm dark:divide-slate-700 dark:border-slate-700">
        @foreach(\App\Models\Pt3Preparation::DOCUMENTS as $category => $label)
            @php($document = $documents->get($category))
            <li class="px-3 py-2">
                <p class="font-semibold">{{ $label }}</p>
                @if($document)
                    <a href="{{ route('pt3.preparation.download', [$preparation->lop_id, $document->id]) }}"
                       class="break-words text-blue-700 underline dark:text-blue-400">{{ $document->original_name }}</a>
                @else
                    <span class="text-slate-500 dark:text-slate-400">Belum ada</span>
                @endif
            </li>
        @endforeach
    </ul>
    @include('admin.preparation.review-decision', ['lopId' => $preparation->lop_id])
</div>
