@php
    $menus = [[
        'label' => 'Dashboard', 'icon' => 'dashboard',
        'url' => route('dashboard'), 'active' => request()->routeIs('dashboard'),
    ]];

    if (auth()->user()->role === 'admin_tif') {
        $menus[] = [
            'label' => 'Project', 'icon' => 'project',
            'active' => request()->routeIs('program.*'),
            'partial' => 'partials.project-menu-links',
        ];
        $menus[] = [
            'label' => 'Monitoring Assign', 'icon' => 'assignment',
            'url' => route('monitoring-assign.index'), 'active' => request()->routeIs('monitoring-assign.*'),
        ];
        $menus[] = [
            'label' => 'Req Uji Terima', 'icon' => 'inbox',
            'url' => route('closing.admin.index'), 'active' => request()->routeIs('closing.*'),
        ];
        $menus[] = [
            'label' => 'Bulk Import Data', 'icon' => 'import',
            'items' => [
                ['Bulk Import Project', route('admin.import.pid'), request()->routeIs('admin.import.pid*')],
                ['Bulk Import BOQ', route('admin.import.boq'), request()->routeIs('admin.import.boq*')],
            ],
        ];
        $menus[] = [
            'label' => 'Master Data', 'icon' => 'data',
            'items' => [
                ['Data ID IHLD', route('admin.data-ihld'), request()->routeIs('admin.data-ihld*', 'pt3.preparation.show')],
                ['Data BOQ', route('admin.data-boq'), request()->routeIs('admin.data-boq*')],
            ],
        ];
    } else {
        $inboxActive = request()->routeIs('pt3.preparation.index', 'pt3.preparation.show', 'pt3.preparation.view-kml');
        $category = request()->routeIs('pt3.preparation.index') ? request()->query('category') : 'internal';
        $menus[] = [
            'label' => 'Inbox', 'icon' => 'inbox',
            'items' => [
                ['PT 3', route('pt3.preparation.index'), $inboxActive && !in_array($category, ['pt2', 'pt2_untsel'], true)],
                ['PT 2', route('pt3.preparation.index', ['category' => 'pt2']), $inboxActive && $category === 'pt2'],
                ['PT 2 UNTSEL', route('pt3.preparation.index', ['category' => 'pt2_untsel']), $inboxActive && $category === 'pt2_untsel'],
            ],
        ];
        $menus[] = [
            'label' => 'Approval Eviden', 'icon' => 'approval',
            'url' => route('admin.evidences.approval'), 'active' => request()->routeIs('admin.evidences.*'),
        ];
        $menus[] = [
            'label' => 'Closing CT, UT & LACT', 'icon' => 'approval',
            'url' => route('closing.waspang.index'), 'active' => request()->routeIs('closing.*'),
        ];
    }
    $resultFileKind = request()->routeIs('result-files.*') ? request()->route('kind') : null;
    $menus[] = [
        'label' => 'Result File', 'icon' => 'result-file',
        'items' => [
            ['Berkas BAUT', route('result-files.index', 'baut'), $resultFileKind === 'baut'],
            ['Berkas LACT', route('result-files.index', 'lact'), $resultFileKind === 'lact'],
        ],
    ];
@endphp

@foreach($menus as $menu)
    @php
        $active = $menu['active'] ?? in_array(true, array_column($menu['items'] ?? [], 2), true);
        $row = 'relative flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left text-sm font-semibold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-500 '
            . ($active ? 'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300'
                       : 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800');
    @endphp

    @if(isset($menu['url']))
        <a href="{{ $menu['url'] }}" class="{{ $row }}" @if($active) aria-current="page" @endif>
            @include('admin.preparation.navigation-label')
        </a>
    @else
        <details class="group" @if($active) open @endif>
            <summary class="{{ $row }} cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                @include('admin.preparation.navigation-label')
                <svg aria-hidden="true" class="ml-auto h-4 w-4 shrink-0 transition-transform group-open:rotate-180"
                     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m6 9 6 6 6-6"/>
                </svg>
            </summary>
            <div class="ml-5 mt-1 space-y-1 border-l border-gray-200 pl-3 dark:border-gray-700">
                @if(isset($menu['partial']))
                    @include($menu['partial'])
                @else
                    @foreach($menu['items'] as [$label, $url, $selected])
                        <a href="{{ $url }}" @if($selected) aria-current="page" @endif
                           @class([
                               'flex items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-blue-500',
                               'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' => $selected,
                               'text-gray-600 hover:bg-gray-100 dark:text-gray-400 dark:hover:bg-gray-800' => !$selected,
                           ])>
                            <span aria-hidden="true" class="h-1.5 w-1.5 shrink-0 rounded-full bg-blue-500"></span>
                            {{ $label }}
                        </a>
                    @endforeach
                @endif
            </div>
        </details>
    @endif
    @if($loop->first)
        @include('approval-center.partials.sidebar-link')
    @endif
@endforeach
