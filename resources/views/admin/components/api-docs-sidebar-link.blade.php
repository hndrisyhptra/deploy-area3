@if(auth()->user()->role === 'superadmin')
    <a href="{{ route('api-docs') }}"
       @if(request()->routeIs('api-docs*')) aria-current="page" @endif
       class="relative flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold transition
       {{ request()->routeIs('api-docs*') ? 'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' : 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}"
       @if(isset($closeMobileSidebar) && $closeMobileSidebar) @click="sidebarOpen = false" @endif>
        @if(request()->routeIs('api-docs*'))
            <span class="absolute left-0 top-2 bottom-2 w-1 rounded-r-full bg-blue-600"></span>
        @endif

        <span class="w-8 h-8 rounded-lg bg-indigo-100 dark:bg-indigo-600/60 flex items-center justify-center" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <path d="M14 2v6h6"/>
                <path d="M8 13h8M8 17h8"/>
            </svg>
        </span>

        <span>Dokumentasi API</span>
    </a>
@endif
