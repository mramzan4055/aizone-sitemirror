/**
 * v15.9.0, canvas side: dynamic content, conditions, shop parts, versions of
 * shared sections and the site-wide sizes. Loaded after editor-iframe-screens.js.
 */
(function () {
    'use strict';
    const K = window.smKit;
    if (!K) return;
    const KEY = /^[a-z]+(:[A-Za-z0-9_-]{1,64})?$/;
    const post = m => window.parent.postMessage(m, location.origin);

    const css = document.createElement('style');
    css.id = 'smwp-live-canvas';
    css.textContent = '[data-sm-if]{outline:1px dashed #7c3aed!important;outline-offset:-1px}';
    document.head.appendChild(css);
    const pics = document.createElement('style');
    pics.id = 'smwp-live-pics';
    document.head.appendChild(pics);

    const mine = fn => d => {
        const el = K.selected();
        if (!el || !el.isConnected || el === document.body || K.locked(el) || el.getAttribute('data-ais-id') !== d.id) return;
        const host = K.componentHost(el);
        if (host && host !== el) { K.say(false, 'This part belongs to a shared section. Detach it under Sections to change this.'); return; }
        fn(el, d);
    };
    const set = (el, name, value) => { if (value) el.setAttribute(name, value); else el.removeAttribute(name); };

    /** Only what the server understands may be stored. */
    function rule(text) {
        return String(text || '').split(';').map(s => s.trim()).filter(s => /^[a-z_]{2,30}:[A-Za-z0-9_, -]{1,900}$/.test(s)).join(';');
    }

    function shopBoxes(list) {
        const boxes = list.filter(b => b.isConnected);
        if (!boxes.length) return;
        boxes.forEach(b => { b.dataset.smwpAsk = String(++shopBoxes.n); });
        post({ type: 'smwp-shop-ask', list: boxes.map(b => ({ ask: b.dataset.smwpAsk, part: b.dataset.part || '', product: b.dataset.product || '', count: b.dataset.count || '', cols: b.dataset.cols || '', term: b.dataset.term || '', order: b.dataset.order || '' })) });
    }
    shopBoxes.n = 0;
    const SHOP = '[data-smx="shop"]';

    Object.assign(K.messages, {
        'smwp-live': mine((el, d) => {
            const v = String(d.value || '');
            if (d.key === 'else') { if (!el.dataset.smField) return; K.historyBurst(); el.dataset.smElse = v.slice(0, 300); if (d.empty) el.textContent = v || '[' + d.label + ']'; return; }
            if (d.key === 'pic' && el.tagName === 'IMG' && (!v || KEY.test(v))) { K.history(); set(el, 'data-sm-pic', v); }
            else if (d.key === 'link' && (!v || KEY.test(v))) { const a = el.closest('a'); if (!a) return; K.history(); set(a, 'data-sm-link', v); }
            else if (d.key === 'if') { K.history(); set(el, 'data-sm-if', rule(v)); }
            else return;
            K.select(el);
        }),
        'smwp-shop': d => {
            const el = K.selected(), box = el && el.closest(SHOP);
            if (!box || K.locked(box)) return;
            const host = K.componentHost(box);
            if (host) { K.say(false, 'This part belongs to a shared section. Detach it under Sections to change this.'); return; }
            K.history();
            ['product', 'cols', 'count'].forEach(k => { if (k in d.set) set(box, 'data-' + k, /^\d{1,9}$/.test(d.set[k]) ? d.set[k] : ''); });
            if (/^(|[a-z_]+:[\w-]+)$/.test(d.set.term)) set(box, 'data-term', d.set.term);
            if (/^[a-z]+$/.test(d.set.order || '')) set(box, 'data-order', d.set.order);
            shopBoxes([box]);
        },
        'smwp-shop-html': d => {
            (d.list || []).forEach(x => {
                const box = document.querySelector(SHOP + '[data-smwp-ask="' + x.ask + '"]');
                if (!box) return;
                box.removeAttribute('data-smwp-ask');
                const inside = K.selected() && box.contains(K.selected()) && K.selected() !== box;
                box.innerHTML = x.html;
                box.querySelectorAll('a,button,input,select').forEach(n => { n.tabIndex = -1; });
                if (inside) K.select(box);
            });
        },
        'smwp-global-version': d => {
            const el = K.selected(), host = el && el.closest('[data-ais-global]');
            if (!host || !host.hasAttribute('data-sm-defaults') || K.locked(host)) return;
            K.history();
            // What this page says stays: the same words go into the other version.
            K.storeProps(host);
            const packed = host.getAttribute('data-sm-props');
            host.innerHTML = d.html || '';
            K.appendSectionCss('ais-global-' + host.getAttribute('data-ais-global') + '-' + (d.variant || 'main'), d.css || '');
            set(host, 'data-ais-variant', /^[a-z0-9]{1,20}$/.test(d.variant || '') ? d.variant : '');
            K.adoptNewMarkup(host);
            K.defaults(host);
            if (packed) {
                let own = {};
                try { own = JSON.parse(new TextDecoder().decode(Uint8Array.from(atob(packed), c => c.charCodeAt(0)))); } catch (e) { own = {}; }
                host.querySelectorAll('[data-sm-prop]').forEach(n => {
                    const o = own[n.getAttribute('data-sm-prop')];
                    if (!o) return;
                    if (n.tagName === 'IMG') { if (o.s) { n.removeAttribute('srcset'); n.src = o.s; } if ('a' in o) n.alt = o.a; return; }
                    if ('h' in o) n.innerHTML = o.h;
                    if ('u' in o && n.tagName === 'A') n.setAttribute('href', o.u);
                });
            }
            K.select(host);
        },
        'smwp-live-pics': d => {
            // The chosen field is shown without touching the stored picture, which stays the fallback.
            pics.textContent = (d.list || []).filter(p => KEY.test(p[0]) && /^https?:\/\/[^"\\\s]+$/.test(p[1])).map(p => 'img[data-sm-pic="' + p[0] + '"]{content:url("' + p[1] + '")}').join('');
        },
        'smwp-site-style': d => {
            if (d.scale) { scale = d.scale; paint(); }
            const sheet = document.getElementById('smwp-design');
            if (d.design && sheet) sheet.textContent = d.design;
        }
    });

    // Parts that were just added show the shop's own data straight away.
    const before = K.onSelect;
    K.onSelect = el => {
        if (before) before(el);
        const box = el && el.closest && el.closest(SHOP);
        if (box && box.querySelector('.smx-placeholder') && !box.dataset.smwpAsk && !box.dataset.smwpSeen) { box.dataset.smwpSeen = '1'; shopBoxes([box]); }
    };
    let waiting = null;
    new MutationObserver(list => {
        if (!list.some(m => Array.from(m.addedNodes).some(n => n.nodeType === 1 && (n.matches('[data-ais-section]') || n.querySelector('[data-ais-section]') || n.matches(SHOP))))) return;
        clearTimeout(waiting);
        waiting = setTimeout(() => {
            shopBoxes(Array.from(document.querySelectorAll(SHOP)).filter(b => !b.querySelector('.smx-shop>*') && !b.dataset.smwpAsk));
            paint();
        }, 120);
    }).observe(document.body, { childList: true, subtree: true });

    /* ---- Site-wide sizes, the same sums as class-ai-site-importer-site-style.php ---- */
    let scale = { round: 1, space: 1, head: 1, text: 1 };
    try { scale = JSON.parse(document.getElementById('smwp-scale').textContent); } catch (e) { /* as designed */ }
    const sheet = document.createElement('style');
    sheet.id = 'ais-site-scale';
    const times = (v, key, least) => { let did = false; const out = v.replace(/(^|[^\w.-])(\d*\.?\d+)px/g, (m, a, n) => { if (+n < least) return m; did = true; return a + 'calc(' + n + 'px*' + scale[key] + ')'; }); return did ? out : ''; };
    function one(prop, v) {
        if (scale.round !== 1 && /^border-(top|bottom)-(left|right)-radius$/.test(prop)) return times(v, 'round', 4);
        if (prop === 'font-size') { const px = (v.match(/\d*\.?\d+(?=px)/g) || []).map(Number), key = px.length && Math.max.apply(0, px) >= 24 ? 'head' : 'text'; return px.length && scale[key] !== 1 ? 'calc(' + v + '*' + scale[key] + ')' : ''; }
        if (scale.space !== 1 && /^padding-(top|bottom)$/.test(prop)) { const m = v.match(/(\d*\.?\d+)px/); return m && +m[1] >= 56 ? 'calc(' + v + '*' + scale.space + ')' : ''; }
        return '';
    }
    function rules(list) {
        let out = '';
        Array.from(list).forEach(r => {
            if (r.selectorText != null) {
                if (!/ais-s-|data-ais-section/.test(r.selectorText)) return;
                let own = '';
                for (let i = 0; i < r.style.length; i++) {
                    const p = r.style[i], v = one(p, r.style.getPropertyValue(p));
                    if (v) own += p + ':' + v + (r.style.getPropertyPriority(p) ? '!important' : '') + ';';
                }
                if (own) out += r.selectorText + '{' + own + '}';
            } else if (r.cssRules && /^@(media|supports|container|layer)/.test(r.cssText)) {
                const inner = rules(r.cssRules);
                if (inner) out += r.cssText.slice(0, r.cssText.indexOf('{') + 1) + inner + '}';
            }
        });
        return out;
    }
    function paint() {
        if (['round', 'space', 'head', 'text'].every(k => Math.abs(scale[k] - 1) < .001)) { sheet.textContent = ''; return; }
        let out = '';
        Array.from(document.styleSheets).forEach(s => {
            if (s.ownerNode === sheet || !s.ownerNode || s.ownerNode.tagName !== 'STYLE' || /^(ais-responsive-styles|ais-look-css)$/.test(s.ownerNode.id)) return;
            try { out += rules(s.cssRules); } catch (e) { /* a stylesheet of another website */ }
        });
        sheet.textContent = out;
        if (!sheet.isConnected) document.head.appendChild(sheet);
    }
    paint();
    // The canvas listens only once the page is complete.
    const ready = () => setTimeout(() => post({ type: 'smwp-live-ready' }), 0);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
