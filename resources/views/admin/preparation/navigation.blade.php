@php
    $preparationNav = auth()->user()->role === 'admin_tif'
        ? [
            ['Master ID IHLD', 'pt3.preparation.index'],
            ['Bulk Import Project', 'admin.import.pid'],
            ['OSP', 'pt3.preparation.osp'],
            ['Bulk Import BOQ', 'admin.import.boq'],
            ['Data BOQ', 'admin.data-boq'],
        ]
        : [
            ['Inbox Go Deploy', 'pt3.preparation.index'],
            ['Approval Eviden', 'admin.evidences.approval'],
        ];
@endphp

@foreach($preparationNav as [$label, $route])
    <a href="{{ route($route) }}"
       @class([
           'block rounded-lg px-3 py-2.5 text-sm font-semibold transition',
           'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => request()->routeIs($route),
           'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' => ! request()->routeIs($route),
       ])>
        {{ $label }}
    </a>
@endforeach
