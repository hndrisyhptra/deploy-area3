<!DOCTYPE html>
<html lang="en" x-data="{ sidebarOpen: false, darkMode: localStorage.getItem('darkMode') === 'true' }"
      x-init="$watch('darkMode', value => localStorage.setItem('darkMode', value))"
      :class="{ 'dark': darkMode }">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-app-favicon />
    

    <title>{{ config('app.name') }}</title>

    {{-- PWA + push notification (eskalasi SLA L2–L4 untuk akun kantor). --}}
    <x-pwa-head />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
    @stack('head-scripts')
</head>

<body class="bg-gray-100 text-gray-800 dark:bg-gray-950 dark:text-gray-100">

<div class="min-h-screen flex">

    {{-- Desktop Sidebar --}}
    @include('admin.components.sidebar')

    {{-- Mobile Overlay --}}
    <div x-show="sidebarOpen"
         x-transition.opacity
         style="display: none;"
         @click="sidebarOpen = false"
         class="fixed inset-0 bg-black/40 z-40 lg:hidden">
    </div>

    {{-- Mobile Sidebar --}}
    <div id="mobile-sidebar" x-show="sidebarOpen"
         x-transition
         style="display: none;"
         @keydown.escape.window="sidebarOpen = false"
         class="fixed inset-y-0 left-0 z-50 w-64 lg:hidden">
        @include('admin.components.sidebar-mobile')
    </div>

    {{-- Main --}}
    <div class="flex-1 min-w-0 flex flex-col">

        @include('admin.components.topbar')

        <main class="p-4 lg:p-6">
            
            <x-toast />

            @yield('content')
        </main>

    </div>

</div>

@stack('vendor-scripts')
@stack('scripts')

</body>
</html>
