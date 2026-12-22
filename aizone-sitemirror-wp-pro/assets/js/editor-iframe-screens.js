/**
 * v15.8.0: screens on the canvas.
 *
 *  - Order, picture crop, phone picture and growing text for each screen
 *  - Check phone view: what a visitor with a phone would stumble over
 *
 * Works through window.smKit, like editor-iframe-section.js.
 */
(function () {
    'use strict';
    const K = window.smKit;
    if (!K) return;
    const css = n => window.getComputedStyle(n);
    const all = (sel, n) => Array.from((n || document).querySelectorAll(sel));
    const post = m => window.parent.postMessage(m, window.location.origin);
    const isUI = n => !!n.closest('.ai-editor-ui,.ais-col-handle');
    const idOf = n => K.ensureAisId(n);
    const DEVICES = ['desktop', 'tablet', 'mobile'];

    /** Styles for one screen. An inline value would win over all of them, so it moves to "computer" first. */
    function put(el, device, decls) {
        const id = idOf(el);
        Object.keys(decls).forEach(p => {
            const inline = el.style.getPropertyValue(p);
            if (inline) {
                el.style.removeProperty(p);
                if (!el.getAttribute('style')) el.removeAttribute('style');
                if (device !== 'desktop' && !K.managed(id, 'desktop', '')[p]) K.setManaged(id, 'desktop', p, inline, '');
            }
            K.setManaged(id, device, p, decls[p], '');
        });
    }

    // ------------------------------------------------------------------
    // Pictures
    // ------------------------------------------------------------------
    function pictureOf(el) {
        if (!el || !el.querySelectorAll) return null;
        if (el.tagName === 'IMG') return el;
        const list = all('img', el).filter(i => !isUI(i));
        return list.length === 1 ? list[0] : null;
    }
    /** A picture that fills its box takes the shape of that box. */
    function canShape(img) {
        const s = css(img);
        return s.position !== 'absolute' && s.position !== 'fixed' && !img.hasAttribute('data-ais-slot') && !img.closest('[data-ais-compare]');
    }

    /** On the canvas the phone picture is only shown; the live page really swaps it. */
    function previewPhonePictures() {
        let sheet = document.getElementById('sm-phone-pics');
        const list = all('img[data-ais-phone]');
        if (!list.length) { if (sheet) sheet.remove(); return; }
        if (!sheet) { sheet = document.createElement('style'); sheet.id = 'sm-phone-pics'; document.head.appendChild(sheet); }
        const max = (window.smScreens || {}).mobile || 767;
        sheet.textContent = '@media(max-width:' + max + 'px){' + list.map(i => '[data-ais-id="' + CSS.escape(idOf(i)) + '"]{content:url("' + i.getAttribute('data-ais-phone').replace(/["\\\n]/g, encodeURIComponent) + '")!important}').join('') + '}';
    }

    // ------------------------------------------------------------------
    // Order
    // ------------------------------------------------------------------
    const flowing = p => Array.from(p.children).filter(c => {
        if (isUI(c) || /^(SCRIPT|STYLE|TEMPLATE)$/.test(c.tagName)) return false;
        const s = css(c);
        return s.position !== 'absolute' && s.position !== 'fixed' && (s.display !== 'none' || c.hasAttribute('data-sm-hide'));
    });
    /** The nearest box around the selection that stands beside others in a row, grid or stack. */
    function orderHost(el) {
        if (!el || !el.closest || el === document.body) return null;
        const stop = K.sectionRootOf(el);
        if (!stop || stop === el) return null;
        for (let n = el.closest('a,button') || el; n && n !== stop && n !== document.body; n = n.parentElement) {
            const p = n.parentElement;
            if (p && /flex|grid/.test(css(p).display) && !p.closest('svg,form') && flowing(p).length > 1) return n;
        }
        return null;
    }
    const inOrder = p => flowing(p).map((n, i) => [n, parseInt(css(n).order, 10) || 0, i]).sort((a, b) => a[1] - b[1] || a[2] - b[2]).map(x => x[0]);

    function setOrder(host, device, where) {
        const p = host.parentElement, list = inOrder(p), at = list.indexOf(host);
        const to = { first: 0, earlier: Math.max(0, at - 1), later: Math.min(list.length - 1, at + 1), last: list.length - 1 }[where];
        if (to === undefined || to === at) return;
        list.splice(at, 1); list.splice(to, 0, host);
        const plain = flowing(p);
        // Back in the order of the page: nothing needs to be stored, unless a wider screen has its own order.
        const wider = device === 'mobile' ? plain.some(n => K.managed(idOf(n), 'tablet', '').order || K.managed(idOf(n), 'desktop', '').order) : plain.some(n => K.managed(idOf(n), 'desktop', '').order);
        const same = !wider && list.every((n, i) => n === plain[i]);
        list.forEach((n, i) => K.setManaged(idOf(n), device, 'order', same ? '' : String(i + 1), ''));
    }

    // ------------------------------------------------------------------
    // Text that grows with the screen
    // ------------------------------------------------------------------
    const FROM = 360, TO = 1280;
    const px = v => Math.round(v * 100) / 100;
    function fluid(min, max) {
        const slope = (max - min) / (TO - FROM), base = px(min - slope * FROM);
        return 'clamp(' + Math.min(min, max) + 'px, calc(' + Math.round(slope * 100000) / 1000 + 'vw ' + (base < 0 ? '- ' + -base : '+ ' + base) + 'px), ' + Math.max(min, max) + 'px)';
    }
    function readFluid(el) {
        const v = K.managed(idOf(el), 'desktop', '')['font-size'] || '';
        const m = /^clamp\(\s*([\d.]+)px\s*,.*vw.*,\s*([\d.]+)px\s*\)$/.exec(v);
        return m ? { min: +m[1], max: +m[2] } : null;
    }

    // ------------------------------------------------------------------
    // What the side panel shows and sends
    // ------------------------------------------------------------------
    function describe(el) {
        if (!el || !el.isConnected) return null;
        const host = orderHost(el), img = pictureOf(el), dev = K.device();
        const list = host ? inOrder(host.parentElement) : [];
        const s = img ? css(img) : null;
        const shape = img ? (K.managed(idOf(img), dev, '')['aspect-ratio'] || (dev === 'mobile' && K.managed(idOf(img), 'tablet', '')['aspect-ratio']) || K.managed(idOf(img), 'desktop', '')['aspect-ratio'] || '') : '';
        return {
            device: dev,
            order: host ? { self: host === el, at: list.indexOf(host) + 1, of: list.length } : null,
            fluid: readFluid(el),
            picture: img ? { fit: s.objectFit, pos: s.objectPosition, shape: shape.replace(/\s/g, ''), canShape: canShape(img), phone: img.getAttribute('data-ais-phone') || '', sample: /^data:/.test(img.getAttribute('src') || ''), slot: img.hasAttribute('data-ais-slot') } : null
        };
    }
    const allowed = fn => data => {
        const el = K.selected();
        if (!el || K.locked(el)) return;
        fn(el, data);
        K.refresh();
    };
    const POS = /^(left|center|right) (top|center|bottom)$/, FIT = /^(cover|contain|fill|none|scale-down)$/, SHAPE = /^\d{1,2}\/\d{1,2}$/;

    K.messages = {
        'smwp-order': allowed((el, d) => { const h = orderHost(el); if (h && d.device !== 'desktop') { K.history(); setOrder(h, d.device, d.where); } }),
        'smwp-fluid': allowed((el, d) => {
            K.historyBurst();
            if (d.off) { K.setManaged(idOf(el), 'desktop', 'font-size', '', ''); K.select(el); return; }
            const a = parseFloat(d.min), b = parseFloat(d.max);
            if (!(a >= 8 && a <= 300 && b >= 8 && b <= 300)) return;
            // Own sizes for tablet and phone would stand in the way.
            ['tablet', 'mobile'].forEach(x => K.setManaged(idOf(el), x, 'font-size', '', ''));
            put(el, 'desktop', { 'font-size': fluid(Math.min(a, b), Math.max(a, b)) });
            K.select(el);
        }),
        'smwp-picture': allowed((el, d) => {
            const img = pictureOf(el);
            if (!img) return;
            K.historyBurst();
            if (d.key === 'fit' && (d.value === '' || FIT.test(d.value))) put(img, d.device, { 'object-fit': d.value });
            else if (d.key === 'pos' && (d.value === '' || POS.test(d.value))) put(img, d.device, { 'object-position': d.value });
            else if (d.key === 'shape' && (d.value === '' || SHAPE.test(d.value))) {
                put(img, d.device, { 'aspect-ratio': d.value.replace('/', ' / '), height: d.value ? 'auto' : '' });
                if (d.value && css(img).objectFit === 'fill') put(img, d.device, { 'object-fit': 'cover' });
            }
        }),
        'smwp-phone-picture': allowed((el, d) => {
            const img = pictureOf(el);
            if (!img) return;
            K.history();
            ['data-ais-phone', 'data-ais-phone-set', 'data-ais-phone-id'].forEach(a => img.removeAttribute(a));
            if (d.pic && d.pic.url) {
                img.setAttribute('data-ais-phone', d.pic.url);
                if (d.pic.srcset) img.setAttribute('data-ais-phone-set', d.pic.srcset);
                if (d.pic.id) img.setAttribute('data-ais-phone-id', d.pic.id);
            }
        }),
        'smwp-check': () => audit(),
        'smwp-check-show': d => { const el = document.querySelector('[data-ais-id="' + CSS.escape(String(d.id)) + '"]'); if (el) { K.select(el); el.scrollIntoView({ block: 'center' }); } },
        'smwp-check-fix': d => { fix(d.items || []); audit(); }
    };

    // Dots and Reset also cover the picture inside a box and the box that was ordered.
    const extras = el => {
        const out = [], img = pictureOf(el), host = orderHost(el);
        if (img && img !== el) out.push([img, /^(object-fit|object-position|aspect-ratio)$/]);
        if (host && host !== el) out.push([host, /^order$/]);
        return out;
    };
    const baseChanged = K.changedStyles, baseReset = K.resetStyles;
    K.changedStyles = el => {
        const out = baseChanged(el);
        if (el && el.isConnected) extras(el).forEach(x => { const more = baseChanged(x[0]); Object.keys(more).forEach(d => { const v = more[d].filter(p => x[1].test(p)); if (v.length) out[d] = (out[d] || []).concat(v); }); });
        return out;
    };
    K.resetStyles = (el, props, device, state) => {
        const host = orderHost(el), more = extras(el);
        if ((!props || props.indexOf('order') !== -1) && host) flowing(host.parentElement).forEach(n => (props ? [device] : DEVICES).forEach(d => K.setManaged(idOf(n), d, 'order', '', '')));
        baseReset(el, props, device, state);
        more.forEach(x => {
            const list = ['object-fit', 'object-position', 'aspect-ratio'].filter(p => x[1].test(p) && (!props || props.indexOf(p) !== -1));
            if (list.length) (props ? [device] : DEVICES).forEach(d => list.forEach(p => { K.setManaged(idOf(x[0]), d, p, '', ''); }));
        });
        const img = pictureOf(el);
        if (img && props && props.indexOf('aspect-ratio') !== -1 && K.managed(idOf(img), device, '').height === 'auto') K.setManaged(idOf(img), device, 'height', '', '');
    };
    K.onRefresh = el => { post({ type: 'ai-editor-screen-info', info: describe(el) }); previewPhonePictures(); };

    // ------------------------------------------------------------------
    // Check phone view
    // ------------------------------------------------------------------
    const TAP = 44, SMALL = 12;
    const MOVES = '[data-ais-marquee],[data-ais-slider],[data-ais-fxloop],[data-ais-track],[data-ais-hscroll],.ais-fxo,.ais-cf,.ais-dc,.swiper,.slick-slider,.splide,.glide';
    const words = n => (n.textContent || '').replace(/\s+/g, ' ').trim();
    const seen = n => (n.checkVisibility ? n.checkVisibility({ checkVisibilityCSS: true, visibilityProperty: true }) : !!n.offsetParent);
    function hiddenText(n) {
        const s = css(n), r = n.getBoundingClientRect();
        return n.classList.contains('screen-reader-text') || r.right < 0 || r.width <= 1 || r.height <= 1 || /rect\(0/.test(s.clip);
    }
    function name(n) {
        const own = words(n) || n.getAttribute('aria-label') || n.getAttribute('alt') || n.getAttribute('placeholder') || '';
        const what = { IMG: 'Picture', A: 'Link', BUTTON: 'Button', INPUT: 'Form field', SELECT: 'Form field', TEXTAREA: 'Form field', VIDEO: 'Video', TABLE: 'Table' }[n.tagName] || (/^H[1-6]$/.test(n.tagName) ? 'Heading' : own ? 'Text' : 'Box');
        return what + (own ? ': ' + (own.length > 42 ? own.slice(0, 41) + '…' : own) : '');
    }

    function audit() {
        const doc = document.documentElement, back = [window.scrollX, window.scrollY];
        const out = { wide: [], small: [], tap: [], cut: [], over: [] };
        doc.classList.add('sm-auditing');
        const W = doc.clientWidth, rtl = css(document.body).direction === 'rtl';
        const body = all('body *').filter(n => !isUI(n) && !/^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT|SOURCE|BR|OPTION)$/.test(n.tagName) && !n.closest('svg:not(:root) *') && !(n.closest('svg') && !/^svg$/i.test(n.tagName)));
        const shown = body.filter(n => seen(n) && !n.closest('[data-sm-hide~="mobile"]'));
        const add = (kind, n, note, fix) => { if (out[kind].length < 60) out[kind].push({ id: idOf(n), label: name(n), note: note, fix: !!fix }); };
        const leaves = shown.filter(n => Array.from(n.childNodes).some(c => c.nodeType === 3 && /[\p{L}\p{N}]/u.test(c.nodeValue)) && !hiddenText(n));

        // 1. Wider than the screen.
        const clipOf = n => { for (let p = n.parentElement; p && p !== document.body; p = p.parentElement) { const o = css(p).overflowX; if (o !== 'visible') return p; } return null; };
        if (Math.max(doc.scrollWidth, document.body.scrollWidth) > W + 1) {
            // Words that never wrap stick out of a box that is not too wide itself.
            const reach = new Map();
            leaves.forEach(n => { const g = document.createRange(); g.selectNodeContents(n); const t = g.getBoundingClientRect(); if (t.width > n.getBoundingClientRect().width + 1 && css(n).overflowX === 'visible') reach.set(n, t); });
            const rect = n => reach.get(n) || n.getBoundingClientRect();
            const beyond = shown.filter(n => {
                const s = css(n), r = rect(n);
                if (s.position === 'fixed' || !r.width || hiddenText(n)) return false;
                return (rtl ? r.left < -1 : r.right > W + 1) && !clipOf(n);
            });
            beyond.filter(n => { const r = rect(n); return !beyond.some(m => m !== n && n.contains(m) && (rtl ? rect(m).left <= r.left + 1 : rect(m).right >= r.right - 1)); })
                .filter(n => !/^(TD|TH|TR|TBODY|THEAD)$/.test(n.tagName)).concat(beyond.filter(n => n.tagName === 'TABLE'))
                .filter((n, i, l) => l.indexOf(n) === i)
                .forEach(n => { const r = rect(n); add('wide', n, Math.round(rtl ? -r.left : r.right - W) + ' px too wide', true); });
            if (!out.wide.length) out.wide.push({ id: '', label: 'Something on the page is wider than the screen', note: Math.round(Math.max(doc.scrollWidth, document.body.scrollWidth) - W) + ' px', fix: false });
        }

        // 2. Small text.
        leaves.forEach(n => { const f = parseFloat(css(n).fontSize); if (f < SMALL - .05) add('small', n, Math.round(f * 10) / 10 + ' px', true); });

        // 3. Text cut off.
        const cutBy = new Set();
        leaves.forEach(n => {
            if (n.closest(MOVES) || n.closest('[aria-hidden="true"],details:not([open])')) return;
            const r = n.getBoundingClientRect();
            for (let p = n; p && p !== document.body; p = p.parentElement) {
                const s = css(p);
                // Words in a row that slides, or shortened with dots on purpose, are not lost.
                if (/auto|scroll/.test(s.overflowX + s.overflowY) && (p.scrollWidth > p.clientWidth + 1 || p.scrollHeight > p.clientHeight + 1)) break;
                if (/^\d/.test(s.webkitLineClamp || '') || s.textOverflow === 'ellipsis') break;
                if (!/hidden|clip/.test(s.overflowX + s.overflowY)) continue;
                const b = p.getBoundingClientRect();
                const range = document.createRange(); range.selectNodeContents(n);
                const t = range.getBoundingClientRect();
                const lost = Math.max(/hidden|clip/.test(s.overflowY) ? Math.max(t.bottom - b.bottom, b.top - t.top) : 0, /hidden|clip/.test(s.overflowX) ? Math.max(t.right - b.right, b.left - t.left) : 0);
                if (lost > 6 && r.height && b.height > 1 && !cutBy.has(n)) { cutBy.add(n); add('cut', n, Math.round(lost) + ' px is hidden', false); }
                break;
            }
        });

        // 4. Tap areas, and 5. things that lie on top. Both need the part on the screen.
        const at = (x, y) => document.elementFromPoint(Math.min(W - 1, Math.max(0, x)), y);
        const belongs = (n, hit) => !!hit && (n.contains(hit) || (hit.closest('label') && hit.closest('label').control === n));
        const taps = shown.filter(n => n.matches('a[href],button,input:not([type=hidden]),select,textarea,summary,[role=button],[role=tab]') && !n.disabled && !n.closest('[aria-hidden="true"]'));
        taps.forEach(n => {
            let box = n;
            if (/^(checkbox|radio|file|range)$/.test(n.type || '')) { box = n.closest('label') || (n.labels && n.labels[0]) || n; if (hiddenText(box)) return; }
            else if (hiddenText(n)) return;
            const s = css(n);
            // A link inside a sentence is read, not aimed at.
            if (n.tagName === 'A' && s.display === 'inline' && Array.from(n.parentElement.childNodes).some(c => c.nodeType === 3 && c.nodeValue.trim().length > 2)) return;
            let r = box.getBoundingClientRect();
            if (r.width >= TAP - .5 && r.height >= TAP - .5) return;
            box.scrollIntoView({ block: 'center', inline: 'nearest' });
            r = box.getBoundingClientRect();
            const cx = r.left + r.width / 2, cy = r.top + r.height / 2, h = TAP / 2 - 1;
            const tall = r.height >= TAP - .5 || (belongs(n, at(cx, cy - h)) && belongs(n, at(cx, cy + h)));
            const broad = r.width >= TAP - .5 || (belongs(n, at(cx - h, cy)) && belongs(n, at(cx + h, cy)));
            if (!tall || !broad) add('tap', n, Math.round(r.width) + ' × ' + Math.round(r.height) + ' px', true);
        });
        const covers = new Set();
        leaves.concat(taps.filter(n => !words(n))).forEach(n => {
            if (n.closest(MOVES) || n.closest('[aria-hidden="true"]') || css(n).pointerEvents === 'none') return;
            n.scrollIntoView({ block: 'center', inline: 'nearest' });
            const r = n.getClientRects()[0];
            if (!r || !r.width) return;
            const x = r.left + r.width / 2, y = r.top + r.height / 2;
            if (x < 0 || x > W || y < 0 || y > window.innerHeight) return;
            const top = at(x, y);
            if (!top || belongs(n, top) || top.contains(n) || n.contains(top) || isUI(top)) return;
            const s = css(top), solid = /^(IMG|VIDEO|IFRAME)$/.test(top.tagName) || (parseFloat((/rgba?\([^)]*?,\s*([\d.]+)\)$/.exec(s.backgroundColor) || [0, /^rgb\(/.test(s.backgroundColor) ? 1 : 0])[1]) > .5);
            if (!solid || +s.opacity < .5 || covers.has(n.parentElement)) return;
            covers.add(n.parentElement);
            add('over', n, 'Behind: ' + name(top), false);
        });
        window.scrollTo(back[0], back[1]);
        doc.classList.remove('sm-auditing');
        post({ type: 'ai-editor-check-result', width: W, result: out });
    }

    /** Phone only: other screens keep the design. */
    function fix(items) {
        const list = items.map(i => [i.kind, document.querySelector('[data-ais-id="' + CSS.escape(String(i.id)) + '"]')]).filter(x => x[1] && !K.locked(x[1]) && !K.componentHost(x[1]));
        if (!list.length) { K.say(false, 'This belongs to a shared section. Open that section to change it.'); return; }
        K.history();
        list.forEach(x => {
            const n = x[1], s = css(n);
            if (x[0] === 'small') put(n, 'mobile', { 'font-size': SMALL + 'px' });
            else if (x[0] === 'tap') {
                const t = /^(checkbox|radio|file|range)$/.test(n.type || '') && n.closest('label') ? n.closest('label') : n;
                const d = { 'min-height': TAP + 'px', 'min-width': TAP + 'px', 'box-sizing': 'border-box' }, sd = css(t);
                if (!/^(INPUT|SELECT|TEXTAREA)$/.test(t.tagName)) {
                    if (!/flex|grid/.test(sd.display)) d.display = /^inline/.test(sd.display) ? 'inline-flex' : 'flex';
                    if (!/grid/.test(sd.display)) { d['align-items'] = 'center'; if (sd.textAlign === 'center' || !words(t)) d['justify-content'] = 'center'; }
                }
                put(t, 'mobile', d);
            } else if (x[0] === 'wide') {
                const d = { 'max-width': '100%', 'min-width': '0', 'box-sizing': 'border-box' };
                if (s.whiteSpace === 'nowrap') d['white-space'] = 'normal';
                if (words(n)) d['overflow-wrap'] = 'anywhere';
                if (/flex/.test(s.display) && s.flexWrap === 'nowrap') d['flex-wrap'] = 'wrap';
                if (n.tagName === 'TABLE') { d.display = 'block'; d['overflow-x'] = 'auto'; }
                put(n, 'mobile', d);
            }
        });
    }

    previewPhonePictures();
    if (K.selected()) K.refresh();
})();
