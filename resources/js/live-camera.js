// Kamera Live IMPACT untuk eviden lapangan Mitra/Teknisi.
//
// Aktif hanya pada layout yang memasang
// <meta name="impact-live-camera" content="required">.
//
// Cara kerja: klik pada <input type="file"> yang menerima gambar dicegat,
// lalu kamera dibuka di dalam aplikasi (getUserMedia). Galeri tidak bisa
// dipakai. Setiap foto diberi watermark (waktu, koordinat) dan metadata EXIF
// (DateTimeOriginal, GPS, Software = "IMPACT Live Camera", UserComment JSON).
// Hasilnya dimasukkan kembali ke input asal dan event `change` dikirim,
// sehingga handler halaman yang sudah ada (preview, upload, ganti foto)
// tetap berjalan tanpa diubah.
//
// Input dokumen (PDF, BA, NDE) dikecualikan dengan data-live-camera="off".
// Input campuran (mis. foto + .sor) menawarkan pilihan: kamera untuk foto,
// pemilih berkas hanya untuk tipe non-gambar.

import { asciiJson, buildExifSegment, exifOffset, insertExif } from './live-camera/exif';

const FILE_PREFIX = 'IMPACT_LIVE_';
const SOFTWARE = 'IMPACT Live Camera 1.0';
const MAX_EDGE = 1920;
const JPEG_QUALITY = 0.82;
const MAX_SHOTS = 20;
const IMAGE_EXTENSIONS = ['.jpg', '.jpeg', '.png', '.webp', '.heic', '.heif', '.gif', '.bmp'];

export function isLiveCapture(file) {
    return !!file && typeof file.name === 'string' && file.name.startsWith(FILE_PREFIX);
}

window.ImpactLiveCamera = { isLiveCapture, open: (input) => openCamera(input) };

const enabled = document.querySelector('meta[name="impact-live-camera"]')?.getAttribute('content') === 'required';
if (enabled) {
    document.addEventListener('click', interceptFileInput, true);
}

// ---------------------------------------------------------------------------
// Penyadapan input file
// ---------------------------------------------------------------------------

function acceptTokens(input) {
    const tokens = (input.getAttribute('accept') || '')
        .split(',')
        .map((token) => token.trim().toLowerCase())
        .filter(Boolean);
    const isImage = (token) => token.startsWith('image/') || IMAGE_EXTENSIONS.includes(token);
    return {
        image: tokens.length === 0 || tokens.some(isImage),
        others: tokens.filter((token) => !isImage(token)),
    };
}

function interceptFileInput(event) {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || input.disabled) return;
    if (input.closest('[data-live-camera="off"]')) return;
    if (input.dataset.liveCameraBypass === '1') {
        delete input.dataset.liveCameraBypass;
        return;
    }

    const { image, others } = acceptTokens(input);
    if (!image) return;

    event.preventDefault();
    if (others.length > 0) {
        chooseSource(input, others);
    } else {
        openCamera(input);
    }
}

function pickNonImageFile(input, others) {
    const original = input.getAttribute('accept');
    let restored = false;
    const restore = () => {
        if (restored) return;
        restored = true;
        if (original === null) input.removeAttribute('accept');
        else input.setAttribute('accept', original);
    };
    input.addEventListener('change', restore, { once: true });
    window.addEventListener('focus', () => setTimeout(restore, 1000), { once: true });

    input.setAttribute('accept', others.join(','));
    input.dataset.liveCameraBypass = '1';
    input.click();
}

function chooseSource(input, others) {
    const labels = others.map((token) => token.replace(/^\./, '').replace(/^application\//, '').toUpperCase()).join(', ');
    const sheet = el('div', 'fixed inset-0 z-[9998] flex items-end justify-center bg-slate-900/60 p-3', {
        role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Pilih sumber eviden',
    });
    const panel = el('div', 'w-full max-w-md rounded-lg bg-white p-4 shadow-xl dark:bg-slate-900');
    panel.append(
        el('p', 'text-sm font-bold text-slate-900 dark:text-slate-100', {}, 'Tambah eviden'),
        el('p', 'mt-1 text-xs text-slate-500 dark:text-slate-400', {}, 'Foto wajib diambil langsung dari kamera. Pemilih berkas hanya untuk dokumen non-foto.'),
    );

    const close = () => sheet.remove();
    const cameraButton = button('mt-4 flex w-full items-center justify-center gap-2 rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-700',
        `${icon(ICONS.camera)} Ambil foto dengan kamera`, () => { close(); openCamera(input); });
    const fileButton = button('mt-2 flex w-full items-center justify-center gap-2 rounded-lg border border-slate-200 px-4 py-3 text-sm font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800',
        `${icon(ICONS.file)} Pilih berkas ${escapeHtml(labels)}`, () => { close(); pickNonImageFile(input, others); });
    const cancelButton = button('mt-2 w-full rounded-lg px-4 py-2.5 text-sm font-semibold text-slate-500 hover:bg-slate-50 dark:text-slate-400 dark:hover:bg-slate-800',
        'Batal', close);

    panel.append(cameraButton, fileButton, cancelButton);
    sheet.append(panel);
    sheet.addEventListener('click', (event) => { if (event.target === sheet) close(); });
    document.body.append(sheet);
    cameraButton.focus();
}

// ---------------------------------------------------------------------------
// Kamera
// ---------------------------------------------------------------------------

async function openCamera(input) {
    const multiple = input.multiple;
    const state = {
        stream: null,
        watchId: null,
        fix: null,
        gpsStatus: 'pending',
        shots: [],
        deviceModel: '',
        busy: false,
    };

    const ui = buildCameraUi(multiple);
    document.body.append(ui.root);
    document.documentElement.classList.add('overflow-hidden');

    const cleanup = () => {
        state.stream?.getTracks().forEach((track) => track.stop());
        if (state.watchId !== null) navigator.geolocation.clearWatch(state.watchId);
        state.shots.forEach((shot) => URL.revokeObjectURL(shot.url));
        document.removeEventListener('keydown', onKey);
        document.documentElement.classList.remove('overflow-hidden');
        ui.root.remove();
    };

    const finish = (files) => {
        const shots = files.slice();
        // Foto yang dipakai tetap tersimpan (draft) sampai unggahannya masuk antrean.
        state.shots = [];
        cleanup();
        if (shots.length === 0) return;
        const transfer = new DataTransfer();
        (multiple ? shots : shots.slice(0, 1)).forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };

    const cancel = () => {
        const fresh = state.shots.filter((shot) => !shot.fromDraft);
        if (multiple && fresh.length > 0
            && !window.confirm(`Buang ${fresh.length} foto yang belum dipakai?`)) {
            return;
        }
        fresh.forEach((shot) => discardCapture(shot));
        cleanup();
    };
    const onKey = (event) => { if (event.key === 'Escape') cancel(); };
    document.addEventListener('keydown', onKey);
    ui.close.addEventListener('click', cancel);
    ui.done.addEventListener('click', () => finish(state.shots.map((shot) => shot.file)));
    // Foto tersimpan bisa dipakai walau kamera gagal dibuka.
    loadDrafts();

    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        ui.showError('Kamera hanya bisa dibuka lewat alamat aman (https). Buka IMPACT melalui alamat resmi lalu coba lagi.');
        return;
    }

    startGps(state, ui);
    readDeviceModel().then((model) => { state.deviceModel = model; });

    try {
        state.stream = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1440 } },
        });
    } catch (error) {
        ui.showError(cameraErrorMessage(error));
        return;
    }
    if (!ui.root.isConnected) {
        state.stream.getTracks().forEach((track) => track.stop());
        return;
    }

    ui.video.srcObject = state.stream;
    await ui.video.play().catch(() => {});
    ui.shutter.disabled = false;

    ui.shutter.addEventListener('click', async () => {
        if (state.busy || !ui.video.videoWidth) return;
        if (state.shots.length >= MAX_SHOTS) {
            ui.toast(`Maksimal ${MAX_SHOTS} foto sekali ambil.`);
            return;
        }
        state.busy = true;
        ui.shutter.disabled = true;
        ui.flash();
        try {
            const file = await captureFrame(ui.video, state, input);
            const shot = { file, url: URL.createObjectURL(file), captureId: file.impactCaptureId, fromDraft: false };
            // Simpan ke HP SEBELUM ditampilkan: aman bila app crash setelah ini.
            if (!(await persistCapture(file, input))) {
                ui.toast('Foto belum tersimpan di HP. Jangan tutup aplikasi sampai eviden terkirim.');
            }
            state.shots.push(shot);
            if (multiple) {
                ui.renderShots(state.shots, removeShot);
            } else {
                ui.review(shot.url, () => finish([file]), () => {
                    discardCapture(shot);
                    URL.revokeObjectURL(shot.url);
                    state.shots = [];
                });
            }
        } catch (error) {
            console.error(error);
            ui.toast('Foto gagal diproses. Coba ambil ulang.');
        } finally {
            state.busy = false;
            ui.shutter.disabled = false;
        }
    });

    function removeShot(removed) {
        // Foto baru dihapus dari HP; foto tersimpan lama hanya batal dipakai.
        if (!removed.fromDraft) discardCapture(removed);
        URL.revokeObjectURL(removed.url);
        state.shots = state.shots.filter((item) => item !== removed);
        ui.renderShots(state.shots, removeShot);
        loadDrafts();
    }

    async function loadDrafts() {
        const drafts = await listDrafts(input);
        const used = new Set(state.shots.map((shot) => shot.captureId));
        ui.renderDrafts(drafts.filter((draft) => !used.has(draft.id)), async (draft) => {
            const file = await window.ImpactEvidenceQueue?.store?.captureFile(draft.id);
            if (!file) {
                ui.toast('Foto tersimpan tidak ditemukan.');
                return;
            }
            const shot = { file, url: URL.createObjectURL(file), captureId: draft.id, fromDraft: true };
            if (multiple) {
                state.shots.push(shot);
                ui.renderShots(state.shots, removeShot);
                loadDrafts();
            } else {
                state.shots = [shot];
                ui.review(shot.url, () => finish([file]), () => {
                    URL.revokeObjectURL(shot.url);
                    state.shots = [];
                });
            }
        });
    }
}

// ---------------------------------------------------------------------------
// Penyimpanan di HP (resources/js/evidence-queue.js + public/pwa/evidence-store.js)
// ---------------------------------------------------------------------------

function captureContext(input) {
    return { page: window.location.pathname, field: input.name || input.id || null };
}

async function persistCapture(file, input) {
    const queue = window.ImpactEvidenceQueue;
    if (!queue?.enabled) return false;
    try {
        await queue.saveCapture(file, { captureId: file.impactCaptureId, ...captureContext(input) });
        return true;
    } catch (error) {
        console.error('Foto gagal disimpan di HP:', error);
        return false;
    }
}

function discardCapture(shot) {
    if (shot?.captureId) {
        window.ImpactEvidenceQueue?.store?.deleteCapture(shot.captureId).catch(() => {});
    }
}

async function listDrafts(input) {
    const queue = window.ImpactEvidenceQueue;
    if (!queue?.enabled) return [];
    try {
        return await queue.store.listCaptures({ status: 'draft', userId: queue.userId, ...captureContext(input) });
    } catch {
        return [];
    }
}

function startGps(state, ui) {
    if (!navigator.geolocation) {
        state.gpsStatus = 'unavailable';
        ui.gps(state);
        return;
    }
    ui.gps(state);
    state.watchId = navigator.geolocation.watchPosition(
        (position) => {
            state.fix = position;
            state.gpsStatus = 'ok';
            ui.gps(state);
        },
        (error) => {
            if (state.fix) return;
            state.gpsStatus = error.code === 1 ? 'denied' : (error.code === 3 ? 'timeout' : 'unavailable');
            ui.gps(state);
        },
        { enableHighAccuracy: true, maximumAge: 0, timeout: 30000 },
    );
}

async function readDeviceModel() {
    try {
        const data = await navigator.userAgentData?.getHighEntropyValues?.(['model', 'platformVersion']);
        return (data?.model || '').trim();
    } catch {
        return '';
    }
}

function cameraErrorMessage(error) {
    switch (error?.name) {
        case 'NotAllowedError':
        case 'SecurityError':
            return 'Izin kamera ditolak. Buka pengaturan situs/aplikasi, izinkan Kamera untuk IMPACT, lalu coba lagi.';
        case 'NotFoundError':
        case 'OverconstrainedError':
            return 'Kamera tidak ditemukan pada perangkat ini.';
        case 'NotReadableError':
            return 'Kamera sedang dipakai aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.';
        default:
            return 'Kamera tidak dapat dibuka. Coba muat ulang halaman.';
    }
}

async function captureFrame(video, state, input) {
    const now = new Date();
    const scale = Math.min(1, MAX_EDGE / Math.max(video.videoWidth, video.videoHeight));
    const width = Math.round(video.videoWidth * scale);
    const height = Math.round(video.videoHeight * scale);

    const captureId = crypto.randomUUID();
    const fix = state.fix;
    const gps = fix ? {
        latitude: fix.coords.latitude,
        longitude: fix.coords.longitude,
        accuracy: Number.isFinite(fix.coords.accuracy) ? fix.coords.accuracy : null,
        timestamp: fix.timestamp,
    } : null;

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const context = canvas.getContext('2d');
    context.drawImage(video, 0, 0, width, height);
    drawWatermark(context, width, height, now, gps, captureId);

    const blob = await new Promise((resolve, reject) => canvas.toBlob(
        (result) => (result ? resolve(result) : reject(new Error('Canvas kosong'))), 'image/jpeg', JPEG_QUALITY,
    ));

    const track = state.stream?.getVideoTracks?.()[0];
    const metadata = {
        v: 1,
        source: 'live_camera',
        capture_id: captureId,
        captured_at: now.toISOString(),
        tz_offset: exifOffset(now),
        gps: gps ? {
            lat: round(gps.latitude, 7),
            lon: round(gps.longitude, 7),
            accuracy_m: gps.accuracy === null ? null : round(gps.accuracy, 1),
            fix_at: new Date(gps.timestamp).toISOString(),
            fix_age_ms: Math.max(0, now.getTime() - gps.timestamp),
        } : null,
        gps_status: state.gpsStatus,
        device: {
            model: state.deviceModel || null,
            platform: navigator.userAgentData?.platform || navigator.platform || null,
            standalone: isStandalone(),
            ua: navigator.userAgent.slice(0, 200),
        },
        camera: {
            width: video.videoWidth,
            height: video.videoHeight,
            label: (track?.label || '').slice(0, 80) || null,
        },
        page: window.location.pathname.slice(0, 120),
        field: (input.name || input.id || '').slice(0, 80) || null,
    };

    const segment = buildExifSegment({
        date: now,
        make: 'IMPACT',
        model: state.deviceModel || 'Kamera perangkat',
        software: SOFTWARE,
        userComment: asciiJson(metadata),
        width,
        height,
        gps,
    });
    const bytes = insertExif(new Uint8Array(await blob.arrayBuffer()), segment);
    const stamp = `${now.getFullYear()}${pad2(now.getMonth() + 1)}${pad2(now.getDate())}_${pad2(now.getHours())}${pad2(now.getMinutes())}${pad2(now.getSeconds())}`;
    const file = new File([bytes], `${FILE_PREFIX}${stamp}_${captureId.slice(0, 8)}.jpg`, { type: 'image/jpeg', lastModified: now.getTime() });
    file.impactCaptureId = captureId;
    return file;
}

function drawWatermark(context, width, height, date, gps, captureId) {
    const size = Math.max(14, Math.round(Math.max(width, height) * 0.016));
    const lines = [
        `${pad2(date.getDate())}/${pad2(date.getMonth() + 1)}/${date.getFullYear()} ${pad2(date.getHours())}:${pad2(date.getMinutes())}:${pad2(date.getSeconds())} ${zoneLabel(date)}`,
        gps
            ? `${gps.latitude.toFixed(6)}, ${gps.longitude.toFixed(6)}${gps.accuracy === null ? '' : ` ±${Math.round(gps.accuracy)} m`}`
            : 'Lokasi GPS tidak tersedia',
        `IMPACT Live Camera · ${captureId.slice(0, 8)}`,
    ];
    const lineHeight = Math.round(size * 1.35);
    const padding = Math.round(size * 0.7);
    const boxHeight = lines.length * lineHeight + padding * 2;

    context.save();
    context.fillStyle = 'rgba(15, 23, 42, 0.55)';
    context.fillRect(0, height - boxHeight, width, boxHeight);
    context.fillStyle = '#ffffff';
    context.textBaseline = 'top';
    context.font = `600 ${size}px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif`;
    lines.forEach((line, index) => {
        context.fillText(line, padding, height - boxHeight + padding + index * lineHeight, width - padding * 2);
    });
    context.restore();
}

function zoneLabel(date) {
    const offset = exifOffset(date);
    return { '+07:00': 'WIB', '+08:00': 'WITA', '+09:00': 'WIT' }[offset] || `UTC${offset}`;
}

// ---------------------------------------------------------------------------
// Tampilan
// ---------------------------------------------------------------------------

function buildCameraUi(multiple) {
    const root = el('div', 'fixed inset-0 z-[9999] flex flex-col bg-black text-white', {
        role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Kamera eviden',
    });

    const header = el('div', 'flex items-center justify-between gap-3 px-4 pb-3 pt-[max(0.75rem,env(safe-area-inset-top))]');
    const close = button('flex h-10 w-10 items-center justify-center rounded-full bg-white/10 hover:bg-white/20',
        icon(ICONS.close, 'h-6 w-6'), null, 'Tutup kamera');
    const title = el('div', 'min-w-0 flex-1');
    title.append(
        el('p', 'text-sm font-semibold', {}, 'Kamera Eviden'),
        el('p', 'text-[11px] text-white/70', {}, 'Foto langsung dari kamera · galeri tidak dipakai'),
    );
    const gpsChip = el('span', 'shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold', { 'aria-live': 'polite' });
    header.append(close, title, gpsChip);

    const stage = el('div', 'relative flex-1 overflow-hidden');
    const video = el('video', 'h-full w-full object-contain', { playsinline: '', muted: '', autoplay: '' });
    video.muted = true;
    const flashLayer = el('div', 'pointer-events-none absolute inset-0 bg-white opacity-0 transition-opacity duration-150');
    const message = el('div', 'absolute inset-0 hidden flex-col items-center justify-center gap-4 bg-black/80 p-6 text-center');
    const toastBox = el('div', 'pointer-events-none absolute inset-x-4 top-4 hidden rounded-lg bg-slate-900/90 px-3 py-2 text-center text-xs font-semibold', { role: 'status' });
    const reviewBox = el('div', 'absolute inset-0 hidden flex-col bg-black');
    stage.append(video, flashLayer, toastBox, message, reviewBox);

    const footer = el('div', 'px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]');
    const draftsWrap = el('div', 'mb-3 hidden');
    const draftsTitle = el('p', 'mb-1.5 text-[11px] font-semibold text-amber-300');
    const draftsStrip = el('div', 'flex gap-2 overflow-x-auto');
    draftsWrap.append(draftsTitle, draftsStrip);
    const strip = el('div', 'mb-3 flex min-h-0 gap-2 overflow-x-auto');
    const controls = el('div', 'flex items-center justify-between');
    const counter = el('span', 'w-24 text-xs font-semibold text-white/80');
    const shutter = button('flex h-[72px] w-[72px] items-center justify-center rounded-full border-4 border-white bg-white/20 disabled:opacity-40',
        '<span class="block h-14 w-14 rounded-full bg-white"></span>', null, 'Ambil foto');
    shutter.disabled = true;
    const done = button('w-24 rounded-lg bg-blue-600 px-3 py-2.5 text-sm font-semibold disabled:bg-white/10 disabled:text-white/40', 'Selesai');
    done.disabled = true;
    controls.append(counter, shutter, multiple ? done : el('span', 'w-24'));
    footer.append(draftsWrap, ...(multiple ? [strip] : []), controls);

    root.append(header, stage, footer);

    let toastTimer = null;
    let draftUrls = [];
    return {
        root, close, video, shutter, done,
        gps(state) {
            const accuracy = state.fix?.coords?.accuracy;
            const map = {
                ok: [`GPS ±${Math.round(accuracy ?? 0)} m`, accuracy <= 50 ? 'bg-emerald-600' : 'bg-amber-500'],
                pending: ['Mencari GPS…', 'bg-amber-500'],
                denied: ['Lokasi ditolak', 'bg-red-600'],
                timeout: ['GPS lemah', 'bg-amber-600'],
                unavailable: ['GPS tidak tersedia', 'bg-red-600'],
            };
            const [text, color] = map[state.gpsStatus] || map.pending;
            gpsChip.textContent = text;
            gpsChip.className = `shrink-0 rounded-full px-2.5 py-1 text-[11px] font-semibold ${color}`;
        },
        showError(text) {
            shutter.disabled = true;
            message.replaceChildren(
                Object.assign(el('div', 'text-white/70'), { innerHTML: icon(ICONS.cameraOff, 'h-10 w-10') }),
                el('p', 'max-w-xs text-sm leading-relaxed', {}, text),
                button('rounded-lg bg-white px-4 py-2.5 text-sm font-semibold text-slate-900', 'Tutup', () => close.click()),
            );
            message.classList.remove('hidden');
            message.classList.add('flex');
        },
        toast(text) {
            toastBox.textContent = text;
            toastBox.classList.remove('hidden');
            clearTimeout(toastTimer);
            toastTimer = setTimeout(() => toastBox.classList.add('hidden'), 2500);
        },
        flash() {
            flashLayer.classList.replace('opacity-0', 'opacity-70');
            setTimeout(() => flashLayer.classList.replace('opacity-70', 'opacity-0'), 120);
        },
        renderDrafts(drafts, onPick) {
            draftUrls.forEach((url) => URL.revokeObjectURL(url));
            draftUrls = [];
            if (!drafts.length) {
                draftsWrap.classList.add('hidden');
                draftsStrip.replaceChildren();
                return;
            }
            draftsTitle.textContent = `Foto tersimpan belum dikirim (${drafts.length}) · ketuk untuk pakai`;
            draftsWrap.classList.remove('hidden');
            draftsStrip.replaceChildren(...drafts.map((draft, index) => {
                const item = button('relative h-14 w-14 shrink-0 overflow-hidden rounded-lg border-2 border-amber-400', '', () => onPick(draft), `Pakai foto tersimpan ${index + 1}`);
                window.ImpactEvidenceQueue?.store?.captureFile(draft.id).then((file) => {
                    if (!file) return;
                    const url = URL.createObjectURL(file);
                    draftUrls.push(url);
                    item.append(el('img', 'h-full w-full object-cover', { src: url, alt: '' }));
                });
                return item;
            }));
        },
        renderShots(shots, onRemove = this._onRemove) {
            this._onRemove = onRemove;
            strip.replaceChildren(...shots.map((shot, index) => {
                const item = el('div', 'relative h-16 w-16 shrink-0 overflow-hidden rounded-lg border border-white/30');
                item.append(el('img', 'h-full w-full object-cover', { src: shot.url, alt: `Foto ${index + 1}` }));
                item.append(button('absolute right-0.5 top-0.5 flex h-6 w-6 items-center justify-center rounded-full bg-red-600 text-xs',
                    icon(ICONS.close, 'h-3.5 w-3.5'), () => onRemove(shot), `Hapus foto ${index + 1}`));
                return item;
            }));
            counter.textContent = shots.length ? `${shots.length} foto` : '';
            done.disabled = shots.length === 0;
            done.textContent = shots.length ? `Selesai (${shots.length})` : 'Selesai';
        },
        review(url, onUse, onRetake) {
            const actions = el('div', 'grid grid-cols-2 gap-3 p-4 pb-[max(1rem,env(safe-area-inset-bottom))]');
            const hide = () => {
                reviewBox.classList.add('hidden');
                reviewBox.classList.remove('flex');
                footer.classList.remove('hidden');
            };
            actions.append(
                button('rounded-lg border border-white/30 px-4 py-3 text-sm font-semibold', 'Ulangi', () => { hide(); onRetake(); }),
                button('rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold', 'Gunakan foto', () => onUse()),
            );
            reviewBox.replaceChildren(
                el('img', 'min-h-0 flex-1 object-contain', { src: url, alt: 'Pratinjau foto' }),
                actions,
            );
            reviewBox.classList.remove('hidden');
            reviewBox.classList.add('flex');
            footer.classList.add('hidden');
        },
    };
}

// ---------------------------------------------------------------------------
// Utilitas
// ---------------------------------------------------------------------------

function el(tag, className = '', attributes = {}, text = null) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value));
    if (text !== null) node.textContent = text;
    return node;
}

function button(className, html, onClick = null, ariaLabel = null) {
    const node = el('button', className, { type: 'button' });
    node.innerHTML = html;
    if (ariaLabel) node.setAttribute('aria-label', ariaLabel);
    if (onClick) node.addEventListener('click', onClick);
    return node;
}

function icon(paths, className = 'h-5 w-5') {
    return `<svg class="${className}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${paths}</svg>`;
}

const ICONS = {
    close: '<path d="M6 6l12 12M18 6L6 18"/>',
    camera: '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/>',
    file: '<path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M12 18v-6m0 0l-2.5 2.5M12 12l2.5 2.5"/>',
    cameraOff: '<path d="M3 3l18 18M9 5h6l2 3h3v10M16.5 19H4V8h3"/><path d="M10 10.5a3.5 3.5 0 004.5 4.5"/>',
};

function escapeHtml(text) {
    return String(text).replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
}

function isStandalone() {
    return window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;
}

const pad2 = (value) => String(value).padStart(2, '0');
const round = (value, digits) => Math.round(value * 10 ** digits) / 10 ** digits;
