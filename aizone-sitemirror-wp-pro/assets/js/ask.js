/** v15.18.0: every request of the screens goes through here, so every failure is told the same way and nothing typed is lost. */
(function () {
    'use strict';
    const X = window.smwpAskText || {}, fresh = {}; let bar = null;
    const read = t => { const at = t.indexOf('{"success"'); if (at < 0) return null; try { return JSON.parse(t.slice(at)); } catch (e) { return null; } }; // Another plugin may print a notice in front of the answer.
    const send = (url, p, wait) => { const c = new AbortController(), w = setTimeout(() => c.abort(), wait); return fetch(url, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(p), signal: c.signal }).then(r => r.text().then(t => ({ code: r.status, text: t, json: read(t) }))).finally(() => clearTimeout(w)); };
    const key = (url, action) => send(url, { action: 'smwp_key', for: action }, 20000).then(r => r.json && r.json.success ? r.json.data : null, () => null);
    function out(url, action, old) {
        if (bar) bar.remove(); const a = document.createElement('a'), s = document.createElement('span'); bar = document.createElement('div'); bar.className = 'smq'; bar.setAttribute('role', 'alert');
        bar.style.cssText = 'position:fixed;z-index:100300;top:46px;left:50%;transform:translateX(-50%);display:flex;flex-wrap:wrap;gap:10px 16px;align-items:center;justify-content:center;box-sizing:border-box;width:max-content;max-width:calc(100vw - 24px);padding:12px 18px;border-radius:14px;background:#7c2d12;color:#fff;font:600 15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;box-shadow:0 14px 40px #0f172a55';
        s.textContent = X.out; a.textContent = X.again; a.href = X.login; a.target = '_blank'; a.rel = 'noopener'; a.style.cssText = 'display:inline-flex;align-items:center;min-height:40px;padding:0 16px;border-radius:10px;background:#fff;color:#7c2d12;text-decoration:none'; bar.append(s, a);
        (document.querySelector('dialog[open]') || document.body).append(bar);
        const look = () => { if (document.hidden || !bar) return; key(url, action).then(k => { if (!k || !bar) return; fresh[old] = k.nonce; if (k.rest) fresh.rest = k.rest; window.removeEventListener('focus', look); s.textContent = X.back; a.remove(); bar.style.background = '#14532d'; const b = bar; bar = null; setTimeout(() => b.remove(), 4000); }); };
        window.addEventListener('focus', look);
    }
    window.smwpAsk = async (url, p, failed) => {
        if (!navigator.onLine) throw new Error(X.offline);
        const old = p.nonce; let r;
        const go = async () => { try { return await send(url, Object.assign({}, p, { nonce: fresh[old] || old }), 120000); } catch (e) { throw new Error(e.name === 'AbortError' ? X.slow : navigator.onLine ? failed : X.offline); } };
        r = await go();
        const lost = x => !x.json && (/^\s*(-1|0)\s*$/.test(x.text) || /name="log"/.test(x.text));
        if (lost(r)) { const k = await key(url, p.action); if (k) { fresh[old] = k.nonce; if (k.rest) fresh.rest = k.rest; r = await go(); } else { out(url, p.action, old); const e = new Error(X.then); e.told = true; throw e; } }
        if (r.json && r.json.success) return r.json.data || {};
        if (r.json && r.json.data && r.json.data.message) { const e = new Error(r.json.data.message); e.told = true; throw e; }
        throw new Error(r.code === 406 || r.code === 403 ? X.block : failed + (r.code >= 400 ? ' ' + X.code.replace('%d', r.code) : ''));
    };
    // v15.19.0: questions and messages in our own look, in place of the browser's grey boxes.
    window.smwpSure = (text, yes) => new Promise(done => {
        const d = document.createElement('dialog'), p = document.createElement('p'), row = document.createElement('div'), no = document.createElement('button'), ok = document.createElement('button'), from = document.activeElement;
        d.style.cssText = 'border:0;border-radius:18px;padding:24px;width:min(420px,calc(100vw - 32px));box-sizing:border-box;box-shadow:0 24px 70px #0f172a55;font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;color:#1d2733';
        p.textContent = text; p.id = 'smwp-sure'; p.style.cssText = 'margin:0 0 20px;font-size:16px;font-weight:600;white-space:pre-line'; row.style.cssText = 'display:flex;flex-wrap:wrap;gap:10px;justify-content:flex-end'; d.setAttribute('aria-labelledby', p.id);
        const b = 'min-height:44px;padding:0 20px;border-radius:12px;font:600 15px/1 inherit;cursor:pointer;'; no.type = ok.type = 'button'; no.textContent = X.no || 'Cancel'; ok.textContent = yes || X.yes || 'Continue'; no.style.cssText = b + 'border:1px solid #cbd5e1;background:#fff;color:#1d2733'; ok.style.cssText = b + 'border:0;background:#b3261e;color:#fff';
        let v = false; no.onclick = () => d.close(); ok.onclick = () => { v = true; d.close(); }; d.onclose = () => { d.remove(); if (from && from.focus) from.focus(); done(v); };
        row.append(no, ok); d.append(p, row); document.body.append(d); d.showModal(); no.focus();
    });
    window.smwpSay = text => {
        const s = document.createElement('div'); s.setAttribute('role', 'alert'); s.textContent = text;
        s.style.cssText = 'position:fixed;z-index:100300;bottom:24px;left:50%;transform:translateX(-50%);box-sizing:border-box;max-width:calc(100vw - 24px);padding:13px 20px;border-radius:14px;background:#7c2d12;color:#fff;font:600 15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;box-shadow:0 14px 40px #0f172a55';
        (document.querySelector('dialog[open]') || document.body).append(s); setTimeout(() => s.remove(), 6000);
    };
    document.addEventListener('click', e => {
        const b = e.target.closest && e.target.closest('[data-smwp-sure]'); if (!b || b.dataset.sured) return;
        e.preventDefault(); e.stopPropagation(); window.smwpSure(b.dataset.smwpSure, b.dataset.yes).then(v => { if (!v) return; b.dataset.sured = 1; b.click(); delete b.dataset.sured; });
    }, true);
    window.smwpAsk.rest = v => fresh.rest || v;
    window.smwpAsk.renew = (url, action) => key(url, action).then(k => { if (k && k.rest) fresh.rest = k.rest; return !!k; });
})();
