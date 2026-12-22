/**
 * Safe editing (v15.6.0): automatic drafts, the editing lock, and clear words
 * when a save does not get through. The server half is class
 * AI_Site_Importer_Drafts; editor-main.js drives this through smDrafts.start().
 *
 * Each change is kept twice: at once in this browser (IndexedDB, works
 * offline), and a little later on the server (works on another device).
 */
(function () {
    'use strict';

    const LOCAL_WAIT = 2000;     // quiet time after the last change
    const LOCAL_MAX = 8000;      // but never longer than this
    const SERVER_EVERY = 15000;
    const BEAT_EVERY = 20000;

    /** One small key-value table. Every call survives a browser without it. */
    const store = {
        run(mode, fn) {
            return new Promise(resolve => {
                try {
                    const open = indexedDB.open('smwp-drafts', 1);
                    open.onupgradeneeded = () => open.result.createObjectStore('drafts');
                    open.onerror = open.onblocked = () => resolve(null);
                    open.onsuccess = () => {
                        const db = open.result;
                        try {
                            const tx = db.transaction('drafts', mode);
                            const req = fn(tx.objectStore('drafts'));
                            tx.oncomplete = () => { db.close(); resolve(mode === 'readonly' ? req.result || null : true); };
                            tx.onerror = tx.onabort = () => { db.close(); resolve(null); };
                        } catch (e) { db.close(); resolve(null); }
                    };
                } catch (e) { resolve(null); }
            });
        },
        get(key) { return this.run('readonly', s => s.get(key)); },
        put(key, value) { return this.run('readwrite', s => s.put(value, key)); },
        drop(key) { return this.run('readwrite', s => s.delete(key)); }
    };

    function when(ms) {
        const d = new Date(ms), now = new Date();
        const time = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        if (d.toDateString() === now.toDateString()) return time;
        return d.toLocaleDateString([], { day: 'numeric', month: 'long' }) + ', ' + time;
    }

    function start(host) {
        const cfg = host.config, safe = cfg.safe_edit || {}, ui = window.smUI;
        const key = [cfg.ajax_url, safe.user, cfg.post_id].join('|');
        const sidKey = 'smwpSid_' + cfg.post_id;
        let sid = '';
        try { sid = sessionStorage.getItem(sidKey) || ''; } catch (e) { /* private window */ }
        if (!sid) {
            const b = new Uint8Array(12);
            crypto.getRandomValues(b);
            sid = Array.from(b, x => x.toString(16).padStart(2, '0')).join('');
        }
        // Kept only across a reload. While the page is open the entry is gone, so
        // a duplicated tab does not count as this window.
        try { sessionStorage.removeItem(sidKey); } catch (e) { /* private window */ }

        let token = '';
        let armed = false;        // no draft is written before an older one is dealt with
        let holding = false;      // this window has the lock
        let leaving = false;
        let quiet = null, firstChange = 0;
        let serverTimer = null, lastServer = 0, xhr = null;
        let latest = null;        // newest draft of this session
        let onServer = 0;         // its number on the server
        let from = '';            // the draft this session was restored from

        function post(action, data, opts) {
            const body = new FormData();
            body.append('action', 'smwp_edit_' + action);
            body.append('nonce', cfg.nonce);
            body.append('post_id', cfg.post_id);
            body.append('sid', sid);
            Object.keys(data || {}).forEach(k => body.append(k, data[k]));
            return fetch(cfg.ajax_url, Object.assign({ method: 'POST', body: body, credentials: 'same-origin' }, opts || {}))
                .then(r => r.json()).then(r => {
                    if (r && r.success) return r.data || {};
                    throw Object.assign(new Error('refused'), { data: (r && r.data) || {} });
                });
        }

        function setNonces(n) {
            if (!n || !n.save) return;
            cfg.nonce = n.save;
            window.dispatchEvent(new CustomEvent('smwp-nonces', { detail: n }));
        }

        /** New keys after logging in again. Resolves false while logged out. */
        function renew() {
            return post('session').then(d => { setNonces(d.nonces); return true; }, () => false);
        }

        /* ---- Drafts --------------------------------------------------- */

        function changed() {
            if (!armed) return;
            const now = Date.now();
            if (!firstChange) firstChange = now;
            clearTimeout(quiet);
            quiet = setTimeout(collect, Math.max(0, Math.min(LOCAL_WAIT, firstChange + LOCAL_MAX - now)));
        }

        function collect() {
            clearTimeout(quiet);
            firstChange = 0;
            if (armed && host.isDirty()) host.send({ type: 'ai-editor-request-draft', seq: host.seq() });
        }

        /** The canvas has answered with its present state. */
        function received(seq, snapshot) {
            if (!armed || !host.isDirty() || (latest && seq < latest.seq)) return;
            latest = { t: Date.now(), sid: sid, seq: seq, data: JSON.stringify(snapshot) };
            store.put(key, latest).then(ok => {
                if (ok && host.isDirty()) host.note('Draft kept at ' + when(latest.t) + '. Not live yet.');
            });
            planServer();
        }

        function planServer(now) {
            if (serverTimer && !now) return;
            clearTimeout(serverTimer);
            serverTimer = setTimeout(toServer, now ? 0 : Math.max(0, lastServer + SERVER_EVERY - Date.now()));
        }

        function toServer() {
            serverTimer = null;
            if (!latest || !host.isDirty() || latest.seq === onServer) return Promise.resolve();
            // Too large for this host: the copy in the browser has to do.
            if (safe.max_bytes && latest.data.length * 1.1 > safe.max_bytes) return Promise.resolve();
            lastServer = Date.now();
            const sent = latest;
            xhr = new AbortController();
            return post('draft', { t: sent.t, seq: sent.seq, data: sent.data }, { signal: xhr.signal })
                .then(() => { onServer = sent.seq; }, () => {})
                .then(() => { if (latest && latest.seq !== sent.seq) planServer(); });
        }

        function forget() {
            clearTimeout(quiet);
            clearTimeout(serverTimer);
            serverTimer = null;
            firstChange = 0;
            if (xhr) xhr.abort();
            latest = null;
            return store.drop(key);
        }

        function sayRestored() {
            ui.toast('Your work is back. Press Save when you want it live.');
        }

        /** Asks what to do with work that never reached the live page. */
        async function offer(draft, last, local) {
            const later = last && last.time > draft.t;
            const choice = await ui.ask({
                title: 'You have unsaved work from ' + when(draft.t),
                text: [
                    'It was kept for you, but it is not on your live page yet.',
                    later ? 'The page was saved again after that, by ' + last.name + ' at ' + when(last.time) + '. Restoring puts your older work back in the editor.' : '',
                    'Nothing goes live until you press Save.'
                ],
                cancel: null,
                buttons: [{ label: 'Discard', value: 'discard' }, { label: 'Restore my work', value: 'restore', kind: 'primary' }]
            });
            let data = local ? local.data : null;
            if (!data) {
                data = await post('draft_get').then(d => d.data, () => null);
            }
            let snapshot = null;
            try { snapshot = JSON.parse(data); } catch (e) { /* handled below */ }
            const put = () => { from = draft.sid + ':' + draft.seq; host.send({ type: 'ai-editor-restore-draft', snapshot: snapshot }); sayRestored(); };
            const drop = () => { store.drop(key); post('draft_drop').catch(() => {}); };
            if (choice === 'restore') {
                if (snapshot) put();
                else ui.tell('This draft could not be read', 'Your saved page is open instead. Earlier saves are under Tools, History.');
                return;
            }
            if (!snapshot) { drop(); return; }
            ui.toast('Draft discarded.', { action: 'Undo', onAction: put, onClose: used => { if (!used && !host.isDirty()) drop(); } });
        }

        /* ---- Opening the page, and the lock --------------------------- */

        async function lockDialog(lock, lost) {
            const who = lock.self ? 'You have this page open in another window' : lock.name + (lost ? ' is now editing this page' : ' is editing this page');
            const text = lost
                ? ['Saving is switched off here, so that nobody\u2019s work is overwritten.', host.isDirty() ? 'Your unsaved work is kept as a draft. You are asked about it when you open the page again.' : '']
                : [(lock.self ? 'Close the other window first, or continue here.' : 'If you take over, ' + lock.name + ' can no longer save. Their unsaved work is kept as a draft for them.')];
            return ui.ask({
                title: who, text: text, cancel: null,
                buttons: [
                    { label: 'Leave this page', value: 'leave', kind: lost || !lock.self ? 'primary' : '' },
                    { label: lock.self ? 'Continue here' : lost ? 'Take it back' : 'Take over', value: 'take', kind: lock.self && !lost ? 'primary' : '' }
                ]
            });
        }

        function leave() {
            leaving = true;
            window.location.href = safe.dashboard || 'index.php';
        }

        /** Called whenever the canvas has (re)loaded. */
        async function opened(first) {
            let info;
            try { info = await post('open'); } catch (e) { armed = true; return false; }
            if (info.lock) {
                if (await lockDialog(info.lock, false) === 'leave') { leave(); return false; }
                try { info = await post('open', { take: 1 }); } catch (e) { armed = true; return false; }
            }
            holding = true;
            token = info.token;
            if (first) {
                const last = info.last;
                let local = await store.get(key);
                const at = last ? String(last.from || '').split(':') : [];
                if (local && last && ((last.sid && local.sid === last.sid && local.seq <= last.seq) || (local.sid === at[0] && local.seq <= Number(at[1])))) { store.drop(key); local = null; }
                const server = info.draft;
                const useLocal = local && (!server || local.t >= server.t);
                const draft = useLocal ? local : server;
                if (draft) await offer(draft, last, useLocal ? local : null);
                // Numbers continue after the old draft's, so it can never pass for newer.
                host.raiseSeq(Math.max(draft ? draft.seq : 0, last && last.sid === sid ? last.seq : 0));
            }
            armed = true;
            if (host.isDirty()) changed();
            return true;
        }

        async function lost(lock) {
            if (!holding || leaving) return;
            holding = false;
            collect();
            await new Promise(r => setTimeout(r, 400));
            await Promise.race([toServer(), new Promise(r => setTimeout(r, 3000))]);
            if (await lockDialog(lock, true) === 'leave') { leave(); return; }
            try {
                const info = await post('open', { take: 1 });
                holding = true;
                // The token stays as it was: if the other person saved, the next
                // save asks instead of replacing their version.
                if (info.token !== token) ui.toast('This page was saved by someone else in the meantime. You are asked before anything is replaced.', { time: 9000 });
            } catch (e) { ui.toast('Could not take the page back. Check your connection and reload.', { error: true }); }
        }

        setInterval(() => {
            if (!holding) return;
            post('beat').then(d => {
                setNonces(d.nonces);
                if (d.lost) lost(d.lost);
            }, () => {});
        }, BEAT_EVERY);

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'hidden' && host.isDirty()) { collect(); setTimeout(() => planServer(true), 150); }
        });
        window.addEventListener('pagehide', () => {
            try { sessionStorage.setItem(sidKey, sid); } catch (e) { /* private window */ }
            if (!holding) return;
            const body = new URLSearchParams({ action: 'smwp_edit_release', nonce: cfg.nonce, post_id: cfg.post_id, sid: sid });
            navigator.sendBeacon(cfg.ajax_url, body);
        });

        /* ---- When a save fails ---------------------------------------- */

        let waitingForNet = false;
        window.addEventListener('online', () => {
            if (!waitingForNet) return;
            waitingForNet = false;
            ui.toast('You are back online. Saving now.');
            host.retry();
        });

        const kept = 'Your work is safe: it is still in the editor and kept as a draft on this device.';

        async function choose(title, text, extra) {
            const again = await ui.ask({ title: title, text: [text, kept], cancel: false, buttons: (extra || []).concat([{ label: 'Close', value: false }, { label: 'Try again', value: true, kind: 'primary' }]) });
            if (again) host.retry();
        }

        /** Works out what went wrong and says so without technical words. */
        async function failed(xhrObj, status) {
            collect();
            const code = xhrObj ? xhrObj.status : 0;
            const body = ((xhrObj && xhrObj.responseText) || '').trim();
            if (status === 'timeout') return choose('Saving took too long', 'Your website did not answer within a minute. It may be busy.');
            if (!code) {
                waitingForNet = !navigator.onLine;
                return choose(navigator.onLine ? 'Your website could not be reached' : 'You are offline',
                    navigator.onLine ? 'The connection was interrupted.' : 'The page is saved by itself as soon as you are online again.');
            }
            // WordPress answers 0 or -1 when the login or its key has run out.
            if (body === '0' || body === '-1') {
                if (await renew()) {
                    if (body === '-1') return host.retry();
                    return choose('Your website refused this page', 'It accepted your login but not the page, which usually means a size limit. Ask your hosting company to raise "post_max_size".');
                }
                const again = await ui.ask({
                    title: 'You have been logged out',
                    text: ['Log in again in the new tab, then come back here and press "Save now".', kept],
                    cancel: false,
                    buttons: [{ label: 'Close', value: false }, { label: 'Log in', href: safe.login_url }, { label: 'Save now', value: true, kind: 'primary' }]
                });
                if (again) { await renew(); host.retry(); }
                return;
            }
            if (code === 413) return tooBig();
            if (code === 403 || code === 406) return choose('Your website\u2019s security filter blocked this save', 'Ask your hosting company to allow admin-ajax.php for your account. Code: ' + code + '.');
            return choose('Your website had a problem while saving', 'This is usually temporary. If it keeps happening, send this code to your hosting company: ' + code + '.');
        }

        function tooBig(size) {
            const limit = safe.max_bytes ? ' of ' + Math.round(safe.max_bytes / 1048576) + ' MB' : '';
            return choose('This page is too big for your hosting', 'It is over the limit' + limit + (size ? ' (this page: ' + (size / 1048576).toFixed(1) + ' MB)' : '') + '. Pictures pasted into the page are the usual cause: use the Media Library for them. Your hosting company can also raise the limit "post_max_size".');
        }

        /** The server understood the request and declined it. */
        async function refused(data) {
            collect();
            if (data.code === 'locked') return lost(data.lock);
            if (data.code === 'conflict') {
                const who = data.self ? 'you, in another window' : data.name || 'someone else';
                const choice = await ui.ask({
                    title: 'This page changed after you opened it',
                    text: ['It was saved by ' + who + ' at ' + when(data.time) + '. If you save now, your version replaces that one.',
                        'Either way nothing is lost: the replaced version stays in History, and your work is kept as a draft.'],
                    cancel: false,
                    buttons: [{ label: 'Cancel', value: false }, { label: 'See the newer version', value: 'see' }, { label: 'Use my version', value: 'force', kind: 'primary' }]
                });
                if (choice === 'force') host.retry(true);
                if (choice === 'see') {
                    await Promise.race([toServer(), new Promise(r => setTimeout(r, 3000))]);
                    leaving = true;
                    window.location.reload();
                }
                return;
            }
            choose('The page could not be saved', data.message || 'Your website did not say why.');
        }

        return {
            opened: opened,
            changed: changed,
            received: received,
            failed: failed,
            refused: refused,
            tooBig: tooBig,
            leaving: () => leaving,
            blocked: () => !holding && armed && !!token,
            fields: force => Object.assign({ sid: sid, token: token, seq: host.seq(), from: from }, force ? { force: 1 } : {}),
            saved(seq, newToken) {
                waitingForNet = false;
                if (newToken) token = newToken;
                if (host.isDirty()) return;
                forget().then(() => { if (!host.isDirty()) host.note(''); });
            },
            forget: forget,
            limit: safe.max_bytes || 0
        };
    }

    window.smDrafts = { start: start };
})();
