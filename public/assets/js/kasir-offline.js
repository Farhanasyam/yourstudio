/**
 * Offline support for the cashier.
 *
 * - Sales that could not reach the server are kept in a queue in this browser (per user)
 *   and sent again automatically when the connection is back. Every sale carries a
 *   client_uuid, so the server never records the same sale twice, however often it is retried.
 * - The item catalog (names, prices, barcodes, stock) is kept here too, so scanning works
 *   instantly and without a connection.
 * - A shift can be opened without a connection. It is sent before the queued sales, so the server
 *   can put each sale in the shift that was open when it happened.
 *
 * Loaded on every page, so queued sales also sync while the cashier is on another page.
 */
(function () {
    'use strict';

    var userMeta = document.querySelector('meta[name="user-id"]');
    var userId = userMeta ? userMeta.content : null;
    if (!userId) return; // not logged in

    var QUEUE_KEY = 'kasir_queue_' + userId;
    var CATALOG_KEY = 'kasir_catalog_' + userId;
    var SHIFT_KEY = 'kasir_shift_' + userId;               // newest shift state from the server
    var SHIFT_PENDING_KEY = 'kasir_shift_pending_' + userId; // shift opened here, not sent yet
    var SYNC_INTERVAL_MS = 30000;
    var REQUEST_TIMEOUT_MS = 10000;

    var syncing = false;
    var csrfToken = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    // ---------- storage (localStorage may be unavailable; never let that break the page) ----------
    function read(key, fallback) {
        try {
            var raw = localStorage.getItem(key);
            return raw ? JSON.parse(raw) : fallback;
        } catch (e) {
            return fallback;
        }
    }

    function write(key, value) {
        try {
            localStorage.setItem(key, JSON.stringify(value));
            return true;
        } catch (e) {
            return false;
        }
    }

    function emit() {
        document.dispatchEvent(new CustomEvent('kasir-offline:changed', { detail: status() }));
    }

    // ---------- queue ----------
    function getQueue() {
        return read(QUEUE_KEY, []);
    }

    function saveQueue(queue) {
        var ok = write(QUEUE_KEY, queue);
        emit();
        return ok;
    }

    function enqueue(sale) {
        var queue = getQueue();
        if (!queue.some(function (s) { return s.client_uuid === sale.client_uuid; })) {
            queue.push(sale);
        }
        return saveQueue(queue);
    }

    function status() {
        var queue = getQueue();
        return {
            online: navigator.onLine,
            syncing: syncing,
            pending: queue.filter(function (s) { return !s.failed; }).length,
            failed: queue.filter(function (s) { return s.failed; }),
            shiftPending: !!getPendingShift(),
            catalogAt: (read(CATALOG_KEY, null) || {}).generated_at || null,
        };
    }

    // ---------- helpers ----------
    function uuid() {
        if (window.crypto && crypto.randomUUID) return crypto.randomUUID();
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) {
            var r = Math.random() * 16 | 0;
            return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
        });
    }

    // Receipt number for sales made offline; the server keeps it when syncing
    function offlineCode(date) {
        var d = date || new Date();
        var p = function (n) { return String(n).padStart(2, '0'); };
        return 'OFF-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds())
            + '-' + String(Math.floor(Math.random() * 10000)).padStart(4, '0');
    }

    function fetchWithTimeout(url, options, timeoutMs) {
        var controller = window.AbortController ? new AbortController() : null;
        var timer = controller ? setTimeout(function () { controller.abort(); }, timeoutMs || REQUEST_TIMEOUT_MS) : null;
        var opts = Object.assign({ credentials: 'same-origin' }, options || {});
        if (controller) opts.signal = controller.signal;
        return fetch(url, opts).finally(function () { if (timer) clearTimeout(timer); });
    }

    function postJson(url, payload) {
        return fetchWithTimeout(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(payload),
        });
    }

    function postSale(payload) {
        return postJson('/kasir/transaction', payload);
    }

    // ---------- shift ----------
    // Server states carry the time they were made (`at`) and the newest wins: the offline copy of the
    // Kasir page may still show a shift that has been closed since.
    var pageShift = null;
    try {
        pageShift = JSON.parse((document.querySelector('meta[name="cash-shift"]') || {}).content || 'null');
    } catch (e) { /* page saved before this existed */ }
    var shiftState = read(SHIFT_KEY, null);
    noteShift(pageShift);

    function noteShift(state) {
        if (!state || (shiftState && shiftState.at > state.at)) return;
        shiftState = state;
        write(SHIFT_KEY, state);
        emit();
    }

    function getPendingShift() {
        return read(SHIFT_PENDING_KEY, null);
    }

    function removePendingShift(clientUuid) {
        var pending = getPendingShift();
        if (!pending || pending.client_uuid !== clientUuid) return;
        try { localStorage.removeItem(SHIFT_PENDING_KEY); } catch (e) { /* nothing to remove */ }
        emit();
    }

    // { required, open, pending, id, opened_at }
    function shift() {
        var pending = getPendingShift();
        var state = shiftState || { required: false, id: null, opened_at: null };
        return {
            required: !!state.required,
            open: !!(pending || state.id),
            pending: !!pending,
            id: pending ? null : state.id,
            opened_at: pending ? pending.opened_at : state.opened_at,
        };
    }

    // Resolves to the server's answer { success, message }; rejects when it must be tried again later
    function postShift(payload, retried) {
        return postJson('/shifts', payload).then(function (res) {
            if (res.status === 419 && !retried) {
                return refreshCatalog().then(function () { return postShift(payload, true); });
            }
            if (res.redirected || (res.status !== 409 && res.status !== 422 && !res.ok)) {
                throw new Error('HTTP ' + res.status);
            }
            return res.json().then(function (data) {
                noteShift(data.shift);
                return data;
            });
        });
    }

    // Resolves to { success, message, offline }
    function openShift(openingCash) {
        var payload = { client_uuid: uuid(), opening_cash: openingCash, opened_at: new Date().toISOString() };

        function keep() {
            if (!write(SHIFT_PENDING_KEY, Object.assign({ offline: true }, payload))) {
                return { success: false, message: 'Shift gagal disimpan: penyimpanan browser penuh atau diblokir.' };
            }
            emit();
            return { success: true, offline: true, message: 'Shift dibuka offline, dikirim otomatis saat internet kembali.' };
        }

        // Same client_uuid, so a shift that did reach the server is not opened twice
        return navigator.onLine ? postShift(payload).catch(keep) : Promise.resolve(keep());
    }

    // Send the shift opened offline, if any. Rejects when the server can't be reached.
    function sendShift() {
        var pending = getPendingShift();
        if (!pending) return Promise.resolve();
        return postShift(pending).then(function (data) {
            // Refused: sending it again won't help. Its sales are still accepted and an admin is told.
            if (!data.success) console.warn('Shift offline ditolak:', data.message);
            removePendingShift(pending.client_uuid);
        });
    }

    // Another tab opened a shift or got a newer state
    window.addEventListener('storage', function (e) {
        if (e.key !== SHIFT_KEY && e.key !== SHIFT_PENDING_KEY) return;
        shiftState = read(SHIFT_KEY, shiftState);
        emit();
    });

    // ---------- catalog ----------
    function getCatalog() {
        return read(CATALOG_KEY, null);
    }

    function refreshCatalog() {
        return fetchWithTimeout('/kasir/catalog', { headers: { 'Accept': 'application/json' } })
            .then(function (res) {
                if (!res.ok || res.redirected) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (data) {
                if (data.csrf_token) csrfToken = data.csrf_token;
                write(CATALOG_KEY, data);
                noteShift(data.shift);
                emit();
                document.dispatchEvent(new CustomEvent('kasir-offline:catalog', { detail: data }));
                return data;
            });
    }

    // After a sale, lower the local stock so the next scans see it (also while offline)
    function adjustCatalogStock(lines) {
        var catalog = getCatalog();
        if (!catalog) return;
        lines.forEach(function (line) {
            catalog.items.forEach(function (item) {
                if (item.id === line.id) item.stock -= line.quantity;
            });
        });
        write(CATALOG_KEY, catalog);
    }

    // ---------- sync ----------
    function syncQueue() {
        if (syncing || !navigator.onLine) return Promise.resolve(status());
        var pending = getQueue().filter(function (s) { return !s.failed; });
        if (!pending.length && !getPendingShift()) return Promise.resolve(status());

        syncing = true;
        emit();
        var refreshedToken = false;

        function sendNext(i) {
            if (i >= pending.length) return Promise.resolve();
            var sale = pending[i];
            return postSale(sale).then(function (res) {
                if (res.status === 419 && !refreshedToken) {
                    // Page (and its CSRF token) may be older than the session: get a fresh one and retry
                    refreshedToken = true;
                    return refreshCatalog().then(function () { return sendNext(i); });
                }
                if (res.status === 401 || res.status === 419 || res.redirected) {
                    throw new Error('Sesi login berakhir. Login ulang untuk mengirim transaksi offline.');
                }
                return res.json().catch(function () { return {}; }).then(function (data) {
                    var queue = getQueue();
                    if (res.ok && data.success) {
                        saveQueue(queue.filter(function (s) { return s.client_uuid !== sale.client_uuid; }));
                    } else if (res.status >= 400 && res.status < 500) {
                        // The server looked at it and refused: retrying won't help, an admin must check it
                        queue.forEach(function (s) {
                            if (s.client_uuid === sale.client_uuid) {
                                s.failed = true;
                                s.error = data.message || ('HTTP ' + res.status);
                            }
                        });
                        saveQueue(queue);
                    } else {
                        throw new Error(data.message || ('HTTP ' + res.status)); // server error: try again later
                    }
                    return sendNext(i + 1);
                });
            });
        }

        return sendShift().then(function () { return sendNext(0); })
            .catch(function (e) {
                console.warn('Sinkron transaksi offline tertunda:', e.message);
                document.dispatchEvent(new CustomEvent('kasir-offline:error', { detail: e.message }));
            })
            .finally(function () {
                syncing = false;
                emit();
            })
            .then(status);
    }

    function retryFailed(clientUuid) {
        var queue = getQueue();
        queue.forEach(function (s) {
            if (!clientUuid || s.client_uuid === clientUuid) {
                delete s.failed;
                delete s.error;
            }
        });
        saveQueue(queue);
        return syncQueue();
    }

    window.addEventListener('online', function () { emit(); syncQueue(); });
    window.addEventListener('offline', emit);
    setInterval(syncQueue, SYNC_INTERVAL_MS);
    document.addEventListener('DOMContentLoaded', function () { setTimeout(syncQueue, 1500); });

    // Logging out would leave queued sales in this browser only; warn first
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var action = form.getAttribute('action') || '';
        if (!/\/logout$/.test(action)) return;
        var pendingCount = getQueue().length;
        if (!pendingCount && !getPendingShift()) return;
        e.preventDefault();
        var text = (pendingCount ? pendingCount + ' transaksi offline' : 'Shift yang dibuka offline') + ' belum terkirim ke server. Jangan hapus data browser ini: '
            + 'datanya akan dikirim otomatis saat Anda login lagi di browser ini.';
        // SweetAlert comes from a CDN; when offline and not cached, fall back to the browser dialog
        if (!window.Swal) {
            if (window.confirm(text + '\n\nTetap logout?')) form.submit();
            return;
        }
        Swal.fire({
            title: 'Tetap logout?',
            text: text,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, Logout',
            cancelButtonText: 'Batal',
            confirmButtonColor: '#b83a35',
            reverseButtons: true
        }).then(function (result) {
            if (result.isConfirmed) form.submit(); // form.submit() does not fire this listener again
        });
    }, true);

    window.KasirOffline = {
        getQueue: getQueue,
        enqueue: enqueue,
        status: status,
        syncQueue: syncQueue,
        retryFailed: retryFailed,
        getCatalog: getCatalog,
        refreshCatalog: refreshCatalog,
        adjustCatalogStock: adjustCatalogStock,
        postSale: postSale,
        shift: shift,
        openShift: openShift,
        sendShift: sendShift,
        uuid: uuid,
        offlineCode: offlineCode,
    };
})();
