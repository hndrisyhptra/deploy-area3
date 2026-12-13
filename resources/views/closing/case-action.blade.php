@php
    $action = null;
    if ($tab === 'active' && $admin && $next === 'appointment') {
        $action = [
            'title' => 'Proses Permintaan Uji Terima',
            'confirmation' => null,
            'submitLabel' => 'Setujui & Kirim ke Waspang TIF',
            'documentLabel' => \App\Models\LopClosing::STEPS['appointment'][1],
            'fileRequired' => true,
            'url' => route('closing.admin.approve', [$type, $item->getKey()]),
        ];
    } elseif ($tab === 'active' && !$admin && isset($stepLabels[$next]) && !$reconciliationIssues->get($closing->getKey())) {
        [$shortLabel, $submitLabel, $confirmation] = \App\Models\LopClosing::VERIFICATIONS[$next];
        $action = [
            'title' => 'Proses '.$shortLabel,
            'confirmation' => $confirmation,
            'submitLabel' => $submitLabel,
            'documentLabel' => \App\Models\LopClosing::STEPS[$next][1],
            'fileRequired' => false,
            'url' => route('closing.waspang.verify', [$type, $item->getKey(), $next]),
        ];
    }

    $documents = [
        'NDE Permintaan Uji Terima' => $closing->request_path ? route('closing.download', [$type, $item->getKey(), 'request']) : null,
    ];
    if ($closing->appointment_at) {
        $documents['NDE Penunjukan Tim'] = $closing->appointment_path ? route('closing.download', [$type, $item->getKey(), 'appointment']) : null;
    }

    $steps = [];
    foreach ($closing->appointment_at ? array_keys($stepLabels) : [] as $code) {
        [$label, $documentLabel] = \App\Models\LopClosing::STEPS[$code];
        $completedAt = $closing->{$code.'_at'};
        $steps[] = [
            'code' => $code,
            'label' => $label,
            'completedAt' => $completedAt?->format('d M Y H:i'),
            'status' => $completedAt ? (in_array($code, ['ct', 'ut'], true) ? 'Lolos' : 'Selesai') : ($next === $code ? 'Dalam proses' : 'Belum dibuka'),
            'document' => $closing->{$code.'_path'} ? route('closing.download', [$type, $item->getKey(), $code]) : null,
            'documentLabel' => $documentLabel,
        ];
    }

    $modalRequest = [
        'title' => $action['title'] ?? ($admin ? 'Detail Persetujuan Uji Terima' : 'Detail Closing'),
        'name' => $item->lop_name,
        'ihld' => $item->id_ihld ?: '—',
        'program' => $program,
        'branch' => $item->branch ?: '—',
        'requester' => $closing->requester?->name ?? '—',
        'requestedAt' => $closing->request_at?->format('d M Y H:i'),
        'approvedAt' => $closing->appointment_at?->format('d M Y H:i'),
        'approver' => $closing->approver?->name ?? '—',
        'status' => $closing->statusLabel(),
        'sla' => $sla,
        'documents' => $documents,
        'wordActions' => $wordActions->get($closing->getKey(), []),
        'reconciliationIssue' => $reconciliationIssues->get($closing->getKey()),
        'steps' => $steps,
        'action' => $action,
    ];
@endphp

<button type="button" aria-haspopup="dialog" @click="open(@js($modalRequest))"
        @class([
            'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-lg px-3 py-2 text-xs font-semibold shadow-sm transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-500',
            'bg-blue-600 text-white hover:bg-blue-700' => $action,
            'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700' => !$action,
        ])>
    <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        @if($action)
            <path d="M9 5H6a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V6a1 1 0 0 0-1-1h-3M9 5v1h6V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1zM9 13l2 2 4-4"/>
        @else
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7zm13 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0z"/>
        @endif
    </svg>
    {{ $action ? ($admin ? 'Proses' : 'Proses '.$stepLabels[$next]) : 'Lihat Detail' }}
</button>
