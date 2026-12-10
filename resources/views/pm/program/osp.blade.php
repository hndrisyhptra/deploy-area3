@extends('layouts.pm')

@section('content')
@php($programRoute = $programRoute ?? 'program.osp')

<div x-data="pmProjectDetailModal()">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Project {{ $programName }}</h1>
        </div>
    </div>

    @include('pm.program.partials.filters', [
        'routeName' => $programRoute,
        'exportRouteName' => $programRoute.'.export',
    ])

    @include('pm.program.partials.table', ['projects' => $projects, 'programName' => $programName])

    @include('pm.program.partials.detail-modal')

    {{-- Revisi (permintaan user): modal BARU "Review BOQ" khusus role tif --}}
    @include('pm.program.partials.boq-compare-modal')

</div>

@endsection
