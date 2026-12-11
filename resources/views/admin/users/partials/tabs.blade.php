<nav aria-label="User Management" class="flex gap-1 border-b border-gray-200 dark:border-gray-800">
    @php
        $tabs = ['admin.users.index' => 'Daftar User', 'admin.users.roles.index' => 'Role Akses'];
    @endphp
    @foreach($tabs as $route => $label)
        <a href="{{ route($route) }}"
           @if(request()->routeIs($route)) aria-current="page" @endif
           class="-mb-px rounded-t-lg border-b-2 px-4 py-2.5 text-sm font-semibold transition
               {{ request()->routeIs($route) ? 'border-blue-600 text-blue-700 dark:text-blue-300' : 'border-transparent text-gray-600 hover:bg-gray-50 dark:text-gray-400 dark:hover:bg-gray-800' }}">
            {{ $label }}
        </a>
    @endforeach
</nav>
