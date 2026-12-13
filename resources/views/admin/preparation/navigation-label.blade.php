@if($active)
    <span aria-hidden="true" class="absolute inset-y-2 left-0 w-1 rounded-r-full bg-blue-600"></span>
@endif
<span aria-hidden="true"
      @class([
          'flex h-8 w-8 shrink-0 items-center justify-center rounded-lg',
          'bg-indigo-100 text-indigo-700 dark:bg-indigo-600/40 dark:text-indigo-200' => $menu['icon'] === 'data',
          'bg-blue-100 text-blue-700 dark:bg-blue-600/60 dark:text-blue-100' => $menu['icon'] !== 'data',
      ])>
    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
        @switch($menu['icon'])
            @case('dashboard')
                <rect width="7" height="9" x="3" y="3" rx="1"/>
                <rect width="7" height="5" x="14" y="3" rx="1"/>
                <rect width="7" height="9" x="14" y="12" rx="1"/>
                <rect width="7" height="5" x="3" y="16" rx="1"/>
                @break
            @case('project')
                <path d="M4 19.5V4.5A2.5 2.5 0 0 1 6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5ZM8 7h8m-8 4h8m-8 4h5"/>
                @break
            @case('import')
                <path d="M12 3v12m-5-5 5 5 5-5M5 21h14"/>
                @break
            @case('data')
                <path d="M20 5a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H9a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h2.5a1.5 1.5 0 0 1 1.2.6l.6.8a1.5 1.5 0 0 0 1.2.6zM3 8.268a2 2 0 0 0-1 1.738V19a2 2 0 0 0 2 2h11a2 2 0 0 0 1.732-1"/>
                @break
            @case('inbox')
                <path d="M22 12h-6l-2 3h-4l-2-3H2m3.45-6.89L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>
                @break
            @case('approval')
                <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2m1 10 2 2 4-4"/>
                <rect width="8" height="4" x="8" y="2" rx="1"/>
                @break
            @case('assignment')
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m14-10 2 2 4-4"/>
                <circle cx="9" cy="7" r="4"/>
                @break
            @case('result-file')
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Zm0 0v6h6m-8 3v6m-3-3 3 3 3-3"/>
                @break
        @endswitch
    </svg>
</span>
<span>{{ $menu['label'] }}</span>
