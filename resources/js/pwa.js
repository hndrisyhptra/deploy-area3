// PWA IMPACT: registrasi service worker dan tombol "Install Aplikasi".
//
// Event `beforeinstallprompt` ditangkap lebih awal oleh skrip inline di
// <x-pwa-head /> (window.__impactPwa), karena event ini bisa muncul sebelum
// bundle Vite selesai dimuat. Komponen Alpine `pwaInstall` membaca state itu.

const BANNER_DISMISS_KEY = 'impact.pwa.bannerDismissedAt';
const BANNER_SNOOZE_MS = 7 * 24 * 60 * 60 * 1000;

export function isStandalone() {
    return window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

export function detectPlatform() {
    const ua = navigator.userAgent || '';
    if (/iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1)) return 'ios';
    if (/android/i.test(ua)) return 'android';
    return 'desktop';
}

export function registerServiceWorker() {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) return;
    if (!document.querySelector('link[rel="manifest"]')) return;

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' }).catch((error) => {
            console.warn('Service worker IMPACT gagal didaftarkan:', error);
        });
    });
}

function bannerSnoozed() {
    const dismissedAt = Number(localStorage.getItem(BANNER_DISMISS_KEY) || 0);
    return dismissedAt > 0 && Date.now() - dismissedAt < BANNER_SNOOZE_MS;
}

export function pwaInstall(variant = 'button') {
    return {
        variant,
        platform: detectPlatform(),
        installed: isStandalone() || !!window.__impactPwa?.installed,
        canPrompt: !!window.__impactPwa?.prompt,
        dismissed: variant === 'banner' && bannerSnoozed(),
        helpOpen: false,

        init() {
            window.addEventListener('impact:pwa-installable', () => { this.canPrompt = true; });
            window.addEventListener('impact:pwa-installed', () => {
                this.installed = true;
                this.canPrompt = false;
                this.helpOpen = false;
            });
        },

        get visible() {
            if (this.installed || this.dismissed) return false;
            // Desktop hanya ditawari bila browser benar-benar mendukung prompt.
            return this.canPrompt || this.platform !== 'desktop';
        },

        async install() {
            const deferred = window.__impactPwa?.prompt;
            if (!deferred) {
                this.helpOpen = true;
                return;
            }
            deferred.prompt();
            const choice = await deferred.userChoice.catch(() => null);
            window.__impactPwa.prompt = null;
            this.canPrompt = false;
            if (choice?.outcome === 'accepted') this.installed = true;
        },

        dismiss() {
            localStorage.setItem(BANNER_DISMISS_KEY, String(Date.now()));
            this.dismissed = true;
        },
    };
}
