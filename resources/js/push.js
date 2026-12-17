// Push notification IMPACT (Firebase Cloud Messaging, Web Push).
//
// - SDK Firebase dimuat dinamis hanya saat dibutuhkan (tombol Aktifkan atau
//   sinkron token), agar halaman lain tidak bertambah berat.
// - Notifikasi ditampilkan oleh service worker IMPACT (public/sw.js), jadi
//   pesan tetap muncul walau aplikasi ditutup.
// - Token perangkat didaftarkan ke server (/pwa/push/devices) dan dicabut
//   saat logout agar HP bersama tidak menerima notifikasi akun lain.
// - Untuk role wajib (config push.required_roles) layar dikunci sampai izin
//   notifikasi diberikan. Pengecekan memakai Notification.permission yang
//   tersedia offline, jadi kerja lapangan tanpa sinyal tidak terhalang.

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

const GATE_ID = 'impact-push-gate';

function gateState() {
    if (detectPlatform() === 'ios' && !isStandalone()) return 'install';
    if (!supportsPush()) return 'unsupported';
    return Notification.permission === 'granted' ? null : Notification.permission;
}

function gateCopy(state) {
    const platform = detectPlatform();
    const copy = {
        default: {
            title: 'Izinkan notifikasi IMPACT',
            body: 'Notifikasi wajib aktif agar Anda menerima tugas baru, eviden yang ditolak, dan pengingat SLA (H-3 sampai TERLAMBAT). Ketuk tombol di bawah, lalu pilih <b>Izinkan</b>.',
            action: 'Izinkan notifikasi',
        },
        denied: {
            title: 'Notifikasi masih diblokir',
            body: {
                ios: 'Buka <b>Pengaturan</b> iPhone → <b>Notifikasi</b> → <b>IMPACT</b> → aktifkan <b>Izinkan Notifikasi</b>, lalu kembali ke IMPACT.',
                android: 'Chrome masih memblokir notifikasi untuk impact.solusee.id (izin di Setelan Android saja belum cukup). Buka aplikasi <b>Chrome</b> → <b>⋮</b> → <b>Setelan</b> → <b>Setelan situs</b> → <b>Notifikasi</b> → pilih <b>impact.solusee.id</b> → <b>Izinkan</b>. Atau buka impact.solusee.id di Chrome → ketuk ikon di kiri alamat → <b>Izin</b> → <b>Reset izin</b>. Pastikan notifikasi Chrome dan IMPACT juga aktif di Setelan Android → Aplikasi. Lalu kembali ke IMPACT dan ketuk tombol di bawah.',
                desktop: 'Klik ikon gembok di samping alamat → <b>Notifikasi</b> → <b>Izinkan</b>, lalu muat ulang halaman.',
            }[platform] + ' IMPACT tidak dapat dipakai sebelum notifikasi diizinkan.',
            action: 'Saya sudah mengizinkan',
        },
        install: {
            title: 'Pasang IMPACT ke Layar Utama',
            body: 'Di iPhone, notifikasi hanya berfungsi bila IMPACT dibuka dari ikon Layar Utama. Di Safari ketuk <b>Bagikan</b> (kotak dengan panah ke atas) → <b>Tambah ke Layar Utama</b>, lalu buka IMPACT dari ikon tersebut dan login.',
        },
        unsupported: {
            title: 'Browser belum mendukung notifikasi',
            body: platform === 'ios'
                ? 'Perbarui iPhone ke iOS 16.4 atau lebih baru, lalu buka IMPACT dari ikon Layar Utama.'
                : 'Buka IMPACT dengan Google Chrome (Android/laptop). Browser bawaan aplikasi chat tidak mendukung notifikasi.',
        },
    };
    return copy[state];
}

async function logout() {
    const cfg = config();
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = cfg.logoutUrl || '/logout';
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = '_token';
    input.value = await csrfToken().catch(() => document.querySelector('meta[name="csrf-token"]')?.content || '');
    form.appendChild(input);
    document.body.appendChild(form);
    form.requestSubmit();
}

function renderGate() {
    const state = gateState();
    let gate = document.getElementById(GATE_ID);
    if (!state) {
        gate?.remove();
        document.documentElement.classList.remove('overflow-hidden');
        return;
    }
    const copy = gateCopy(state);
    if (!gate) {
        gate = document.createElement('div');
        gate.id = GATE_ID;
        gate.setAttribute('role', 'dialog');
        gate.setAttribute('aria-modal', 'true');
        gate.setAttribute('aria-labelledby', `${GATE_ID}-title`);
        gate.className = 'fixed inset-0 z-[2147483000] flex items-end justify-center bg-slate-900/70 p-4 backdrop-blur-sm sm:items-center';
        document.body.appendChild(gate);
    }
    if (gate.dataset.state === state) return;
    gate.dataset.state = state;
    document.documentElement.classList.add('overflow-hidden');
    gate.innerHTML = `
        <div class="max-h-[calc(100dvh-2rem)] w-full max-w-sm overflow-y-auto rounded-lg bg-white p-5 shadow-xl dark:bg-slate-900 dark:ring-1 dark:ring-slate-700">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-300" aria-hidden="true">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 0 0-4-5.7V5a2 2 0 1 0-4 0v.3C7.7 6.2 6 8.4 6 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 1 1-6 0v-1m6 0H9"/></svg>
                </span>
                <h2 id="${GATE_ID}-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">${copy.title}</h2>
            </div>
            <p class="mt-3 text-sm leading-relaxed text-slate-600 dark:text-slate-300">${copy.body}</p>
            <p data-gate-message class="mt-3 hidden text-sm text-red-600 dark:text-red-400" role="status"></p>
            <p class="mt-3 text-[11px] text-slate-400 dark:text-slate-500">Status: izin ${'Notification' in window ? Notification.permission : 'tidak didukung'} · ${isStandalone() ? 'aplikasi terpasang' : 'browser'} · ${detectPlatform()}</p>
            ${copy.action ? `<button type="button" data-gate-action class="mt-4 w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60">${copy.action}</button>` : ''}
            <button type="button" data-gate-logout class="mt-2 w-full rounded-lg px-4 py-2 text-sm font-medium text-slate-500 hover:bg-slate-50 dark:text-slate-400 dark:hover:bg-slate-800">Keluar</button>
        </div>`;

    const message = gate.querySelector('[data-gate-message]');
    const say = (text) => {
        message.textContent = text;
        message.classList.toggle('hidden', !text);
    };
    gate.querySelector('[data-gate-logout]').addEventListener('click', () => logout());
    const action = gate.querySelector('[data-gate-action]');
    if (!action) return;
    action.focus();
    action.addEventListener('click', async () => {
        if (state === 'denied') {
            if (Notification.permission === 'granted') return renderGate();
            // Bila izin sudah di-reset ke "Tanya", browser menampilkan pertanyaan lagi.
            const permission = await Notification.requestPermission().catch(() => Notification.permission);
            if (permission === 'granted') {
                registerDevice().catch((error) => console.warn('Pendaftaran token push tertunda:', error.message));
                return renderGate();
            }
            // Sebagian browser baru membaca izin baru setelah halaman dimuat ulang.
            say('Memeriksa ulang izin notifikasi…');
            setTimeout(() => window.location.reload(), 800);
            return;
        }
        action.disabled = true;
        try {
            const permission = await Notification.requestPermission();
            if (permission === 'granted') {
                // Token didaftarkan bila online; bila offline dicoba lagi otomatis.
                registerDevice().catch((error) => console.warn('Pendaftaran token push tertunda:', error.message));
            } else {
                say('Izin belum diberikan. Ketuk lagi lalu pilih Izinkan.');
            }
        } finally {
            action.disabled = false;
            renderGate();
        }
    });
}

function installGate() {
    if (!config()?.required) return;
    const start = () => {
        renderGate();
        const recheck = () => renderGate();
        document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && recheck());
        window.addEventListener('focus', recheck);
        navigator.permissions?.query({ name: 'notifications' }).then((status) => {
            status.onchange = recheck;
        }).catch(() => {});
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start, { once: true }) : start();
}

// Bunyi singkat saat notifikasi masuk ketika aplikasi sedang terbuka. Browser
// baru mengizinkan audio setelah pengguna menyentuh layar sekali.
let audioContext = null;
function unlockAudio() {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx || audioContext) return;
    audioContext = new Ctx();
    audioContext.resume?.().catch(() => {});
}

function chime(urgent) {
    if (!audioContext || audioContext.state !== 'running') return;
    const notes = urgent ? [880, 660, 880, 660] : [880, 1175];
    notes.forEach((frequency, index) => {
        const start = audioContext.currentTime + index * 0.18;
        const oscillator = audioContext.createOscillator();
        const gain = audioContext.createGain();
        oscillator.frequency.value = frequency;
        gain.gain.setValueAtTime(0.0001, start);
        gain.gain.exponentialRampToValueAtTime(0.25, start + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.16);
        oscillator.connect(gain).connect(audioContext.destination);
        oscillator.start(start);
        oscillator.stop(start + 0.17);
    });
    navigator.vibrate?.(urgent ? [300, 120, 300] : [200]);
}

function showToast({ title, body, url, urgent }) {
    const toast = document.createElement('a');
    toast.href = url || '#';
    toast.setAttribute('role', 'alert');
    toast.className = `fixed inset-x-3 top-3 z-[2147482000] mx-auto block max-w-md rounded-lg border p-3 shadow-lg ${urgent
        ? 'border-red-200 bg-red-50 text-red-900 dark:border-red-500/40 dark:bg-red-950 dark:text-red-100'
        : 'border-slate-200 bg-white text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100'}`;
    const heading = document.createElement('span');
    heading.className = 'block text-sm font-semibold';
    heading.textContent = title;
    const text = document.createElement('span');
    text.className = 'mt-0.5 block text-xs opacity-80';
    text.textContent = body;
    toast.append(heading, text);
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), urgent ? 15000 : 8000);
}

function installForegroundAlerts() {
    if (!('serviceWorker' in navigator)) return;
    ['pointerdown', 'keydown', 'touchstart'].forEach((type) => window.addEventListener(type, unlockAudio, { once: true, passive: true }));
    navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data?.type !== 'impact:push') return;
        showToast(event.data);
        chime(event.data.urgent);
    });
    // Aplikasi dibuka: angka di ikon dihapus.
    const clearBadge = () => document.visibilityState === 'visible' && navigator.clearAppBadge?.().catch(() => {});
    clearBadge();
    document.addEventListener('visibilitychange', clearBadge);
}

export function initPush() {
    if (!config()) return;
    installLogoutHook();
    installGate();
    installForegroundAlerts();
    backgroundResync();
}

/** Komponen Alpine: tombol aktifkan/matikan/uji notifikasi. */
export function pushToggle(variant = 'row') {
    return {
        variant,
        configured: !!config(),
        required: !!config()?.required,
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

        get soundHint() {
            if (!this.active || this.permission !== 'granted') return '';
            if (detectPlatform() === 'ios') return 'Agar berbunyi: Pengaturan iPhone → Notifikasi → IMPACT → aktifkan Suara dan Banner, gaya banner Persisten. Matikan mode senyap/Fokus.';
            if (detectPlatform() === 'android') return 'Agar berbunyi: tekan lama notifikasi IMPACT → Pengaturan → pilih Default/Beri tahu (bukan Senyap).';
            return '';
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
