/** v15.13.0: opens the shop's pages without the owner's login and says what to fix. */
(function () {
    'use strict';
    const G = window.smwpGolive; if (!G) return; const T = G.text;
    const h = (tag, attrs, ...kids) => { const n = document.createElement(tag); Object.entries(attrs || {}).forEach(([k, v]) => { if (v == null || v === false) return; if (k.startsWith('on')) n.addEventListener(k.slice(2), v); else n.setAttribute(k, v === true ? '' : v); }); kids.flat(2).forEach(k => { if (k != null && k !== '') n.append(k); }); return n; };
    // The owner's admin may run on another address than the shop; a browser then refuses to read the pages.
    const get = url => { const t = performance.now(); return fetch(url, { credentials: 'omit', cache: 'no-store' }).then(r => { const ms = performance.now() - t; return r.text().then(b => ({ code: r.status, body: b, ms: ms, url: r.url })); }, () => null); };
    const stamp = r => ((r && r.body.match(/<!--smwp-made ([\d-]+)-->/)) || [])[1];
    const page = async (p, first) => {
        const out = [], a = await get(p[1]), say = (state, name, wrong, why) => out.push({ state: state, name: (state === 'ok' ? name : wrong).replace('%s', p[0]), why: why, to: state === 'ok' ? '' : p[1], look: true });
        if (!a) return [{ state: 'warn', name: T.dunno.replace('%s', p[0]), why: T.noanswer, to: p[1], look: true }];
        const shut = /wp-login\.php/.test(a.url) || /woocommerce-coming-soon|wp-block-woocommerce-coming-soon/.test(a.body);
        say(a.code >= 400 || shut ? 'bad' : 'ok', T.opens, T.shut, a.code >= 400 ? T.broken.replace('%d', a.code) : T.soon);
        if (first && a.code < 400) say(a.ms > 2500 ? 'warn' : 'ok', T.speed, T.slowname, T.slow.replace('%s', (a.ms / 1000).toFixed(1)));
        if (p[2] && a.code < 400 && stamp(a)) { const b = await get(p[1]); if (stamp(b)) say(stamp(a) === stamp(b) ? 'bad' : 'ok', T.fresh, T.stale, T.kept); }
        return out;
    };
    const run = async (box, btn) => {
        btn.disabled = true; btn.textContent = T.busy; box.setAttribute('aria-busy', 'true');
        try {
            const r = await fetch(G.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ action: 'smwp_golive', nonce: G.nonce }) }).then(x => x.json()); if (!r.success) throw 0;
            let all = r.data.list; for (let i = 0; i < r.data.pages.length; i++) { btn.textContent = T.busy + ' ' + (i + 1) + '/' + r.data.pages.length; all = all.concat(await page(r.data.pages[i], !i)); }
            const of = s => all.filter(x => x.state === s), bad = of('bad'), warn = of('warn'), ok = of('ok');
            const row = x => h('li', { class: 'is-' + x.state }, h('i', { 'aria-hidden': 'true' }, x.state === 'ok' ? '✓' : '!'), h('span', {}, h('b', {}, x.name), x.why ? h('small', {}, x.why) : null), x.to ? h('a', { class: 'button', href: x.to, target: x.look ? '_blank' : null, rel: x.look ? 'noopener' : null }, x.look ? T.look : T.fix) : null);
            box.replaceChildren(...[!bad.length && !warn.length ? h('p', { class: 'smg-good' }, T.good) : null, bad.length ? h('h3', {}, T.mustn.replace('%d', bad.length)) : null, bad.length ? h('ul', {}, bad.map(row)) : null, warn.length ? h('h3', {}, T.coulds.replace('%d', warn.length)) : null, warn.length ? h('ul', {}, warn.map(row)) : null, h('details', {}, h('summary', {}, T.fine.replace('%d', ok.length)), h('ul', {}, ok.map(row)))].filter(Boolean));
            btn.textContent = T.again;
        } catch (e) { box.replaceChildren(h('p', { class: 'smp-warn', role: 'alert' }, T.failed)); btn.textContent = T.check; }
        btn.disabled = false; box.removeAttribute('aria-busy');
    };
    window.smwpGoliveCard = () => { const box = h('div', { class: 'smg-out', 'aria-live': 'polite' }), btn = h('button', { type: 'button', class: 'button button-primary', onclick: () => run(box, btn) }, T.check); return h('div', { class: 'smg' }, h('div', { class: 'smg-top' }, btn, h('span', {}, T.hint)), box); };
})();
