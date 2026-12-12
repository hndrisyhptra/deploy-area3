@extends('layouts.admin')

@section('content')
    <div class="mx-auto max-w-4xl space-y-4">
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">Approval Eviden</h1>

        @include('admin.evidences.partials.stepper')

        @yield('review-content')
    </div>

    @yield('review-scripts')
@endsection
