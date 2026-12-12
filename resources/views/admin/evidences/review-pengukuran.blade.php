@extends('admin.evidences.partials.review-layout')

@section('review-content')

@php
    $requirements = [
        [
            'number' => 1,
            'title' => 'Eviden OTDR',
            'type' => 'otdr',
            'description' => 'Review foto hasil pengukuran kabel menggunakan OTDR.',
        ],
        [
            'number' => 2,
            'title' => 'File (.SOR)',
            'type' => 'file_sor',
            'description' => 'Review file mentah berformat .sor dari alat ukur.',
        ],
        [
            'number' => 3,
            'title' => 'Eviden OPM',
            'type' => 'opm',
            'description' => 'Review foto hasil pengukuran power optic menggunakan OPM.',
        ],
        [
            'number' => 4,
            'title' => 'Eviden Kedalaman Galian',
            'type' => 'kedalaman',
            'description' => 'Review foto kedalaman galian jika pekerjaan menggunakan jalur tanam.',
        ],
        [
            'number' => 5,
            'title' => 'Eviden Pengukuran Lainnya',
            'type' => 'eviden_lainnya',
            'description' => 'Review foto hasil pengukuran lainnya.',
        ],
    ];

    $approvedCount = 0;

    // Sumber item memakai nama kanonik LopMeasurementCheck. Query eviden
    // tetap menerima alias lama agar upload sebelum refactor tidak hilang.
    $measurementChecksByKey = $project->lop
        ? \App\Models\LopMeasurementCheck::where('lop_id', $project->lop->id_lop)->get()->keyBy('item_key')
        : collect();

    foreach ($requirements as $req) {
        $items = $project->evidences
            ->where('stage', 'pengukuran')
            ->whereIn('evidence_type', \App\Models\LopMeasurementCheck::evidenceTypesFor($req['type']));
        $isNotApplicable = (bool) ($measurementChecksByKey[$req['type']]->is_not_applicable ?? false);

        if (($items->isNotEmpty() && $items->every(fn ($item) => $item->status === 'approved'))
            || ($items->isEmpty() && $isNotApplicable)) {
            $approvedCount++;
        }
    }

    $pengukuranCompleted = $approvedCount >= count($requirements);
    $isWaspangTif = auth()->user()?->role === 'waspang_tif';
@endphp

    <x-approval-stage-card
        :heading="'Step '.($isWaspangTif ? 3 : 4).' — Pengukuran'"
        description="Review eviden OTDR, File SOR, OPM, Kedalaman Galian, dan Pengukuran Lainnya"
        :status="$approvedCount.'/'.count($requirements).' Selesai'"
        :complete="$pengukuranCompleted"
    />

    {{-- REVIEW LIST MENGGUNAKAN KOMPONEN REVIEW-ITEM --}}
    <div class="space-y-4">
        @foreach($requirements as $req)
            @php
                $items = $project->evidences
                    ->where('stage', 'pengukuran')
                    ->whereIn('evidence_type', \App\Models\LopMeasurementCheck::evidenceTypesFor($req['type']))
                    ->sortByDesc('created_at');

                $isNotApplicable = (bool) ($measurementChecksByKey[$req['type']]->is_not_applicable ?? false);
            @endphp

            @include('admin.evidences.partials.review-item', [
                'number' => $req['number'],
                'title' => $req['title'],
                'description' => $req['description'],
                'items' => $items,
                'type' => $req['type'],
                'isNotApplicable' => $isNotApplicable,
            ])
        @endforeach
    </div>

    @include('admin.evidences.partials.review-navigation', [
        'previous' => [route('admin.evidences.review.instalasi', $project->id_project), 'Instalasi'],
        'next' => [route('admin.evidences.review.finishing', $project->id_project), 'Finishing'],
    ])

@endsection
