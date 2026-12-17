@if(in_array(auth()->user()->role, ['superadmin', 'super_tif', 'admin_tif'], true))
    <a href="{{ route('admin.push-log') }}"
       @if(request()->routeIs('admin.push-log')) aria-current="page" @endif
       class="relative flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-semibold transition
       {{ request()->routeIs('admin.push-log') ? 'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300' : 'text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-800' }}"
       @if(isset($closeMobileSidebar) && $closeMobileSidebar) @click="sidebarOpen = false" @endif>
        @if(request()->routeIs('admin.push-log'))
            <span class="absolute left-0 top-2 bottom-2 w-1 rounded-r-full bg-blue-600"></span>
        @endif

        <span class="w-8 h-8 rounded-lg bg-amber-100 dark:bg-amber-600/60 flex items-center justify-center" aria-hidden="true">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/>
                <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>
            </svg>
        </span>

        <span>Log Push Notifikasi</span>
    </a>
@endif
