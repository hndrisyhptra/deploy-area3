@php
    $preparationNav = auth()->user()->role === 'admin_tif'
        ? [
            ['Data ID IHLD', 'admin.data-ihld'],
            ['Bulk Import Project', 'admin.import.pid'],
            ['Bulk Import BOQ', 'admin.import.boq'],
            ['Data BOQ', 'admin.data-boq'],
        ]
        : [
            ['Inbox Waspang TIF', 'pt3.preparation.index'],
            ['Approval Eviden', 'admin.evidences.approval'],
        ];
@endphp

@if(in_array(auth()->user()->role, ['admin_tif', 'waspang_tif'], true))
    <a href="{{ route('dashboard') }}" @if(request()->routeIs('dashboard')) aria-current="page" @endif
       @class([
           'block rounded-lg px-3 py-2.5 text-sm font-semibold transition',
           'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => request()->routeIs('dashboard'),
           'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' => ! request()->routeIs('dashboard'),
       ])>
        Dashboard
    </a>
@endif

@if(auth()->user()->role === 'admin_tif')
    <div class="space-y-1" x-data="{ open: @js(request()->routeIs('program.pt3', 'program.pt2', 'program.pt2-untsel')) }">
        <button type="button" @click="open = !open" :aria-expanded="open.toString()"
                class="w-full rounded-lg px-3 py-2.5 text-left text-sm font-semibold text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800">
            Project
        </button>
        <div x-show="open" class="ml-5 border-l border-gray-200 pl-3 dark:border-gray-700">
            @include('partials.project-menu-links')
        </div>
    </div>
@endif

@foreach($preparationNav as [$label, $route])
    @php($active = request()->routeIs($route, $route.'.show') || ($route === 'admin.data-ihld' && request()->routeIs('pt3.preparation.show')))
    <a href="{{ route($route) }}"
       @class([
           'block rounded-lg px-3 py-2.5 text-sm font-semibold transition',
           'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => $active,
           'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' => ! $active,
       ])>
        {{ $label }}
    </a>
@endforeach
