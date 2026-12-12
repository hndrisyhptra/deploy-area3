@extends('admin.evidences.partials.review-layout')

@section('review-content')
@php
    $reviewData = $mobileReview ?? [];
    if (isset($savedLabeling)) {
        $reviewData['labeling'] = $savedLabeling;
    }
    $review = new \App\View\Pt3ExecutionReview($evidences, $reviewData);
    $referenceLabel = data_get($materialSource, 'source') === 'survey_round'
        ? 'BOQ Survey Tahap '.data_get($materialSource, 'round.round_number')
        : 'BOQ Plan';
    [$heading, $description, $statusKey] = match ($step) {
        'preparation' => ['Step 1 — Persiapan Instalasi', 'Review Material Delivery dan Material on Site yang diunggah oleh Mitra.', 'persiapan_instalasi'],
        'installation' => ['Step 2 — Instalasi', 'Acuan item pekerjaan dari '.$referenceLabel.'.', 'instalasi'],
        'labeling' => ['Step 4 — Finishing · Pelabelan', 'Acuan item pekerjaan dari '.$referenceLabel.'.', 'finishing'],
    };
    $stageState = $stepperStates[$statusKey];
    $card = 'rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $muted = 'text-sm text-slate-600 dark:text-slate-400';
@endphp

    <x-approval-stage-card
        :heading="$heading"
        :description="$description"
        :status="\App\View\Pt3ExecutionReview::stepperStatusLabel($stageState)"
        :complete="$stageState === 'approved'"
    />

    @include('admin.evidences.go-deploy.'.$step)
@endsection
