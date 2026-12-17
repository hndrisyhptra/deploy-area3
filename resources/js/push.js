// Push notification IMPACT (Firebase Cloud Messaging, Web Push).
//
// - SDK Firebase dimuat dinamis hanya saat dibutuhkan (tombol Aktifkan atau
//   sinkron token), agar halaman lain tidak bertambah berat.
// - Notifikasi ditampilkan oleh service worker IMPACT (public/sw.js), jadi
//   pesan tetap muncul walau aplikasi ditutup.
// - Token perangkat didaftarkan ke server (/pwa/push/devices) dan dicabut
//   saat logout agar HP bersama tidak menerima notifikasi akun lain.

import { detectPlatform, isStandalone } from './pwa';

const TOKEN_KEY = 'impact.push.token';
const SYNC_KEY = 'impact.push.syncedAt';
const BANNER_KEY = 'impact.push.bannerDismissedAt';
const RESYNC_MS = 24 * 60 * 60 * 1000;
const BANNER_SNOOZE_MS = 3 * 24 * 60 * 60 * 1000;

const config = () => window.__impactPush || null;

function supportsPush() {
    return 'Notification' in window && 'serviceWorker' in navigator && 'PushManager' in window && window.isSecureContext;
}

async function loadMessaging() {
    const cfg = config();
    if (!cfg) return null;
    const [{ initializeApp, getApps }, messagingModule] = await Promise.all([import('firebase/app'), import('firebase/messaging')]);
    if (!(await messagingModule.isSupported())) return null;
    const app = getApps()[0] || initializeApp({
        apiKey: cfg.apiKey,
        projectId: cfg.projectId,
        messagingSenderId: cfg.messagingSenderId,
        appId: cfg.appId,
    });
    return { module: messagingModule, messaging: messagingModule.getMessaging(app) };
}

async function serviceWorker() {
    const existing = await navigator.serviceWorker.getRegistration('/');
    if (existing) return existing;
    return navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' });
}

async function csrfToken() {
    const response = await fetch('/pwa/session', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Sesi login berakhir. Silakan login ulang.');
    return (await response.json()).csrf_token;
}

async function jsonRequest(method, url, body) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': await csrfToken() },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || `Server menolak (HTTP ${response.status}).`);
    return data;
}

export async function registerDevice() {
    const firebase = await loadMessaging();
    if (!firebase) throw new Error('Browser ini belum mendukung notifikasi push.');
    const registration = await serviceWorker();
    await navigator.serviceWorker.ready;
    const token = await firebase.module.getToken(firebase.messaging, {
        vapidKey: config().vapidKey,
        serviceWorkerRegistration: registration,
    });
    if (!token) throw new Error('Token notifikasi tidak didapat. Coba lagi.');
    await jsonRequest('POST', '/pwa/push/devices', { token, platform: detectPlatform(), standalone: isStandalone() });
    localStorage.setItem(TOKEN_KEY, token);
    localStorage.setItem(SYNC_KEY, String(Date.now()));
    return token;
}

export async function unregisterDevice() {
    const token = localStorage.getItem(TOKEN_KEY);
    if (!token) return;
    await jsonRequest('DELETE', '/pwa/push/devices', { token });
    localStorage.removeItem(TOKEN_KEY);
}

/** Perbarui token secara diam-diam (rotasi token, akun lain di HP yang sama). */
function backgroundResync() {
    if (!config() || !supportsPush() || Notification.permission !== 'granted') return;
    const last = Number(localStorage.getItem(SYNC_KEY) || 0);
    if (localStorage.getItem(TOKEN_KEY) && Date.now() - last < RESYNC_MS) return;
    setTimeout(() => registerDevice().catch((error) => console.warn('Sinkron token push gagal:', error.message)), 3000);
}

/** Saat logout: cabut token perangkat ini dari akun yang keluar. */
function installLogoutHook() {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (!/\/logout$/.test(new URL(form.action, window.location.href).pathname)) return;
        const token = localStorage.getItem(TOKEN_KEY);
        const csrf = form.querySelector('input[name="_token"]')?.value;
        if (!token || !csrf) return;
        localStorage.removeItem(TOKEN_KEY);
        localStorage.removeItem(SYNC_KEY);
        fetch('/pwa/push/devices', {
            method: 'DELETE',
            keepalive: true,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ token }),
        }).catch(() => {});
    }, true);
}

export function initPush() {
    if (!config()) return;
    installLogoutHook();
    backgroundResync();
}

/** Komponen Alpine: tombol aktifkan/matikan/uji notifikasi. */
export function pushToggle(variant = 'row') {
    return {
        variant,
        configured: !!config(),
        supported: supportsPush(),
        needsInstall: detectPlatform() === 'ios' && !isStandalone(),
        permission: 'Notification' in window ? Notification.permission : 'unsupported',
        active: !!localStorage.getItem(TOKEN_KEY),
        busy: false,
        message: '',
        error: false,
        dismissed: variant === 'banner' && Date.now() - Number(localStorage.getItem(BANNER_KEY) || 0) < BANNER_SNOOZE_MS,

        get visible() {
            if (!this.configured) return false;
            if (this.variant !== 'banner') return true;
            return !this.dismissed && !this.active && this.permission !== 'denied' && (this.supported || this.needsInstall);
        },

        get status() {
            if (this.needsInstall) return 'Di iPhone, install IMPACT ke Layar Utama lalu buka dari ikon untuk mengaktifkan notifikasi.';
            if (!this.supported) return 'Browser ini belum mendukung notifikasi push.';
            if (this.permission === 'denied') return 'Notifikasi diblokir. Izinkan lewat pengaturan situs (ikon gembok → Notifikasi → Izinkan).';
            if (this.active && this.permission === 'granted') return 'Aktif di perangkat ini.';
            return 'Belum aktif di perangkat ini.';
        },

        async enable() {
            if (this.busy || !this.supported || this.needsInstall) return;
            this.busy = true;
            this.message = '';
            try {
                this.permission = await Notification.requestPermission();
                if (this.permission !== 'granted') throw new Error('Izin notifikasi tidak diberikan.');
                await registerDevice();
                this.active = true;
                this.feedback('Notifikasi aktif. Anda akan menerima tugas dan pengingat SLA di perangkat ini.');
            } catch (error) {
                this.feedback(error.message, true);
            } finally {
                this.busy = false;
            }
        },

        async disable() {
            if (this.busy) return;
            this.busy = true;
            try {
                await unregisterDevice();
                this.active = false;
                this.feedback('Notifikasi dimatikan di perangkat ini.');
            } catch (error) {
                this.feedback(error.message, true);
            } finally {
                this.busy = false;
            }
        },

        async test() {
            if (this.busy) return;
            this.busy = true;
            try {
                const result = await jsonRequest('POST', '/pwa/push/test');
                this.feedback(result.message);
            } catch (error) {
                this.feedback(error.message, true);
            } finally {
                this.busy = false;
            }
        },

        dismiss() {
            localStorage.setItem(BANNER_KEY, String(Date.now()));
            this.dismissed = true;
        },

        feedback(text, isError = false) {
            this.message = text;
            this.error = isError;
        },
    };
}
