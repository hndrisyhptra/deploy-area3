<!DOCTYPE html>
{{--
    Permintaan user: versi mode dark utk halaman Inbox Waspang. State
    darkMode ditaruh di <html> di sini (bukan per-halaman) -- pola SAMA
    persis dgn layouts/admin.blade.php -- supaya persisten (localStorage)
    & bisa dipakai/di-toggle dari HALAMAN MANAPUN di bawah layout ini,
    bukan cuma Inbox (kelas dark: di halaman lain yang belum ditambahkan
    cukup tidak berefek, aman/tidak breaking).
--}}
<html lang="id" class="h-full"
      x-data="{ darkMode: localStorage.getItem('darkMode') === 'true' }"
      x-init="$watch('darkMode', value => localStorage.setItem('darkMode', value))"
      :class="{ 'dark': darkMode }">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    
    <title>{{ config('app.name') }} - Mitra Mobile</title>
    <x-app-favicon />
    <x-pwa-head />
    {{-- Eviden foto wajib diambil langsung dari kamera aplikasi (resources/js/live-camera.js). --}}
    <meta name="impact-live-camera" content="required">
    {{-- Antrean eviden offline: foto & unggahan disimpan di HP dulu, dikirim saat online. --}}
    <meta name="impact-user" content="{{ auth()->id() }}">
    <script src="/pwa/evidence-store.js?v={{ @filemtime(public_path('pwa/evidence-store.js')) }}"></script>
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    {{-- Stage 4d: TomSelect -- dipakai picker designator "+ Tambah Item BOQ"
         di sub-step Survey (resources/views/waspang/show.blade.php), versi &
         sumber CDN SAMA dgn yg sudah dipakai admin/pm/sdi (lihat
         layouts/admin.blade.php) supaya konsisten 1 keluarga. --}}
    <link href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>

    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            -webkit-tap-highlight-color: transparent;
        }
    </style>

    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/evidence-queue.js', 'resources/js/live-camera.js'])
</head>
<body class="bg-[#F8FAFC] dark:bg-slate-950 text-slate-900 dark:text-slate-100 min-h-full antialiased selection:bg-blue-500 selection:text-white transition-colors">

    {{-- Main Mobile Container Wrapper (Stage 4b redesign: palet fresh
         indigo/blue, tetap 1 keluarga desain dgn admin/PM) --}}
    <main class="relative min-h-screen max-w-md mx-auto bg-[#F8FAFC] dark:bg-slate-950 shadow-2xl shadow-slate-900/10 dark:shadow-black/40 border-x border-slate-200/60 dark:border-slate-800 transition-colors">

        {{-- Flash Session Toast/Alert Bawaan (Jika Ada) --}}
        @if(session('success'))
            <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 3000)"
                 class="fixed top-4 inset-x-4 max-w-sm mx-auto z-50 bg-emerald-600 text-white p-3.5 rounded-2xl text-xs font-bold shadow-lg shadow-emerald-900/20 flex items-center gap-2 animate-fade-in">
                <i class="fa-solid fa-circle-check text-base"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(session('error'))
            <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 3000)"
                 class="fixed top-4 inset-x-4 max-w-sm mx-auto z-50 bg-red-600 text-white p-3.5 rounded-2xl text-xs font-bold shadow-lg shadow-red-900/20 flex items-center gap-2 animate-fade-in">
                <i class="fa-solid fa-circle-xmark text-base"></i>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        @if(session('warning'))
            <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 5000)"
                 class="fixed top-4 inset-x-4 max-w-sm mx-auto z-50 bg-amber-500 text-white p-3.5 rounded-2xl text-xs font-bold shadow-lg shadow-amber-900/20 flex items-center gap-2 animate-fade-in">
                <i class="fa-solid fa-triangle-exclamation text-base"></i>
                <span>{{ session('warning') }}</span>
            </div>
        @endif
        @error('file')
            <p role="alert" class="mx-4 mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-200">{{ $message }}</p>
        @enderror
        @error('photos.*')
            <p role="alert" class="mx-4 mt-3 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-200">{{ $message }}</p>
        @enderror

        {{-- Konten Utama Halaman Step Lapangan --}}
        @yield('content')

    </main>

    {{-- Script JavaScript Penampung Utama (Untuk SweetAlert2 & JQuery Global) --}}
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script>
        async function evidenceUploadError(response) {
            if (response.status === 413) {
                return 'Ukuran total berkas melebihi batas server. Kurangi jumlah foto per unggahan.';
            }
            if (response.status === 401 || response.status === 419) {
                return 'Sesi halaman telah berakhir. Muat ulang halaman atau login kembali.';
            }
            if (response.status === 422 || response.status === 403) {
                const result = await response.json().catch(() => null);
                const validationMessage = result?.errors ? Object.values(result.errors).flat()[0] : null;
                return validationMessage || result?.message || 'Periksa kembali eviden dan akses tahap ini.';
            }

            return 'Server belum dapat menyimpan eviden. Silakan coba lagi.';
        }
    </script>
    
    {{-- Tempat menyuntikkan script SweetAlert2 dari instalasi.blade --}}
    @yield('scripts')

</body>
</html>
