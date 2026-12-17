{{-- Tag <head> PWA IMPACT: manifest, ikon layar utama, dan penangkap awal
     event install. Dipakai layout Mitra, Teknisi, dan halaman login. --}}
<link rel="manifest" href="/manifest.webmanifest">
<meta name="theme-color" content="#1565D8">
<meta name="mobile-web-app-capable" content="yes">
<meta name="application-name" content="IMPACT">
<meta name="apple-mobile-web-app-title" content="IMPACT">
<link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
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
