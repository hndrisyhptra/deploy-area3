<aside @class([
    'w-64 flex-col border-r border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900',
    'flex h-full shadow-2xl' => $mobile,
    'sticky top-0 hidden min-h-screen shrink-0 lg:flex' => ! $mobile,
])>
    <div class="flex h-16 items-center justify-between border-b border-gray-200 px-5 dark:border-gray-800">
        <x-sidebar-brand>Admin Mitra</x-sidebar-brand>
        @if($mobile)
            <button type="button" @click="sidebarOpen = false" aria-label="Tutup menu"
                    class="h-9 w-9 rounded-xl border border-gray-200 dark:border-gray-700">
                ×
            </button>
        @endif
    </div>

    <nav class="flex-1 space-y-1 p-4" aria-label="Menu Admin Mitra">
        @php
            $dashboardActive = request()->routeIs('admin-mitra.dashboard');
            $inboxActive = request()->routeIs('admin-mitra.golive.*');
            $linkClass = 'relative flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition';
            $activeClass = 'bg-blue-50 text-blue-700 dark:bg-blue-950 dark:text-blue-300';
            $inactiveClass = 'text-gray-700 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800';
            $iconClass = 'flex h-8 w-8 shrink-0 items-center justify-center rounded-xl';
            $activeIconClass = 'bg-blue-100 text-blue-600 dark:bg-blue-600/60 dark:text-blue-300';
            $inactiveIconClass = 'bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400';
        @endphp
        <a href="{{ route('admin-mitra.dashboard') }}" @if($dashboardActive) aria-current="page" @endif
           class="{{ $linkClass }} {{ $dashboardActive ? $activeClass : $inactiveClass }}">
            @if($dashboardActive)
                <span class="absolute bottom-2 left-0 top-2 w-1 rounded-r-full bg-blue-600"></span>
            @endif
            <span class="{{ $iconClass }} {{ $dashboardActive ? $activeIconClass : $inactiveIconClass }}">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 15l3-3 3 3 5-6" />
                </svg>
            </span>
            <span>Dashboard</span>
        </a>
        <a href="{{ route('admin-mitra.golive.index') }}" @if($inboxActive) aria-current="{{ request()->routeIs('admin-mitra.golive.index') ? 'page' : 'true' }}" @endif
           class="{{ $linkClass }} {{ $inboxActive ? $activeClass : $inactiveClass }}">
            @if($inboxActive)
                <span class="absolute bottom-2 left-0 top-2 w-1 rounded-r-full bg-blue-600"></span>
            @endif
            <span class="{{ $iconClass }} {{ $inboxActive ? $activeIconClass : $inactiveIconClass }}">
                <svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M22 12h-6l-2 3h-4l-2-3H2" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z" />
                </svg>
            </span>
            <span class="flex flex-1 items-center justify-between gap-2">
                <span>Inbox</span>
                <span class="shrink-0 rounded-full bg-blue-200 px-2 py-0.5 text-[10px] text-blue-800">PT 3</span>
            </span>
        </a>
    </nav>

    @if(filled(auth()->user()->mitra_name))
        <div class="border-t border-gray-200 p-4 dark:border-gray-800">
            <p class="break-words rounded-xl border border-gray-200 bg-gray-50 px-3 py-2 text-xs font-bold text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
                {{ auth()->user()->mitra_name }}
            </p>
        </div>
    @endif
</aside>
