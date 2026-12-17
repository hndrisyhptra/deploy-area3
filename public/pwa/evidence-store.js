/*
 * Antrean eviden IMPACT di HP (IndexedDB) + mesin sinkron.
 *
 * Dipakai bersama oleh halaman (window) dan service worker (importScripts),
 * jadi ditulis sebagai skrip biasa tanpa bundler. Prinsip:
 *
 * - Simpan dulu, kirim kemudian. Foto Kamera Live ditulis ke IndexedDB saat
 *   shutter ditekan; setiap unggahan disimpan sebagai "permintaan" lengkap
 *   (URL, field, berkas) sebelum dikirim. Crash, reload, atau sinyal putus
 *   tidak menghilangkan eviden.
 * - Data lokal baru dihapus setelah server memberi tanda terima (HTTP 2xx).
 * - Setiap permintaan memakai UUID sebagai X-Idempotency-Key, sehingga kirim
 *   ulang tidak membuat eviden ganda di server.
 * - Permintaan hanya dikirim oleh akun pemiliknya.
 */
(function (global) {
    'use strict';

    var DB_NAME = 'impact-evidence';
    var DB_VERSION = 1;
    var LIVE_PREFIX = 'IMPACT_LIVE_';
    var SESSION_URL = '/pwa/session';
    var LOCK_NAME = 'impact-evidence-sync';
    var LEASE_MS = 3 * 60 * 1000;
    var DONE_RETENTION_MS = 3 * 24 * 60 * 60 * 1000;
    var CHANNEL = 'impact-evidence';

    var dbPromise = null;

    function open() {
        if (dbPromise) return dbPromise;
        dbPromise = new Promise(function (resolve, reject) {
            var request = indexedDB.open(DB_NAME, DB_VERSION);
            request.onupgradeneeded = function () {
                var db = request.result;
                if (!db.objectStoreNames.contains('blobs')) {
                    db.createObjectStore('blobs', { keyPath: 'id' });
                }
                if (!db.objectStoreNames.contains('captures')) {
                    var captures = db.createObjectStore('captures', { keyPath: 'id' });
                    captures.createIndex('fileName', 'fileName', { unique: false });
                    captures.createIndex('status', 'status', { unique: false });
                }
                if (!db.objectStoreNames.contains('requests')) {
                    var requests = db.createObjectStore('requests', { keyPath: 'id' });
                    requests.createIndex('status', 'status', { unique: false });
                }
                if (!db.objectStoreNames.contains('meta')) {
                    db.createObjectStore('meta', { keyPath: 'key' });
                }
            };
            request.onsuccess = function () {
                var db = request.result;
                db.onversionchange = function () { db.close(); dbPromise = null; };
                resolve(db);
            };
            request.onerror = function () { dbPromise = null; reject(request.error); };
            request.onblocked = function () { reject(new Error('Database eviden terkunci oleh tab lain.')); };
        });
        return dbPromise;
    }

    /** Jalankan fn(stores) dalam satu transaksi; selesai saat transaksi commit. */
    function tx(names, mode, fn) {
        return open().then(function (db) {
            return new Promise(function (resolve, reject) {
                var transaction = db.transaction(names, mode);
                var stores = {};
                names.forEach(function (name) { stores[name] = transaction.objectStore(name); });
                var result;
                try {
                    result = fn(stores, transaction);
                } catch (error) {
                    transaction.abort();
                    reject(error);
                    return;
                }
                transaction.oncomplete = function () { resolve(result && result.__value !== undefined ? result.__value : result); };
                transaction.onerror = function () { reject(transaction.error); };
                transaction.onabort = function () { reject(transaction.error || new Error('Transaksi dibatalkan.')); };
            });
        });
    }

    function req(request) {
        return new Promise(function (resolve, reject) {
            request.onsuccess = function () { resolve(request.result); };
            request.onerror = function () { reject(request.error); };
        });
    }

    function getAll(storeName) {
        return open().then(function (db) {
            return req(db.transaction([storeName], 'readonly').objectStore(storeName).getAll());
        });
    }

    function get(storeName, key) {
        return open().then(function (db) {
            return req(db.transaction([storeName], 'readonly').objectStore(storeName).get(key));
        });
    }

    function uuid() {
        if (global.crypto && global.crypto.randomUUID) return global.crypto.randomUUID();
        var bytes = new Uint8Array(16);
        global.crypto.getRandomValues(bytes);
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;
        var hex = Array.prototype.map.call(bytes, function (b) { return (b + 0x100).toString(16).slice(1); }).join('');
        return hex.slice(0, 8) + '-' + hex.slice(8, 12) + '-' + hex.slice(12, 16) + '-' + hex.slice(16, 20) + '-' + hex.slice(20);
    }

    function notify(detail) {
        try {
            if (typeof BroadcastChannel !== 'undefined') {
                var channel = new BroadcastChannel(CHANNEL);
                channel.postMessage(detail || { type: 'changed' });
                channel.close();
            }
        } catch (error) { /* abaikan */ }
        if (typeof global.dispatchEvent === 'function' && typeof CustomEvent !== 'undefined' && global.document) {
            global.dispatchEvent(new CustomEvent('impact:evidence-queue', { detail: detail || { type: 'changed' } }));
        }
    }

    function isLiveCaptureName(name) {
        return typeof name === 'string' && name.indexOf(LIVE_PREFIX) === 0;
    }

    // -----------------------------------------------------------------
    // Foto tangkapan (draft) — tersimpan sejak shutter ditekan
    // -----------------------------------------------------------------

    function saveCapture(capture) {
        var blobId = 'cap-' + capture.id;
        return tx(['blobs', 'captures'], 'readwrite', function (s) {
            s.blobs.put({ id: blobId, blob: capture.blob, name: capture.fileName, type: capture.type || 'image/jpeg', size: capture.blob.size, createdAt: Date.now() });
            s.captures.put({
                id: capture.id,
                blobId: blobId,
                fileName: capture.fileName,
                type: capture.type || 'image/jpeg',
                size: capture.blob.size,
                userId: capture.userId != null ? String(capture.userId) : null,
                page: capture.page || null,
                field: capture.field || null,
                status: 'draft',
                requestId: null,
                createdAt: Date.now(),
            });
        }).then(function () { notify({ type: 'capture-saved' }); });
    }

    function listCaptures(filter) {
        filter = filter || {};
        return getAll('captures').then(function (rows) {
            return rows.filter(function (row) {
                if (filter.status && row.status !== filter.status) return false;
                if (filter.userId != null && row.userId !== String(filter.userId)) return false;
                if (filter.page && row.page !== filter.page) return false;
                if (filter.field && row.field !== filter.field) return false;
                return true;
            }).sort(function (a, b) { return a.createdAt - b.createdAt; });
        });
    }

    /** Kembalikan File dari draft (untuk dipakai ulang di input). */
    function captureFile(captureId) {
        return get('captures', captureId).then(function (capture) {
            if (!capture) return null;
            return get('blobs', capture.blobId).then(function (row) {
                if (!row) return null;
                return new File([row.blob], capture.fileName, { type: capture.type, lastModified: capture.createdAt });
            });
        });
    }

    function deleteCapture(captureId) {
        return tx(['blobs', 'captures', 'requests'], 'readwrite', function (s) {
            var out = { __value: true };
            s.captures.get(captureId).onsuccess = function (event) {
                var capture = event.target.result;
                if (!capture) return;
                s.captures.delete(captureId);
                s.requests.getAll().onsuccess = function (e) {
                    var used = e.target.result.some(function (request) {
                        return request.status !== 'done' && (request.fields || []).some(function (f) { return f.blobId === capture.blobId; });
                    });
                    if (!used) s.blobs.delete(capture.blobId);
                };
            };
            return out;
        }).then(function () { notify({ type: 'capture-deleted' }); });
    }

    // -----------------------------------------------------------------
    // Permintaan unggahan
    // -----------------------------------------------------------------

    /**
     * Simpan satu unggahan sebelum dikirim.
     * entries: array [name, string|File] dari FormData.
     */
    function enqueueRequest(options) {
        var entries = options.entries || [];
        var fileEntries = entries.filter(function (entry) { return entry[1] instanceof Blob; });

        return getAll('captures').then(function (captures) {
            var byName = {};
            captures.forEach(function (capture) { byName[capture.fileName] = capture; });

            var id = uuid();
            var now = Date.now();
            var newBlobs = [];
            var captureIds = [];
            var fields = entries.map(function (entry, index) {
                var name = entry[0];
                var value = entry[1];
                if (!(value instanceof Blob)) {
                    return { name: name, kind: 'text', value: String(value) };
                }
                var fileName = value.name || ('berkas-' + index);
                var capture = isLiveCaptureName(fileName) ? byName[fileName] : null;
                if (capture) {
                    captureIds.push(capture.id);
                    return { name: name, kind: 'blob', blobId: capture.blobId, filename: fileName, type: capture.type };
                }
                var blobId = 'req-' + id + '-' + index;
                newBlobs.push({ id: blobId, blob: value, name: fileName, type: value.type || 'application/octet-stream', size: value.size, createdAt: now });
                return { name: name, kind: 'blob', blobId: blobId, filename: fileName, type: value.type || 'application/octet-stream' };
            });

            var record = {
                id: id,
                userId: options.userId != null ? String(options.userId) : null,
                url: options.url,
                method: 'POST',
                mode: options.mode || 'fetch',
                label: options.label || null,
                page: options.page || null,
                fields: fields,
                captureIds: captureIds,
                fileCount: fileEntries.length,
                status: 'pending',
                attempts: 0,
                nextAttemptAt: 0,
                leaseUntil: 0,
                lastStatus: null,
                lastMessage: null,
                redirect: null,
                createdAt: now,
                updatedAt: now,
            };

            return tx(['blobs', 'captures', 'requests'], 'readwrite', function (s) {
                newBlobs.forEach(function (blob) { s.blobs.put(blob); });
                captureIds.forEach(function (captureId) {
                    s.captures.get(captureId).onsuccess = function (event) {
                        var capture = event.target.result;
                        if (!capture) return;
                        capture.status = 'queued';
                        capture.requestId = id;
                        s.captures.put(capture);
                    };
                });
                s.requests.put(record);
                return { __value: record };
            });
        }).then(function (record) {
            notify({ type: 'request-queued', id: record.id });
            return record;
        });
    }

    function listRequests() {
        return getAll('requests').then(function (rows) {
            return rows.sort(function (a, b) { return a.createdAt - b.createdAt; });
        });
    }

    function updateRequest(id, patch) {
        return tx(['requests'], 'readwrite', function (s) {
            s.requests.get(id).onsuccess = function (event) {
                var record = event.target.result;
                if (!record) return;
                Object.keys(patch).forEach(function (key) { record[key] = patch[key]; });
                record.updatedAt = Date.now();
                s.requests.put(record);
            };
        });
    }

    /** Hapus blob milik permintaan yang tidak lagi dipakai draft/permintaan lain. */
    function releaseRequestData(s, record, keepCapturesAsDraft) {
        var blobIds = (record.fields || []).filter(function (f) { return f.kind === 'blob'; }).map(function (f) { return f.blobId; });
        s.captures.getAll().onsuccess = function (event) {
            var captures = event.target.result;
            s.requests.getAll().onsuccess = function (e) {
                var others = e.target.result.filter(function (r) { return r.id !== record.id && r.status !== 'done'; });
                blobIds.forEach(function (blobId) {
                    var capture = captures.filter(function (c) { return c.blobId === blobId; })[0];
                    var usedByOther = others.some(function (r) { return (r.fields || []).some(function (f) { return f.blobId === blobId; }); });
                    if (capture && keepCapturesAsDraft) {
                        capture.status = 'draft';
                        capture.requestId = null;
                        s.captures.put(capture);
                        return;
                    }
                    if (capture) s.captures.delete(capture.id);
                    if (!usedByOther) s.blobs.delete(blobId);
                });
            };
        };
    }

    function deleteRequest(id) {
        return tx(['blobs', 'captures', 'requests'], 'readwrite', function (s) {
            s.requests.get(id).onsuccess = function (event) {
                var record = event.target.result;
                if (!record) return;
                // Foto Kamera Live dikembalikan menjadi draft agar tidak hilang.
                releaseRequestData(s, record, true);
                s.requests.delete(id);
            };
        }).then(function () { notify({ type: 'request-deleted', id: id }); });
    }

    function retryRequest(id) {
        return updateRequest(id, { status: 'pending', nextAttemptAt: 0, leaseUntil: 0 }).then(function () {
            notify({ type: 'request-retry', id: id });
        });
    }

    function markDone(record, status, body) {
        return tx(['blobs', 'captures', 'requests'], 'readwrite', function (s) {
            releaseRequestData(s, record, false);
            record.status = 'done';
            record.lastStatus = status;
            record.lastMessage = (body && body.message) || 'Eviden berhasil dikirim.';
            record.redirect = (body && body.redirect) || null;
            record.fields = [];
            record.leaseUntil = 0;
            record.updatedAt = Date.now();
            record.doneAt = Date.now();
            s.requests.put(record);
        });
    }

    function markFailed(record, status, body) {
        return tx(['blobs', 'captures', 'requests'], 'readwrite', function (s) {
            record.status = 'failed';
            record.lastStatus = status;
            record.lastMessage = messageFrom(body, status);
            // Body asli server (message + errors) diteruskan ke halaman pemanggil.
            record.lastBody = body && typeof body === 'object' ? body : null;
            record.leaseUntil = 0;
            record.updatedAt = Date.now();
            s.requests.put(record);
            // Foto tetap tersimpan dan bisa dipakai ulang dari kamera.
            (record.captureIds || []).forEach(function (captureId) {
                s.captures.get(captureId).onsuccess = function (event) {
                    var capture = event.target.result;
                    if (!capture) return;
                    capture.status = 'draft';
                    capture.requestId = null;
                    s.captures.put(capture);
                };
            });
        });
    }

    function messageFrom(body, status) {
        if (body && body.errors) {
            var keys = Object.keys(body.errors);
            if (keys.length && body.errors[keys[0]] && body.errors[keys[0]][0]) return String(body.errors[keys[0]][0]);
        }
        if (body && body.message) return String(body.message);
        if (status === 413) return 'Ukuran foto melebihi batas server.';
        if (status === 403) return 'Akun Anda tidak dapat mengunggah pada tahap LOP ini.';
        return 'Server menolak unggahan (HTTP ' + status + ').';
    }

    function backoff(attempts) {
        var seconds = Math.min(300, 5 * Math.pow(2, Math.max(0, attempts - 1)));
        return Date.now() + seconds * 1000;
    }

    function purgeDone() {
        var limit = Date.now() - DONE_RETENTION_MS;
        return tx(['requests'], 'readwrite', function (s) {
            s.requests.getAll().onsuccess = function (event) {
                event.target.result.forEach(function (record) {
                    if (record.status === 'done' && (record.doneAt || record.updatedAt) < limit) s.requests.delete(record.id);
                });
            };
        });
    }

    // -----------------------------------------------------------------
    // Sinkron
    // -----------------------------------------------------------------

    function withLock(fn) {
        if (global.navigator && global.navigator.locks && global.navigator.locks.request) {
            return global.navigator.locks.request(LOCK_NAME, { ifAvailable: false }, fn);
        }
        return fn();
    }

    function readJson(response) {
        var type = response.headers.get('Content-Type') || '';
        if (type.indexOf('application/json') === -1) return Promise.resolve(null);
        return response.json().catch(function () { return null; });
    }

    function fetchSession(fetchImpl) {
        return fetchImpl(SESSION_URL, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then(function (response) {
            if (response.status === 401 || response.status === 419 || (response.redirected && /\/login/.test(response.url))) {
                return { auth: false };
            }
            if (!response.ok) return { error: 'HTTP ' + response.status };
            return readJson(response).then(function (body) {
                if (!body || body.user_id == null || !body.csrf_token) return { auth: false };
                return { auth: true, userId: String(body.user_id), token: body.csrf_token };
            });
        }, function () {
            return { offline: true };
        });
    }

    function buildBody(record, token) {
        var ids = record.fields.filter(function (f) { return f.kind === 'blob'; }).map(function (f) { return f.blobId; });
        return Promise.all(ids.map(function (id) { return get('blobs', id); })).then(function (rows) {
            var blobs = {};
            rows.forEach(function (row) { if (row) blobs[row.id] = row; });
            var body = new FormData();
            var missing = [];
            record.fields.forEach(function (field) {
                if (field.kind === 'text') {
                    body.append(field.name, field.name === '_token' ? token : field.value);
                    return;
                }
                var row = blobs[field.blobId];
                if (!row) { missing.push(field.filename); return; }
                body.append(field.name, new File([row.blob], field.filename, { type: field.type || row.type }));
            });
            if (missing.length) throw new Error('Berkas antrean hilang dari penyimpanan HP: ' + missing.join(', '));
            return body;
        });
    }

    /**
     * Kirim permintaan yang tertunda.
     * options.fetch  : implementasi fetch (default global.fetch)
     * options.only   : id permintaan tertentu (opsional)
     * Hasil: { sent, failed, remaining, auth, offline, results: {id: {state, status, body}} }
     */
    function sync(options) {
        options = options || {};
        var fetchImpl = options.fetch || global.fetch.bind(global);
        var summary = { sent: 0, failed: 0, remaining: 0, auth: true, offline: false, results: {} };

        return withLock(function () {
            return listRequests().then(function (all) {
                var now = Date.now();
                // Dengan Web Locks, kunci lepas otomatis saat halaman/SW mati,
                // jadi status 'uploading' yang tersisa pasti sisa crash.
                var lockedByApi = !!(global.navigator && global.navigator.locks);
                var due = all.filter(function (record) {
                    if (options.only && record.id !== options.only) return false;
                    if (['pending', 'retry', 'auth', 'uploading'].indexOf(record.status) === -1) return false;
                    if (record.status === 'uploading' && !lockedByApi && record.leaseUntil > now) return false;
                    if (!options.only && record.status === 'retry' && record.nextAttemptAt > now) return false;
                    return true;
                });
                if (!due.length) return summary;

                return fetchSession(fetchImpl).then(function (session) {
                    if (session.offline) { summary.offline = true; return summary; }
                    if (!session.auth) {
                        summary.auth = false;
                        return Promise.all(due.map(function (record) {
                            summary.results[record.id] = { state: 'auth' };
                            return updateRequest(record.id, { status: 'auth', lastMessage: 'Sesi login berakhir. Login ulang untuk mengirim.' });
                        })).then(function () { return summary; });
                    }
                    if (session.error) { summary.offline = true; return summary; }

                    var token = session.token;
                    var chain = Promise.resolve();
                    var stop = false;

                    due.forEach(function (record) {
                        chain = chain.then(function () {
                            if (stop) return;
                            if (record.userId && record.userId !== session.userId) {
                                summary.results[record.id] = { state: 'other-account' };
                                return updateRequest(record.id, { status: 'auth', lastMessage: 'Eviden ini milik akun lain. Login dengan akun tersebut untuk mengirim.' });
                            }
                            return send(record, 0);
                        });
                    });

                    function send(record, refreshes) {
                        return updateRequest(record.id, { status: 'uploading', leaseUntil: Date.now() + LEASE_MS, attempts: (record.attempts || 0) + 1 })
                            .then(function () { return buildBody(record, token); })
                            .then(function (body) {
                                return fetchImpl(record.url, {
                                    method: 'POST',
                                    body: body,
                                    credentials: 'same-origin',
                                    headers: {
                                        Accept: 'application/json',
                                        'X-Requested-With': 'XMLHttpRequest',
                                        'X-CSRF-TOKEN': token,
                                        'X-Idempotency-Key': record.id,
                                    },
                                }).then(function (response) {
                                    return readJson(response).then(function (json) { return { response: response, json: json }; });
                                }, function () { return { network: true }; });
                            }, function (error) {
                                // Berkas lokal hilang/korup: tandai perlu tindakan.
                                summary.failed++;
                                summary.results[record.id] = { state: 'failed', status: 0, body: { message: error.message } };
                                return markFailed(record, 0, { message: error.message }).then(function () { return null; });
                            })
                            .then(function (outcome) {
                                if (!outcome) return;
                                var attempts = (record.attempts || 0) + 1;
                                if (outcome.network) {
                                    stop = true;
                                    summary.offline = true;
                                    summary.results[record.id] = { state: 'queued' };
                                    return updateRequest(record.id, { status: 'retry', leaseUntil: 0, attempts: attempts, nextAttemptAt: backoff(attempts), lastMessage: 'Menunggu koneksi internet.' });
                                }
                                var status = outcome.response.status;
                                var json = outcome.json;
                                if (status >= 200 && status < 300) {
                                    summary.sent++;
                                    summary.results[record.id] = { state: 'done', status: status, body: json || {} };
                                    return markDone(record, status, json);
                                }
                                if (status === 419 && refreshes < 1) {
                                    return fetchSession(fetchImpl).then(function (fresh) {
                                        if (fresh.auth) { token = fresh.token; return send(record, refreshes + 1); }
                                        stop = true;
                                        summary.auth = false;
                                        summary.results[record.id] = { state: 'auth' };
                                        return updateRequest(record.id, { status: 'auth', leaseUntil: 0, lastMessage: 'Sesi login berakhir. Login ulang untuk mengirim.' });
                                    });
                                }
                                if (status === 401 || status === 419) {
                                    stop = true;
                                    summary.auth = false;
                                    summary.results[record.id] = { state: 'auth' };
                                    return updateRequest(record.id, { status: 'auth', leaseUntil: 0, lastMessage: 'Sesi login berakhir. Login ulang untuk mengirim.' });
                                }
                                if (status === 409 || status === 408 || status === 429 || status >= 500) {
                                    summary.results[record.id] = { state: 'queued', status: status };
                                    return updateRequest(record.id, { status: 'retry', leaseUntil: 0, attempts: attempts, lastStatus: status, nextAttemptAt: status === 409 ? Date.now() + 15000 : backoff(attempts), lastMessage: messageFrom(json, status) });
                                }
                                summary.failed++;
                                summary.results[record.id] = { state: 'failed', status: status, body: json || { message: messageFrom(json, status) } };
                                return markFailed(record, status, json);
                            });
                    }

                    return chain.then(function () { return summary; });
                });
            });
        }).then(function (result) {
            return listRequests().then(function (all) {
                result.remaining = all.filter(function (r) { return ['pending', 'retry', 'uploading', 'auth'].indexOf(r.status) !== -1; }).length;
                return purgeDone().then(function () {
                    notify({ type: 'synced', summary: { sent: result.sent, failed: result.failed, remaining: result.remaining } });
                    return result;
                });
            });
        });
    }

    // -----------------------------------------------------------------
    // Meta (pemilik cache halaman)
    // -----------------------------------------------------------------

    function getMeta(key) {
        return get('meta', key).then(function (row) { return row ? row.value : null; });
    }

    function setMeta(key, value) {
        return tx(['meta'], 'readwrite', function (s) { s.meta.put({ key: key, value: value }); });
    }

    global.ImpactEvidenceStore = {
        LIVE_PREFIX: LIVE_PREFIX,
        open: open,
        isLiveCaptureName: isLiveCaptureName,
        saveCapture: saveCapture,
        listCaptures: listCaptures,
        captureFile: captureFile,
        deleteCapture: deleteCapture,
        enqueueRequest: enqueueRequest,
        listRequests: listRequests,
        deleteRequest: deleteRequest,
        retryRequest: retryRequest,
        sync: sync,
        getMeta: getMeta,
        setMeta: setMeta,
        uuid: uuid,
    };
})(typeof self !== 'undefined' ? self : this);
