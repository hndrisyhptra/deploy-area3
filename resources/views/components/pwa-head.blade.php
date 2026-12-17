{{-- Tag <head> PWA IMPACT: manifest, ikon layar utama, dan penangkap awal
     event install. Dipakai layout Mitra, Teknisi, dan halaman login. --}}
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#1565D8">
<meta name="mobile-web-app-capable" content="yes">
<meta name="application-name" content="IMPACT">
<meta name="apple-mobile-web-app-title" content="IMPACT">
<link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
@auth
    @if(config('push.firebase.api_key') && config('push.firebase.vapid_public_key') && config('push.firebase.project_id'))
        {{-- Konfigurasi web Firebase (nilai publik) untuk push notification. --}}
        @php
            $impactPushConfig = [
                'apiKey' => config('push.firebase.api_key'),
                'projectId' => config('push.firebase.project_id'),
                'messagingSenderId' => config('push.firebase.messaging_sender_id'),
                'appId' => config('push.firebase.app_id'),
                'vapidKey' => config('push.firebase.vapid_public_key'),
                // Izin notifikasi wajib untuk role penerima tugas/eskalasi.
                'required' => config('push.enabled') && in_array(auth()->user()->role, (array) config('push.required_roles', []), true),
                'logoutUrl' => route('logout'),
            ];
        @endphp
        <script>window.__impactPush = @json($impactPushConfig);</script>
    @endif
@endauth
<script>
    window.__impactPwa = window.__impactPwa || { prompt: null, installed: false };
    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        window.__impactPwa.prompt = event;
        window.dispatchEvent(new CustomEvent('impact:pwa-installable'));
    });
    window.addEventListener('appinstalled', function () {
        window.__impactPwa.prompt = null;
        window.__impactPwa.installed = true;
        window.dispatchEvent(new CustomEvent('impact:pwa-installed'));
    });
</script>
