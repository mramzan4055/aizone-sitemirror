/** v15.11.0: look at a design on computer, tablet and phone, then apply it. */
(function () {
    'use strict';
    const D = window.smwpPreview, T = D && D.text; if (!D) return;
    D.woo = !!Number(D.woo); D.own = Number(D.own); D.samples = Number(D.samples); D.fresh = !!Number(D.fresh);
    const h = (tag, attrs, ...kids) => { const n = document.createElement(tag); Object.entries(attrs || {}).forEach(([k, v]) => { if (v == null || v === false) return; if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else if (k === 'class') n.className = v; else if (k in n && typeof v !== 'string') n[k] = v; else n.setAttribute(k, v === true ? '' : v); }); kids.flat(2).forEach(k => { if (k != null && k !== false && k !== '') n.append(k); }); return n; };
    const icon = d => { const s = h('span', { class: 'smv-i', 'aria-hidden': 'true' }); s.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="' + d + '"/></svg>'; return s; };
    const I = { x: 'm6 6 12 12M18 6 6 18', prev: 'm15 5-7 7 7 7', next: 'm9 5 7 7-7 7', computer: 'M3 5h18v11H3zM9 20h6M12 16v4', tablet: 'M6 3h12v18H6zM11 18h2', phone: 'M8 3h8v18H8zM11 18h2' };
    const S = { type: '', id: '', view: 'home', size: innerWidth < 783 ? 'phone' : 'computer', samples: true, whole: D.fresh, busy: false, step: 0, more: {} };
    const list = () => ({ store: D.stores, site: D.sites, page: D.layouts })[S.type];
    const item = () => list().find(x => x.id === S.id) || list()[0];
    const views = () => S.type === 'store' ? (S.samples || !D.woo ? ['home', 'list', 'product', 'cart', 'checkout', 'contact'] : ['home', 'list'].concat(D.own ? ['product'] : [], 'contact')) : S.type === 'site' ? ['home', 'about', 'services', 'contact'] : [];

    const btn = (label, ic, fn, cls) => h('button', { type: 'button', class: 'smv-ib ' + (cls || ''), title: label, 'aria-label': label, onclick: fn }, icon(ic));
    const name = h('strong'), tabs = h('div', { class: 'smv-tabs', role: 'group', 'aria-label': 'Page' }), kinds = h('div', { class: 'smv-seg', role: 'group', 'aria-label': T.products });
    const sizes = h('div', { class: 'smv-seg smv-sizes', role: 'group' }, ['computer', 'tablet', 'phone'].map(s => h('button', { type: 'button', title: T[s], 'aria-label': T[s], 'data-size': s, onclick: () => { S.size = s; fit(); } }, icon(I[s]))));
    const go = h('button', { type: 'button', class: 'button button-primary smv-go', onclick: () => sheet() }, T.apply);
    const frame = h('iframe', { title: T.wait }), note = h('p', { class: 'smv-note', role: 'status', hidden: true }), wait = h('div', { class: 'smv-wait' }, h('i'), h('span', {}, T.wait)), stage = h('div', { class: 'smv-stage' }, frame, wait, note), ask = h('div', { class: 'smv-ask', hidden: true });
    const box = h('dialog', { class: 'smv', 'aria-label': T.apply }, h('header', { class: 'smv-bar' }, h('div', { class: 'smv-who' }, btn(T.close, I.x, () => shut()), btn(T.prev, I.prev, () => hop(-1), 'smv-hop'), name, btn(T.next, I.next, () => hop(1), 'smv-hop')), sizes, h('div', { class: 'smv-end' }, kinds, go)), tabs, stage, ask);
    document.body.append(box);
    // ---- The page that is shown ----
    let late, tell;
    const url = () => { const u = new URL(D.frame); const q = Object.assign({ smwp_preview: D.nonce, type: S.type, id: S.id, view: S.view, samples: S.samples ? '1' : '0' }, S.more); Object.entries(q).forEach(([k, v]) => u.searchParams.set(k, v)); return u.href; };
    const load = () => { note.hidden = true; wait.hidden = false; wait.classList.remove('is-bad'); wait.lastChild.textContent = T.wait; clearTimeout(late); late = setTimeout(() => { wait.classList.add('is-bad'); wait.lastChild.textContent = T.broken; }, 25000); frame.src = url(); };
    const seen = () => { clearTimeout(late); wait.hidden = true; if (S.type === 'store' && !S.samples && !D.own) hintOnce(T.emptyrow); };
    frame.addEventListener('load', seen);
    const hintOnce = t => { note.textContent = t; note.hidden = false; clearTimeout(tell); tell = setTimeout(() => { note.hidden = true; }, 4500); };
    addEventListener('message', e => { if (e.source !== frame.contentWindow || !e.data || !e.data.smwpPreview) return; if (e.data.smwpPreview === 'go') { if (views().includes(e.data.view)) { S.view = e.data.view; draw(); load(); } else hintOnce(T.later); } });
    function fit() {
        const w = { computer: Math.max(1280, stage.clientWidth), tablet: 820, phone: 390 }[S.size], room = stage.clientWidth - (S.size === 'computer' ? 0 : 24), high = stage.clientHeight - (S.size === 'computer' ? 0 : 24), k = Math.min(1, room / w);
        frame.style.width = w + 'px'; frame.style.height = Math.min(S.size === 'phone' ? 844 : S.size === 'tablet' ? 1180 : 99999, high / k) + 'px'; frame.style.transform = k < 1 ? 'scale(' + k + ')' : ''; stage.dataset.size = S.size; stage.style.setProperty('--smv-h', frame.offsetHeight * k + 'px');
        sizes.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.size === S.size)));
    }
    addEventListener('resize', () => { if (box.open) fit(); });
    const pageName = v => v === 'services' ? item().page : T[v];
    function draw() {
        name.textContent = item().name; if (!views().includes(S.view)) S.view = 'home';
        tabs.replaceChildren(...views().map(v => h('button', { type: 'button', 'aria-pressed': String(v === S.view), onclick: () => { S.view = v; draw(); load(); } }, pageName(v)))); tabs.hidden = !views().length;
        kinds.hidden = S.type !== 'store' || !D.woo; kinds.replaceChildren(...[[true, T.with], [false, T.without]].map(x => h('button', { type: 'button', 'aria-pressed': String(S.samples === x[0]), onclick: () => { S.samples = x[0]; draw(); load(); } }, x[1])));
        go.textContent = S.type === 'page' ? T.applypage : T.apply;
    }
    function hop(d) { if (S.busy) return; const l = list(), i = l.findIndex(x => x.id === S.id); S.id = l[(i + d + l.length) % l.length].id; ask.hidden = true; draw(); load(); }
    let from = null;
    function shut() { if (S.busy) return; box.close(); }
    box.addEventListener('cancel', e => { if (S.busy) { e.preventDefault(); return; } if (!ask.hidden) { e.preventDefault(); back(); } });
    box.addEventListener('close', () => { frame.src = 'about:blank'; document.documentElement.classList.remove('smv-on'); if (S.changed) location.reload(); else if (from) from.focus(); });
    const back = () => { ask.hidden = true; go.focus(); };

    // ---- Apply ----
    const choice = (group, now, on, title, text) => { const i = h('input', { type: 'radio', name: 'smv-' + group, checked: now, onchange: on }); return h('label', { class: 'smv-choice' }, i, h('span', {}, h('b', {}, title), h('small', {}, text))); };
    function sheet() {
        if (S.type === 'page') { S.busy = false; const f = document.getElementById('smv-page'); f.querySelector('[name=layout][value="' + S.id + '"]').checked = true; box.close(); if (f.requestSubmit) f.requestSubmit(); else f.submit(); return; }
        S.step = 0; const store = S.type === 'store', left = h('small', { class: 'smv-left', hidden: true });
        const about = () => { left.hidden = !(store && !S.samples && D.samples); left.textContent = T.leave.replace('%d', D.samples); };
        const bar = h('progress', { max: '1', value: '0', hidden: true }), say = h('p', { class: 'smv-say', role: 'status' }), yes = h('button', { type: 'button', class: 'button button-primary button-hero', onclick: () => work(bar, say, yes, no) }, T.now), no = h('button', { type: 'button', class: 'button button-hero', onclick: back }, T.back);
        const title = h('h2', { tabindex: '-1' }, T.ask.replace('%s', item().name));
        ask.replaceChildren(h('div', { class: 'smv-card' }, title, store && !D.woo ? [h('p', {}, T.needwoo), h('div', { class: 'smv-acts' }, h('a', { class: 'button button-primary button-hero', href: D.getwoo }, T.getwoo), no)] : [
            store ? h('fieldset', {}, h('legend', {}, T.products), choice('p', S.samples, () => { S.samples = true; about(); draw(); load(); }, T.with, T.withlong), choice('p', !S.samples, () => { S.samples = false; about(); draw(); load(); }, T.without, D.own ? T.withoutown.replace('%d', D.own) : T.withoutnone), left) : null,
            store ? h('fieldset', {}, h('legend', {}, T.where), choice('w', S.whole, () => { S.whole = true; }, T.whole, T.wholelong), choice('w', !S.whole, () => { S.whole = false; }, T.only, T.onlylong)) : null,
            h('p', { class: 'smv-safe' }, store ? T.safe : T.safesite), bar, say, h('div', { class: 'smv-acts' }, yes, no)]));
        about(); ask.hidden = false; title.focus();
    }
    const post = (action, more) => fetch(D.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams(Object.assign({ action: action }, more)) }).then(r => r.text()).then(t => { let a = null; try { a = JSON.parse(t); } catch (e) { a = null; } if (a && a.success) return a.data || {}; const x = new Error((a && a.data && a.data.message) || ''); x.told = !!(a && a.data && a.data.message); throw x; });
    function work(bar, say, yes, no) {
        S.busy = S.changed = true; yes.disabled = no.disabled = true; ask.querySelectorAll('input').forEach(i => { i.disabled = true; }); bar.hidden = false; say.textContent = T.working; let tries = 0;
        const stop = e => { S.busy = false; yes.disabled = no.disabled = false; bar.hidden = true; say.textContent = e.told ? e.message : T.stopped; };
        const fin = r => {
            S.busy = false; const store = S.type === 'store';
            ask.firstChild.replaceChildren(h('div', { class: 'smv-ok', 'aria-hidden': 'true' }, icon('m5 12 5 5 9-10')), h('h2', { tabindex: '-1', id: 'smv-done' }, T.done), h('div', { class: 'smv-acts is-list' }, h('a', { class: 'button button-primary button-hero', href: r.open }, T.open), h('a', { class: 'button button-hero', href: r.edit }, T.edit), store ? h('a', { class: 'button button-hero', href: D.setup }, T.setup) : null, store && !S.samples && !D.own ? h('a', { class: 'button button-hero', href: D.products }, T.first) : null));
            document.getElementById('smv-done').focus();
        };
        if (S.type === 'site') { bar.removeAttribute('value'); post('smwp_make_site', Object.assign({ nonce: D.nonce, id: S.id }, S.more)).then(fin).catch(stop); return; }
        const step = n => post('smwp_store_step', { nonce: D.step, do: 'make', step: n, kit: S.id, samples: S.samples ? '1' : '0', whole: S.whole ? '1' : '' }).then(r => { tries = 0; if (r.done) { bar.value = 1; fin(r); return; } bar.value = r.part || 0; say.textContent = T.working + ' ' + r.say; S.step = n + 1; return step(n + 1); })
            // One slow answer is no reason to give up; finished steps are skipped the second time.
            .catch(e => { if (!e.told && ++tries < 3) return new Promise(r => setTimeout(r, 1500)).then(() => step(n)); stop(e); });
        step(S.step);
    }

    // ---- One thing at a time on the screen ----
    const cards = Object.keys(T.tabs).map(id => document.getElementById(id)).filter(Boolean);
    if (cards.length > 1) {
        const bar = h('div', { class: 'smv-seg smv-pages', role: 'group' }, cards.map(c => h('button', { type: 'button', 'data-to': c.id, onclick: () => { pick(c.id); history.replaceState(null, '', '#' + c.id); } }, T.tabs[c.id]))), pick = id => { cards.forEach(c => { c.hidden = c.id !== id; c.style.display = c.hidden ? 'none' : ''; }); bar.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.to === id))); };
        cards[0].before(bar); const at = () => { const w = location.hash.slice(1); return w === 'smv-page' ? 'smwp-one' : cards.some(c => c.id === w) ? w : /built=design/.test(location.search) ? 'smwp-look' : cards[0].id; };
        pick(at()); addEventListener('hashchange', () => pick(at()));
    }

    // ---- Buttons on the screen: data-preview="store:pocket", and data-apply to go on to the question ----
    const words = () => { const o = {}; document.querySelectorAll('[data-smv-word]').forEach(i => { o[i.dataset.smvWord] = i.value; }); return o; };
    document.addEventListener('click', e => {
        const b = e.target.closest('[data-preview]'); if (!b) return; e.preventDefault(); let [type, id] = b.dataset.preview.split(':');
        S.more = {}; if (type === 'site') S.more = words();
        if (type === 'page') { const f = document.getElementById('smv-page'), t = f.querySelector('[name=title]'), fr = f.querySelector('[name=frame]'); id = (f.querySelector('[name=layout]:checked') || {}).value || 'blank'; if (!t.reportValidity()) return; S.more = { title: t.value, frame: !fr || fr.checked ? '1' : '0' }; }
        from = b; S.type = type; S.id = id; S.view = 'home'; S.changed = false; ask.hidden = true; draw(); document.documentElement.classList.add('smv-on'); box.showModal(); fit(); load(); if (b.hasAttribute('data-apply')) sheet(); else go.focus();
    });
    const bk = document.getElementById('smwp-back');
    if (bk) bk.addEventListener('click', e => {
        const sure = bk.querySelector('span'), first = bk.querySelector('[data-back]');
        if (e.target.closest('[data-back]')) { sure.hidden = false; first.hidden = true; sure.querySelector('button').focus(); }
        if (e.target.closest('[data-back-no]')) { sure.hidden = true; first.hidden = false; first.focus(); }
        const y = e.target.closest('[data-back-yes]'); if (y) { y.disabled = true; post('smwp_go_back', { nonce: D.nonce }).then(() => location.reload()).catch(x => { y.disabled = false; sure.append(' ' + (x.message || T.broken)); }); }
    });
})();
