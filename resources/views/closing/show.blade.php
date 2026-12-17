@extends($field ? ($type === 'pt3' ? 'layouts.waspang' : 'layouts.teknisi') : 'layouts.admin')

@section('content')
@php
    $back = match ($role) {
        'admin_tif' => route('closing.admin.index'),
        'waspang_tif' => route('closing.waspang.index'),
        default => $type === 'pt3' ? route('waspang.inbox', ['filter' => 'complete']) : route('teknisi.pt2.inbox', ['status' => 'finish']),
    };
    $card = 'rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900 sm:p-5';
    $submitLabel = match ($next) {
        'request' => 'Kirim Permintaan Uji Terima',
        'appointment' => 'Setujui & Kirim ke Waspang TIF',
        default => \App\Models\LopClosing::VERIFICATIONS[$next][1] ?? '',
    };
@endphp

<section @class(['mx-auto space-y-4 px-4 pb-24 pt-4 text-slate-900 dark:text-white', 'max-w-md' => $field, 'max-w-4xl' => !$field])>
    <a href="{{ $back }}" class="inline-block text-sm font-semibold text-blue-700 hover:underline dark:text-blue-300">← Kembali</a>
    <header class="{{ $card }}">
        <p class="text-xs font-semibold text-slate-500 dark:text-slate-400">{{ $program }} · {{ $item->branch ?: '—' }} · {{ $item->id_ihld ?: '—' }}</p>
        <h1 class="mt-1 text-xl font-bold">{{ $item->lop_name }}</h1>
        <p class="mt-2 text-sm font-semibold text-slate-700 dark:text-slate-300">{{ $closing->statusLabel() }}</p>
    </header>

    <x-lop-sla-summary :sla="$closingSla" title="SLA Closing · 7 hari" start-label="GoLive" end-label="Rekon BAUT" />

    @if($wordActions)
        <section class="{{ $card }}">
            <h2 class="mb-2 text-base font-bold">Dokumen Word</h2>
            <ul class="divide-y divide-slate-200 dark:divide-slate-700">
                @foreach($wordActions as $action)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-3 last:pb-0">
                        <span class="text-sm font-semibold">{{ $action['title'] }}</span>
                        <div class="flex flex-wrap gap-2">
                            @if($action['editUrl'])
                                <a href="{{ $action['editUrl'] }}" class="rounded-lg bg-blue-600 px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                                    Generate {{ $action['kind'] }}
                                </a>
                            @endif
                            @if($action['downloadUrl'])
                                <a href="{{ $action['downloadUrl'] }}" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-blue-700 dark:border-slate-700 dark:text-blue-300">
                                    Unduh {{ $action['kind'] }}
                                </a>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if(session('success') || $errors->any())
        <div role="status" class="{{ $card }} text-sm">
            @if(session('success'))
                {{ session('success') }}
            @else
                <ul class="list-inside list-disc">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
        </div>
    @endif

    @if($reconciliationIssue)
        <p role="status" class="{{ $card }} text-sm text-amber-800 dark:text-amber-300">{{ $reconciliationIssue }}</p>
    @endif

    @if($canAdvance && !$reconciliationIssue)
        @php
            $action = match ($next) {
                'request' => route('closing.mitra.submit', [$type, $item->getKey()]),
                'appointment' => route('closing.admin.approve', [$type, $item->getKey()]),
                default => route('closing.waspang.verify', [$type, $item->getKey(), $next]),
            };
        @endphp
        <form id="{{ $next }}" method="POST" action="{{ $action }}" enctype="multipart/form-data" class="{{ $card }} space-y-4">
            @csrf
            <h2 class="text-base font-bold">{{ \App\Models\LopClosing::STEPS[$next][0] }}</h2>
            @if(isset(\App\Models\LopClosing::VERIFICATIONS[$next]))
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="confirmed" value="1" required @checked(old('confirmed')) class="mt-0.5 rounded border-slate-300">
                    <span>{{ \App\Models\LopClosing::VERIFICATIONS[$next][2] }}</span>
                </label>
            @endif
            <label for="closing-document" class="block text-sm font-semibold">
                Upload {{ \App\Models\LopClosing::STEPS[$next][1] }}
                <span class="block text-xs font-normal text-slate-500 dark:text-slate-400">{{ $next === 'appointment' ? 'Wajib' : 'Opsional' }} · Maks {{ \App\Services\EvidenceUploadLimits::effectiveFileMiB() }} MB</span>
            </label>
            <input id="closing-document" name="document" type="file" data-live-camera="off" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.webp" @required($next === 'appointment')
                   class="block w-full rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
            <button type="submit" class="rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700">{{ $submitLabel }}</button>
        </form>
    @endif

    <div class="{{ $card }}">
        <h2 class="mb-3 text-base font-bold">Riwayat Closing</h2>
        <ol class="divide-y divide-slate-200 dark:divide-slate-700">
            @foreach(\App\Models\LopClosing::STEPS as $code => [$label, $documentLabel])
                @php($date = $closing->{$code.'_at'})
                <li class="flex flex-wrap items-center justify-between gap-2 py-3" @if($next === $code) aria-current="step" @endif>
                    <div>
                        <p class="text-sm font-semibold">{{ $label }}</p>
                        <p class="text-xs text-slate-500 dark:text-slate-400">{{ $date?->format('d M Y H:i') ?? ($next === $code ? 'Menunggu penyelesaian' : 'Belum dibuka') }}</p>
                    </div>
                    @if($closing->{$code.'_path'} && (!$field || $code === 'request'))
                        <a href="{{ route('closing.download', [$type, $item->getKey(), $code]) }}"
                           class="text-xs font-semibold text-blue-700 hover:underline dark:text-blue-300">{{ $documentLabel }} ↗</a>
                    @endif
                </li>
            @endforeach
        </ol>
    </div>
</section>
@endsection
