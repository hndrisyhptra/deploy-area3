// Antrean eviden offline untuk halaman Mitra/Teknisi.
//
// - Setiap unggahan yang berisi foto Kamera Live (form biasa maupun fetch)
//   disimpan dulu di HP (public/pwa/evidence-store.js), baru dikirim.
// - Tanpa internet: unggahan tetap tersimpan dan dikirim otomatis saat
//   online (halaman terbuka, atau Background Sync di service worker).
// - App crash/ditutup: data tetap ada di IndexedDB dan dilanjutkan saat
//   app dibuka lagi. Data lokal baru dihapus setelah server menerima.
// - Kirim ulang memakai X-Idempotency-Key yang sama (tidak ganda di server).

const QUEUED_MESSAGE = 'Eviden tersimpan di HP dan akan dikirim otomatis saat ada internet.';
const SYNC_TAG = 'impact-evidence-sync';
const PERSIST_FLAG = 'impact.evidence.persistRequested';
const ACTIVE = ['pending', 'retry', 'uploading', 'auth'];

const store = window.ImpactEvidenceStore;
const enabled = !!store && document.querySelector('meta[name="impact-live-camera"]')?.getAttribute('content') === 'required';
const userId = document.querySelector('meta[name="impact-user"]')?.getAttribute('content') || null;
const nativeFetch = window.fetch.bind(window);
const nativeSubmit = HTMLFormElement.prototype.submit;

window.ImpactEvidenceQueue = {
    enabled,
    userId,
    store,
    saveCapture,
    requestPersist,
    refresh: () => render(),
};

if (enabled) {
    installFetchInterceptor();
    installFormInterceptor();
    installLogoutHook();
    tellServiceWorkerUser();
    startAutoSync();
    document.addEventListener('DOMContentLoaded', () => {
        renderOfflineBanner();
        render();
    });
    if (document.readyState !== 'loading') {
        renderOfflineBanner();
        render();
    }
}

// ---------------------------------------------------------------------------
// API untuk Kamera Live
// ---------------------------------------------------------------------------

async function saveCapture(file, { captureId, page, field }) {
    await store.saveCapture({
        id: captureId,
        blob: file,
        fileName: file.name,
        type: file.type,
        userId,
        page,
        field,
    });
    requestPersist();
}

function requestPersist() {
    if (localStorage.getItem(PERSIST_FLAG)) return;
    localStorage.setItem(PERSIST_FLAG, '1');
    navigator.storage?.persist?.().catch(() => {});
}

// ---------------------------------------------------------------------------
// Penyadapan unggahan
// ---------------------------------------------------------------------------

function hasLiveCapture(formData) {
    for (const [, value] of formData.entries()) {
        if (value instanceof File && store.isLiveCaptureName(value.name)) return true;
    }
    return false;
}

function requestLabel(formData) {
    const heading = document.querySelector('h1, h2')?.textContent?.replace(/\s+/g, ' ').trim();
    const parts = [formData.get('stage'), formData.get('evidence_type')]
        .filter((value) => typeof value === 'string' && value.trim() !== '')
        .map((value) => value.replace(/_/g, ' '));
    return [heading, parts.join(' · ')].filter(Boolean).join(' — ').slice(0, 140) || window.location.pathname;
}

async function enqueue(formData, url, mode) {
    return store.enqueueRequest({
        entries: Array.from(formData.entries()),
        url,
        mode,
        userId,
        label: requestLabel(formData),
        page: window.location.pathname + window.location.search,
    });
}

async function sendNow(id) {
    if (!navigator.onLine) {
        registerBackgroundSync();
        return { state: 'queued' };
    }
    try {
        await store.sync({ only: id, fetch: nativeFetch });
    } catch (error) {
        console.error('Sinkron eviden gagal:', error);
    }
    const record = (await store.listRequests()).find((item) => item.id === id);
    render();
    if (!record) return { state: 'queued' };
    if (record.status === 'done') {
        return { state: 'done', status: record.lastStatus || 200, body: { message: record.lastMessage, redirect: record.redirect } };
    }
    if (record.status === 'failed') {
        return { state: 'failed', status: record.lastStatus || 422, body: record.lastBody || { message: record.lastMessage } };
    }
    registerBackgroundSync();
    return { state: record.status === 'auth' ? 'auth' : 'queued' };
}

function jsonResponse(body, status) {
    return new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
}

function installFetchInterceptor() {
    window.fetch = async function impactQueuedFetch(input, init = {}) {
        const method = String(init.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
        if (method !== 'POST' || !(init.body instanceof FormData) || !hasLiveCapture(init.body)) {
            return nativeFetch(input, init);
        }

        const url = new URL(typeof input === 'string' ? input : input.url, window.location.href).href;
        let record;
        try {
            record = await enqueue(init.body, url, 'fetch');
        } catch (error) {
            // Penyimpanan HP tidak tersedia (mis. penuh): kirim langsung seperti biasa.
            console.error('Antrean eviden tidak tersedia:', error);
            return nativeFetch(input, init);
        }

        const result = await sendNow(record.id);
        if (result.state === 'done' || result.state === 'failed') {
            return jsonResponse(result.body || {}, result.status);
        }
        toast(result.state === 'auth' ? 'Eviden tersimpan di HP. Login ulang agar bisa dikirim.' : QUEUED_MESSAGE, 'info');
        return jsonResponse({ message: QUEUED_MESSAGE, queued: true }, 202);
    };
}

function installFormInterceptor() {
    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) return;
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || (form.method || '').toLowerCase() !== 'post') return;
        let data;
        try {
            data = new FormData(form, event.submitter || undefined);
        } catch {
            data = new FormData(form);
        }
        if (!hasLiveCapture(data)) return;
        event.preventDefault();
        queueForm(form, data);
    });

    HTMLFormElement.prototype.submit = function impactQueuedSubmit() {
        if ((this.method || '').toLowerCase() === 'post') {
            const data = new FormData(this);
            if (hasLiveCapture(data)) {
                queueForm(this, data);
                return undefined;
            }
        }
        return nativeSubmit.call(this);
    };
}

async function queueForm(form, data) {
    const url = form.getAttribute('action') ? form.action : window.location.href;
    showBusy('Menyimpan eviden di HP…');
    let record;
    try {
        record = await enqueue(data, url, 'form');
    } catch (error) {
        // Penyimpanan HP tidak tersedia (mis. penuh): kirim langsung seperti biasa.
        hideBusy();
        console.error('Antrean eviden tidak tersedia:', error);
        nativeSubmit.call(form);
        return;
    }

    showBusy('Mengirim eviden…');
    const result = await sendNow(record.id);
    hideBusy();

    if (result.state === 'done') {
        window.location.assign(result.body?.redirect || window.location.href);
        return;
    }
    if (result.state === 'failed') {
        alertMessage(result.body?.message || 'Server menolak unggahan.');
        return;
    }
    toast(result.state === 'auth' ? 'Eviden tersimpan di HP. Login ulang agar bisa dikirim.' : QUEUED_MESSAGE, 'info');
    setTimeout(() => window.location.reload(), 1500);
}

// ---------------------------------------------------------------------------
// Sinkron otomatis
// ---------------------------------------------------------------------------

let syncing = false;

async function autoSync() {
    if (syncing || !navigator.onLine) return;
    syncing = true;
    try {
        const summary = await store.sync({ fetch: nativeFetch });
        if (summary.sent > 0) toast(`${summary.sent} eviden tertunda berhasil dikirim.`, 'success');
        if (summary.failed > 0) toast(`${summary.failed} eviden ditolak server. Buka antrean untuk detail.`, 'error');
    } catch (error) {
        console.error('Sinkron eviden gagal:', error);
    } finally {
        syncing = false;
        render();
    }
}

function startAutoSync() {
    window.addEventListener('online', () => {
        renderOfflineBanner();
        autoSync();
    });
    window.addEventListener('offline', renderOfflineBanner);
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') autoSync();
    });
    setTimeout(autoSync, 1500);
    setInterval(async () => {
        const requests = await store.listRequests().catch(() => []);
        if (requests.some((item) => ['pending', 'retry', 'uploading'].includes(item.status))) autoSync();
    }, 30000);

    window.addEventListener('impact:evidence-queue', () => render());
    if (typeof BroadcastChannel !== 'undefined') {
        new BroadcastChannel('impact-evidence').onmessage = () => render();
    }
}

async function registerBackgroundSync() {
    try {
        const registration = await navigator.serviceWorker?.getRegistration();
        await registration?.sync?.register(SYNC_TAG);
    } catch {
        // Background Sync tidak didukung (mis. iOS): sinkron jalan saat app dibuka.
    }
}

function tellServiceWorkerUser() {
    navigator.serviceWorker?.ready?.then((registration) => {
        registration.active?.postMessage({ type: 'impact:user', userId });
    }).catch(() => {});
}

function installLogoutHook() {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (form instanceof HTMLFormElement && /\/logout$/.test(new URL(form.action, window.location.href).pathname)) {
            navigator.serviceWorker?.controller?.postMessage({ type: 'impact:clear-pages' });
        }
    }, true);
}

// ---------------------------------------------------------------------------
// Tampilan
// ---------------------------------------------------------------------------

function el(tag, className = '', attributes = {}, text = null) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
    if (text !== null) node.textContent = text;
    return node;
}

function button(className, text, onClick, attributes = {}) {
    const node = el('button', className, { type: 'button', ...attributes }, text);
    node.addEventListener('click', onClick);
    return node;
}

function offlineSnapshotTime() {
    const entry = performance.getEntriesByType?.('navigation')?.[0];
    const timing = entry?.serverTiming?.find((item) => item.name === 'impact-offline');
    if (!timing) return null;
    const time = Number(timing.description);
    return Number.isFinite(time) && time > 0 ? new Date(time) : new Date(0);
}

function renderOfflineBanner() {
    let banner = document.getElementById('impact-offline-banner');
    const snapshot = offlineSnapshotTime();
    const offline = !navigator.onLine || snapshot !== null;
    if (!offline) {
        banner?.remove();
        return;
    }
    if (!banner) {
        banner = el('div', 'fixed inset-x-0 top-0 z-[70] mx-auto max-w-md bg-amber-500 px-3 py-1.5 text-center text-[11px] font-semibold text-white shadow', {
            id: 'impact-offline-banner', role: 'status',
        });
        document.body.append(banner);
    }
    const when = snapshot && snapshot.getTime() > 0
        ? ` · halaman per ${snapshot.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })}`
        : '';
    banner.textContent = navigator.onLine
        ? `Menampilkan salinan offline${when}. Muat ulang saat sinyal stabil.`
        : `Offline${when}. Foto eviden disimpan di HP dan dikirim otomatis saat online.`;
}

let busyNode = null;
function showBusy(text) {
    if (!busyNode) {
        busyNode = el('div', 'fixed inset-0 z-[9997] flex items-center justify-center bg-slate-900/50 p-6', { role: 'status', 'aria-live': 'polite' });
        busyNode.append(el('div', 'rounded-lg bg-white px-5 py-4 text-sm font-semibold text-slate-800 shadow-xl dark:bg-slate-900 dark:text-slate-100'));
        document.body.append(busyNode);
    }
    busyNode.firstChild.textContent = text;
}
function hideBusy() {
    busyNode?.remove();
    busyNode = null;
}

function toast(text, tone = 'info') {
    const colors = { info: 'bg-slate-900', success: 'bg-emerald-600', error: 'bg-red-600' };
    const node = el('div', `fixed inset-x-4 top-4 z-[9998] mx-auto max-w-sm rounded-lg px-4 py-3 text-xs font-semibold text-white shadow-lg ${colors[tone] || colors.info}`, { role: 'status' }, text);
    document.body.append(node);
    setTimeout(() => node.remove(), 3500);
}

function alertMessage(text) {
    if (window.Swal?.fire) {
        window.Swal.fire({ title: 'Unggah Gagal', text, icon: 'error', confirmButtonColor: '#1565D8', customClass: { popup: 'rounded-lg' } });
    } else {
        window.alert(text);
    }
}

const STATUS_TEXT = {
    pending: ['Menunggu kirim', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
    retry: ['Menunggu internet', 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300'],
    uploading: ['Mengirim…', 'bg-blue-100 text-blue-800 dark:bg-blue-500/15 dark:text-blue-300'],
    auth: ['Perlu login', 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300'],
    failed: ['Ditolak server', 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-300'],
    done: ['Terkirim', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300'],
};

let pill = null;
let sheet = null;

async function render() {
    if (!enabled || !document.body) return;
    let requests = [];
    let drafts = [];
    try {
        requests = await store.listRequests();
        drafts = await store.listCaptures({ status: 'draft', userId });
    } catch (error) {
        console.error('Antrean eviden tidak terbaca:', error);
        return;
    }

    const active = requests.filter((item) => ACTIVE.includes(item.status));
    const failed = requests.filter((item) => item.status === 'failed');
    const attention = failed.length + active.filter((item) => item.status === 'auth').length;

    if (active.length + failed.length + drafts.length === 0) {
        pill?.remove();
        pill = null;
    } else {
        if (!pill) {
            pill = button('fixed bottom-24 left-1/2 z-[60] flex -translate-x-1/2 items-center gap-2 rounded-full px-4 py-2 text-xs font-semibold text-white shadow-lg',
                '', () => openSheet(), { 'aria-haspopup': 'dialog' });
            document.body.append(pill);
        }
        const parts = [];
        if (active.length) parts.push(`${active.length} eviden menunggu`);
        if (failed.length) parts.push(`${failed.length} ditolak`);
        if (drafts.length) parts.push(`${drafts.length} foto belum dikirim`);
        pill.textContent = parts.join(' · ');
        pill.className = pill.className.replace(/bg-\S+/g, '') + (attention ? ' bg-red-600' : ' bg-slate-900');
        pill.setAttribute('aria-label', `Antrean eviden: ${parts.join(', ')}`);
    }

    if (sheet) fillSheet(requests, drafts);
}

function openSheet() {
    if (sheet) return;
    sheet = el('div', 'fixed inset-0 z-[9996] flex items-end justify-center bg-slate-900/60 p-3', {
        role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Antrean eviden',
    });
    sheet.addEventListener('click', (event) => { if (event.target === sheet) closeSheet(); });
    const panel = el('div', 'flex max-h-[85vh] w-full max-w-md flex-col overflow-hidden rounded-lg bg-white shadow-xl dark:bg-slate-900');
    sheet.append(panel);
    document.body.append(sheet);
    render();
}

function closeSheet() {
    sheet?.remove();
    sheet = null;
}

function fillSheet(requests, drafts) {
    const panel = sheet.firstChild;
    const header = el('div', 'flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 dark:border-slate-800');
    header.append(
        el('h2', 'text-sm font-bold text-slate-900 dark:text-slate-100', {}, 'Antrean eviden di HP'),
        button('rounded-lg px-2 py-1 text-xs font-semibold text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800', 'Tutup', closeSheet),
    );

    const body = el('div', 'flex-1 space-y-3 overflow-y-auto px-4 py-3');
    body.append(el('p', 'text-xs text-slate-500 dark:text-slate-400', {},
        'Eviden disimpan di HP sampai server menerimanya. Jangan hapus data aplikasi/browser sebelum semua terkirim.'));

    const visible = requests.filter((item) => item.status !== 'done' || Date.now() - (item.doneAt || 0) < 24 * 3600 * 1000).reverse();
    if (!visible.length && !drafts.length) {
        body.append(el('p', 'py-6 text-center text-sm text-slate-500', {}, 'Tidak ada eviden tertunda.'));
    }

    visible.forEach((item) => {
        const [label, color] = STATUS_TEXT[item.status] || STATUS_TEXT.pending;
        const row = el('div', 'rounded-lg border border-slate-200 p-3 dark:border-slate-700');
        const top = el('div', 'flex items-start justify-between gap-2');
        top.append(
            el('p', 'min-w-0 flex-1 text-xs font-semibold text-slate-800 dark:text-slate-100', {}, item.label || item.page || 'Eviden'),
            el('span', `shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold ${color}`, {}, label),
        );
        row.append(top);
        const created = new Date(item.createdAt).toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
        row.append(el('p', 'mt-1 text-[11px] text-slate-500 dark:text-slate-400', {}, `${item.fileCount || 0} berkas · disimpan ${created}`));
        if (item.lastMessage && item.status !== 'done') {
            row.append(el('p', `mt-1 text-[11px] ${item.status === 'failed' || item.status === 'auth' ? 'text-red-600 dark:text-red-400' : 'text-slate-500'}`, {}, item.lastMessage));
        }
        const actions = el('div', 'mt-2 flex flex-wrap gap-2');
        if (item.status === 'failed') {
            actions.append(button('rounded-lg bg-blue-600 px-3 py-1.5 text-[11px] font-semibold text-white', 'Coba lagi', async () => {
                await store.retryRequest(item.id);
                autoSync();
            }));
        }
        if (item.status === 'auth') {
            actions.append(Object.assign(el('a', 'rounded-lg bg-blue-600 px-3 py-1.5 text-[11px] font-semibold text-white', { href: '/login' }, 'Login ulang')));
        }
        if (item.status !== 'done' && item.status !== 'uploading') {
            actions.append(button('rounded-lg border border-slate-200 px-3 py-1.5 text-[11px] font-semibold text-slate-600 dark:border-slate-700 dark:text-slate-300', 'Hapus dari antrean', async () => {
                if (!window.confirm('Hapus unggahan ini dari antrean? Foto Kamera Live tetap tersimpan sebagai "foto belum dikirim".')) return;
                await store.deleteRequest(item.id);
                render();
            }));
        }
        if (actions.childNodes.length) row.append(actions);
        body.append(row);
    });

    if (drafts.length) {
        const byPage = drafts.reduce((groups, capture) => {
            (groups[capture.page || '-'] ||= []).push(capture);
            return groups;
        }, {});
        body.append(el('h3', 'pt-2 text-xs font-bold text-slate-700 dark:text-slate-200', {}, 'Foto belum dikirim'));
        body.append(el('p', 'text-[11px] text-slate-500 dark:text-slate-400', {},
            'Foto sudah diambil tetapi belum dikirim (mis. app tertutup). Buka halamannya, ketuk tombol foto, lalu pilih dari "Foto tersimpan".'));
        Object.entries(byPage).forEach(([page, captures]) => {
            const row = el('div', 'flex items-center justify-between gap-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700');
            row.append(el('p', 'min-w-0 flex-1 truncate text-[11px] text-slate-600 dark:text-slate-300', {}, `${captures.length} foto · ${page}`));
            const actions = el('div', 'flex shrink-0 gap-2');
            if (page !== '-' && page !== window.location.pathname) {
                actions.append(Object.assign(el('a', 'rounded-lg bg-blue-600 px-3 py-1.5 text-[11px] font-semibold text-white', { href: page }, 'Buka')));
            }
            actions.append(button('rounded-lg border border-slate-200 px-3 py-1.5 text-[11px] font-semibold text-slate-600 dark:border-slate-700 dark:text-slate-300', 'Hapus', async () => {
                if (!window.confirm(`Hapus ${captures.length} foto ini dari HP? Foto yang dihapus tidak bisa dikembalikan.`)) return;
                for (const capture of captures) await store.deleteCapture(capture.id);
                render();
            }));
            row.append(actions);
            body.append(row);
        });
    }

    const footer = el('div', 'border-t border-slate-100 px-4 py-3 dark:border-slate-800');
    footer.append(button('w-full rounded-lg bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-50',
        navigator.onLine ? 'Kirim semua sekarang' : 'Menunggu internet…', () => autoSync(), navigator.onLine ? {} : { disabled: '' }));

    panel.replaceChildren(header, body, footer);
}
