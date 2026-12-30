<!DOCTYPE html>
<html lang="id" x-data="{ sidebarOpen: false, darkMode: localStorage.getItem('darkMode') === 'true' }"
      x-init="$watch('darkMode', value => localStorage.setItem('darkMode', value))"
      :class="{ 'dark': darkMode }">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <x-app-favicon />
    
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name') }} - {{ ($adminMitraPortal ?? false) ? 'Admin Mitra' : 'SDI' }}</title>

    {{-- PWA + push notification (eskalasi SLA L2–L4 untuk akun kantor). --}}
    <x-pwa-head />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-gray-100 text-gray-800 dark:bg-gray-950 dark:text-gray-100">

<div class="min-h-screen flex">

    {{-- Desktop Sidebar Khusus SDI --}}
    @if($adminMitraPortal ?? false)
        @include('admin-mitra.sidebar', ['mobile' => false])
    @else
        @include('sdi.components.sidebar')
    @endif

    {{-- Mobile Overlay --}}
    <div x-show="sidebarOpen"
         style="display: none;"
         x-transition.opacity
         @click="sidebarOpen = false"
         class="fixed inset-0 bg-black/40 z-40 lg:hidden">
    </div>

    {{-- Mobile Sidebar Khusus SDI --}}
    <div x-show="sidebarOpen"
         x-transition
         style="display: none;"
         id="portal-mobile-sidebar"
         @keydown.escape.window="sidebarOpen = false"
         class="fixed inset-y-0 left-0 z-50 w-64 lg:hidden">
        @if($adminMitraPortal ?? false)
            @include('admin-mitra.sidebar', ['mobile' => true])
        @else
            @include('sdi.components.sidebar-mobile')
        @endif
    </div>

    {{-- Main Content --}}
    <div class="flex-1 min-w-0 flex flex-col">

        {{-- Topbar Khusus SDI --}}
        @include('sdi.components.topbar')

        <main class="p-4 lg:p-6">
            
            <x-toast />

            @yield('content')
            
        </main>

    </div>

</div>

@stack('scripts')

</body>
</html>
