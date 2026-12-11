@extends($adminTif ? 'layouts.admin' : 'layouts.pm')

@section('content')

<div @unless($adminTif) x-data="pmPt2DetailModal()" @endunless>

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Project {{ $programName }}</h1>
        </div>
    </div>

    @include('pm.program.partials.filters', [
        'routeName' => $programRoute,
        'exportRouteName' => $adminTif ? null : $programRoute.'.export',
    ])

    @include('pm.program.partials.pt2-table', ['lops' => $lops, 'programName' => $programName, 'statusOptions' => $statusOptions])

    @if($adminTif)
        @include('admin.preparation.action-modal', ['wide' => true])
    @else
        @include('pm.program.partials.pt2-detail-modal')
    @endif

</div>

@endsection
