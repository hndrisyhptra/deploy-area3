@extends('layouts.admin')

@section('content')
@php($programRoute = $programRoute ?? 'program.osp')

{{-- Header --}}
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
    <div>
        <h1 class="text-xl font-bold text-gray-900 dark:text-white">Project {{ $programName }}</h1>
    </div>
    <!-- <div class="flex gap-2">
        <button type="button" onclick="openImportModal()" class="h-10 px-4 inline-flex items-center justify-center rounded-lg border border-gray-300 dark:border-gray-700 text-sm font-semibold hover:bg-gray-50 dark:hover:bg-gray-800">Import CSV</button>
        <button type="button" onclick="openProjectModal('OSP')" class="h-10 px-4 inline-flex items-center justify-center rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold">+ LOP OSP Baru</button>
    </div> -->
</div>

{{-- Search & Filter --}}
<div class="bg-white dark:bg-gray-900 rounded-lg border border-gray-200 dark:border-gray-800 p-4 mb-6 shadow-sm">
    <form method="GET" action="{{ route($programRoute) }}" class="space-y-4">
        <div class="flex flex-col lg:flex-row gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari ID IHLD, project, STO, atau branch..." class="flex-1 h-11 rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-950 text-sm focus:ring-blue-500 focus:border-blue-500 px-4">
            <button class="h-11 px-6 rounded-lg bg-blue-700 hover:bg-blue-800 text-white text-sm font-bold">Cari</button>
            <a href="{{ route($programRoute) }}" class="h-11 px-5 inline-flex items-center justify-center rounded-lg border border-gray-300 text-sm font-bold hover:bg-gray-100">Reset</a>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-1 gap-3">
            <div>
                <label class="block text-xs font-black uppercase tracking-wide text-gray-400 mb-1">Branch</label>
                <select name="branch" onchange="this.form.submit()" class="w-full h-11 rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-950 text-sm px-4">
                    <option value="">Semua Branch</option>
                    @foreach($branches as $branch)
                        <option value="{{ $branch }}" {{ request('branch') == $branch ? 'selected' : '' }}>{{ $branch }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </form>
</div>

{{-- Include Tabel Utama (Dibuat reusable) --}}
@include('admin.program.partials.table', ['projects' => $projects, 'programName' => $programName])
@if(request()->routeIs('program.pt3') && auth()->user()->role === 'superadmin')
    @include('admin.preparation.action-modal')
@endif
@include('admin.projects.partials.modals')
@include('admin.projects.modals.boq-modal')
@include('admin.projects.partials.scripts')

@endsection
