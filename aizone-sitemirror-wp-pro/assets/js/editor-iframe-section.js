/**
 * v15.7.0: whole-section tools on the canvas.
 *
 *  - Section look: colours, space, width, corners, alignment, columns
 *  - Settings: speed, dates, numbers, prices, filter groups, links
 *  - Change design: another section of the same kind, same content
 *  - Reset for one setting, one element or one section
 *  - Dragging items into a new order
 *
 * Works through window.smKit, which editor-iframe.js opens in the editor only.
 */
(function () {
    'use strict';
    const K = window.smKit;
    if (!K) return;

    const post = m => window.parent.postMessage(m, window.location.origin);
    const all = (sel, n) => Array.from(n.querySelectorAll(sel));
    const tokens = v => (v || '').split(/\s+/).filter(Boolean);
    const css = n => window.getComputedStyle(n);
    const isUI = n => !!n.closest('.ai-editor-ui');
    const SKIP = /^(SCRIPT|STYLE|TEMPLATE|NOSCRIPT|OPTION)$/;

    // ------------------------------------------------------------------
    // Colours
    // ------------------------------------------------------------------
    const ink2d = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    const seen = {};
    /** Any computed colour as [r, g, b, alpha 0-1]. */
    function rgba(str) {
        if (!str) return [0, 0, 0, 0];
        if (seen[str]) return seen[str];
        let m = /^rgba?\(([\d.]+), ?([\d.]+), ?([\d.]+)(?:, ?([\d.]+))?\)$/.exec(str), out;
        if (m) out = [+m[1], +m[2], +m[3], m[4] === undefined ? 1 : +m[4]];
        else {
            ink2d.clearRect(0, 0, 1, 1);
            ink2d.fillStyle = 'rgba(0,0,0,0)';
            ink2d.fillStyle = str;
            ink2d.fillRect(0, 0, 1, 1);
            const d = ink2d.getImageData(0, 0, 1, 1).data;
            out = [d[0], d[1], d[2], d[3] / 255];
        }
        return (seen[str] = out);
    }
    const hex = c => '#' + c.slice(0, 3).map(x => Math.round(x).toString(16).padStart(2, '0')).join('');
    const mix = (a, b, share) => [0, 1, 2].map(i => a[i] * share + b[i] * (1 - share));
    function light(c) {
        const f = c.slice(0, 3).map(x => { x /= 255; return x <= .03928 ? x / 12.92 : Math.pow((x + .055) / 1.055, 2.4); });
        return .2126 * f[0] + .7152 * f[1] + .0722 * f[2];
    }
    function contrast(a, b) {
        const x = light(a), y = light(b);
        return (Math.max(x, y) + .05) / (Math.min(x, y) + .05);
    }
    const near = (a, b) => Math.abs(a[0] - b[0]) + Math.abs(a[1] - b[1]) + Math.abs(a[2] - b[2]) < 8;
    /** What a colour value, a design colour included, looks like inside this section. */
    function resolve(root, value) {
        const p = document.createElement('i');
        p.className = 'ai-editor-ui';
        p.style.cssText = 'display:none';
        p.style.setProperty('color', value, 'important');
        root.appendChild(p);
        const c = rgba(css(p).color);
        p.remove();
        return c;
    }
    const COLOUR = /^(#[0-9a-f]{3}|#[0-9a-f]{6}|rgba?\([\d.,\s%]+\)|var\(--ais-[a-z-]+(,\s*#[0-9a-f]{3,6})?\))$/i;

    // ------------------------------------------------------------------
    // Section look: finding the parts each setting belongs to
    // ------------------------------------------------------------------
    /** Runs fn while the section shows its own design, without a visible flicker. */
    function bare(root, fn) {
        const had = root.getAttribute('data-ais-look');
        if (had === null) return fn();
        root.setAttribute('data-ais-still', '');
        root.removeAttribute('data-ais-look');
        try { return fn(); } finally {
            root.setAttribute('data-ais-look', had);
            void root.offsetWidth;
            root.removeAttribute('data-ais-still');
        }
    }

    function solidImage(bg) {
        if (!bg || bg === 'none') return false;
        if (/url\(/.test(bg)) return true;
        const cols = bg.match(/rgba?\([^)]*\)|color\([^)]*\)/g) || [];
        return !cols.length || cols.some(c => rgba(c)[3] > .35);
    }
    const clipsText = c => (c.webkitBackgroundClip || c.backgroundClip) === 'text';

    /** A layer that fills its parent and hides the parent's own background. */
    function coverIn(node) {
        const box = node.getBoundingClientRect();
        if (!box.width || !box.height) return null;
        return Array.from(node.children).find(c => {
            if (SKIP.test(c.tagName) || c.classList.contains('ai-editor-ui')) return false;
            const s = css(c);
            if (s.position !== 'absolute' || s.display === 'none' || +s.opacity < .35) return false;
            const r = c.getBoundingClientRect();
            if (r.width < box.width * .9 || r.height < box.height * .85) return false;
            if (/^(IMG|VIDEO|PICTURE|IFRAME)$/.test(c.tagName)) return true;
            if (c.textContent.trim()) return false;
            return rgba(s.backgroundColor)[3] > .5 || /url\(/.test(s.backgroundImage) || !!c.querySelector('img,video');
        }) || null;
    }

    function partsOf(root) {
        return bare(root, () => {
            const rule = K.itemRule(root), items = K.sectionItems(root, rule);
            const inItem = n => items.some(i => i.contains(n));
            const box = root.getBoundingClientRect();
            const rs = css(root);
            const kind = root.getAttribute('data-ais-section') || '';
            const bar = /^(HEADER|FOOTER)$/.test(root.tagName) || /^(announcement|floating|cookie|calm)/.test(kind);
            const P = { t: [], m: [], x: [], a: [], l: [], p: [], w: [], r: [], c: [], h: [], n: [], j: [], k: [], g: [], il: [], ic: [], ir: [], e: [], solid: [], items: items, bar: bar, kind: kind };

            // The colour the section stands on.
            let base = null;
            for (let n = root; n && !base; n = n.parentElement) { const c = rgba(css(n).backgroundColor); if (c[3] > .5) base = c; }
            P.base = base || [255, 255, 255, 1];
            if (rs.backgroundImage !== 'none' && !/url\(/.test(rs.backgroundImage)) {
                const c = (rs.backgroundImage.match(/rgba?\([^)]*\)/g) || []).map(rgba).filter(x => x[3] > .5);
                if (c.length) P.base = mix(c[0], c[c.length - 1], .5).concat(1);
            }
            P.cover = !!coverIn(root) || kind === 'hero-slider' || /url\(/.test(rs.backgroundImage);

            const tone = {};
            const base0 = kind ? { '--ais-accent': '#ea580c', '--ais-accent-dark': '#c2410c', '--ais-accent-bright': '#fb923c', '--ais-accent-ink': '#9a3412', '--ais-accent-line': '#fed7aa' } : {};
            ['--ais-accent', '--ais-accent-dark', '--ais-accent-bright', '--ais-accent-ink', '--ais-accent-line'].forEach(v => { const raw = rs.getPropertyValue(v).trim() || base0[v]; if (raw) tone[v] = resolve(root, raw); });
            const accent = c => Object.values(tone).some(t => near(t, c));

            // Own surface: a card or button that keeps its own colours.
            const owns = new Map();
            const own = n => {
                if (owns.has(n)) return owns.get(n);
                const s = css(n);
                const v = rgba(s.backgroundColor)[3] > .35 || (solidImage(s.backgroundImage) && !clipsText(s)) || !!coverIn(n);
                owns.set(n, v);
                return v;
            };
            const onSurface = n => { for (; n && n !== root; n = n.parentElement) if (own(n)) return false; return true; };

            const nodes = all('*', root).filter(n => !SKIP.test(n.tagName) && !isUI(n) && !n.closest('svg,form'));
            const direct = n => Array.from(n.childNodes).some(c => c.nodeType === 3 && c.nodeValue.trim());
            const shown = [];
            nodes.forEach(n => {
                const s = css(n);
                if (direct(n) && s.position !== 'fixed' && onSurface(n)) {
                    const c = rgba(s.color);
                    if (clipsText(s)) { P.t.push(n); P.x.push(n); }
                    else if (accent(c)) P.a.push(n);
                    else shown.push([n, contrast(c, P.base)]);
                }
                const bw = parseFloat(s.borderTopWidth) + parseFloat(s.borderBottomWidth) + parseFloat(s.borderLeftWidth) + parseFloat(s.borderRightWidth);
                if (bw && s.borderStyle !== 'none' && onSurface(n)) {
                    const c = [s.borderTopColor, s.borderBottomColor, s.borderLeftColor, s.borderRightColor].map(rgba);
                    if (!c.some(accent)) P.l.push(n);
                }
                if (n.offsetWidth > 24 && n.offsetHeight > 24 && own(n) && !solidImage(s.backgroundImage) && onSurface(n.parentElement)) P.solid.push([n, rgba(s.backgroundColor), s.boxShadow !== 'none', bw && s.borderStyle !== 'none' ? rgba(s.borderTopColor) : null]);
                const rad = parseFloat(s.borderTopLeftRadius);
                if (n.offsetWidth > 24 && /^[\d.]+px$/.test(s.borderTopLeftRadius) && rad > 0 && s.borderTopLeftRadius === s.borderTopRightRadius && s.borderTopLeftRadius === s.borderBottomLeftRadius && s.borderTopLeftRadius === s.borderBottomRightRadius
                    && rad < Math.min(n.offsetWidth, n.offsetHeight) / 2 - 1) P.r.push(n);
            });
            const most = Math.max(1, ...shown.map(x => x[1]));
            shown.forEach(x => (x[1] >= most * .7 ? P.t : P.m).push(x[0]));
            if (!P.r.length) {
                P.r = (items.length ? items : []).filter(i => own(i) || parseFloat(css(i).borderTopWidth));
                if (!P.r.length) P.r = all('img,video', root).filter(i => !isUI(i) && i.offsetWidth > 60 && i.offsetWidth < box.width * .95);
            }

            // Space above and below.
            const padded = n => { const s = css(n); return parseFloat(s.paddingTop) + parseFloat(s.paddingBottom) > 0; };
            let pad = root;
            if (!padded(root)) {
                let level = [root];
                for (let d = 0; d < 3 && level.length; d++) {
                    level = [].concat(...level.map(n => Array.from(n.children))).filter(n => !SKIP.test(n.tagName) && !isUI(n) && css(n).position !== 'absolute');
                    const hit = level.length === 1 && level[0].offsetWidth > box.width * .6 && padded(level[0]) ? level[0] : null;
                    if (hit) { pad = hit; break; }
                    if (level.length > 1) break;
                }
            }
            if (!/^(divider|floating|cookie|calm)/.test(kind)) P.p = [pad];

            // Content width: the outermost boxes that hold the content in.
            const wide = n => { const m = css(n).maxWidth; return /px$/.test(m) && parseFloat(m) >= 560 && !direct(n) && !/^(H\d|P|IMG|FIGURE|FORM|UL|BLOCKQUOTE)$/.test(n.tagName); };
            const walk = (n, d) => Array.from(n.children).forEach(c => {
                if (SKIP.test(c.tagName) || isUI(c) || inItem(c) || css(c).position === 'absolute' && !c.children.length) return;
                if (wide(c)) P.w.push(c); else if (d < 3) walk(c, d + 1);
            });
            if (!/^(floating|cookie|calm|divider)/.test(kind)) walk(root, 1);

            // Columns.
            const grid = items.length ? items[0].parentElement : kind ? null : nodes.filter(n => css(n).display === 'grid' && n.children.length > 2).sort((a, b) => b.offsetWidth * b.offsetHeight - a.offsetWidth * a.offsetHeight)[0];
            if (grid && !bar && css(grid).display === 'grid' && !grid.closest('form') && !NO_COLUMNS[kind]) {
                const kids = Array.from(grid.children).filter(n => !isUI(n));
                const plain = kids.every(k => { const s = css(k); return !/span [2-9]/.test(s.gridColumnStart + s.gridColumnEnd) && !/^\d/.test(s.gridColumnStart); });
                const cols = css(grid).gridTemplateColumns.split(' ').length;
                if (kids.length > 1 && plain && (items.length || cols > 1) && (cols > 1 || window.innerWidth < 1025) && items.every(i => i.parentElement === grid)) P.c = [grid];
            }

            // Alignment of the heading, its text and buttons; items keep their own.
            if (!bar && !/^(divider|clip-reveal)/.test(kind)) {
                const holds = n => items.some(i => n.contains(i));
                const set = new Set();
                nodes.forEach(n => {
                    if (!direct(n) || inItem(n) || n.closest('a,button') !== null && !n.matches('a,button')) return;
                    for (let x = n; x && x !== root && !holds(x); x = x.parentElement) set.add(x);
                    // A small label or button placed beside a list: its box turns, the list keeps its own.
                    const up = n.closest('a,button') || n, box2 = up.parentElement;
                    if (/^inline/.test(css(up).display) && box2 !== root && holds(box2) && /^(block|flow-root|list-item)$/.test(css(box2).display)) {
                        P.h.push(box2);
                        items.forEach(i => { if (box2.contains(i)) P['i' + ({ center: 'c', right: 'r', end: 'r' }[css(i).textAlign] || 'l')].push(i); });
                    }
                });
                set.forEach(n => {
                    const s = css(n), ps = css(n.parentElement);
                    const flex = /flex/.test(s.display), grid = s.display === 'grid';
                    if (!/^inline/.test(s.display) && !/^(A|BUTTON)$/.test(n.tagName)) {
                        P.h.push(n);
                        if (/^(block|flow-root|list-item)$/.test(ps.display) && s.position !== 'absolute' && n.offsetWidth < n.parentElement.clientWidth - parseFloat(ps.paddingLeft) - parseFloat(ps.paddingRight) - 2) P.n.push(n);
                    }
                    if (flex && s.flexDirection === 'row' && !n.querySelector('h1,h2,h3') && !/^(A|BUTTON)$/.test(n.tagName)) P.j.push(n);
                    if (flex && s.flexDirection === 'column' && !/^(normal|stretch)$/.test(s.alignItems)) P.k.push(n);
                    if (grid && s.gridTemplateColumns.split(' ').length === 1) P.g.push(n);
                });
                const head = P.h.find(n => /^H[1-6]$/.test(n.tagName)) || P.h[0];
                P.align = head ? { center: 'c', '-webkit-center': 'c', right: 'r', end: 'r' }[css(head).textAlign] || 'l' : '';
                for (let x = head; x && x !== root; x = x.parentElement) {
                    // Heading and arrows share one line: there is no room to turn it.
                    const up = css(x.parentElement);
                    if (/flex/.test(up.display) && up.flexDirection === 'row' && css(x).flexGrow === '0' && css(x).flexBasis === 'auto' && x.parentElement.children.length > 1 && x.offsetWidth < x.parentElement.clientWidth * .5) P.align = '';
                }
                if (P.align && head && P.align === 'l') { const pk = P.k.find(n => n.contains(head)); if (pk && css(pk).alignItems === 'center') P.align = 'c'; }
            }

            const ps = css(pad);
            P.now = {
                pt: Math.round(parseFloat(ps.paddingTop)) || 0, pb: Math.round(parseFloat(ps.paddingBottom)) || 0,
                w: P.w[0] ? parseFloat(css(P.w[0]).maxWidth) : 0,
                r: P.r[0] ? Math.round(parseFloat(css(P.r[0]).borderTopLeftRadius)) || 0 : 0,
                cl: P.c[0] ? css(P.c[0]).gridTemplateColumns.split(' ').length : 0,
                bg: hex(P.base), ink: P.t[0] ? hex(rgba(css(P.t[0]).color)) : '#0f172a',
                accent: tone['--ais-accent'] ? hex(tone['--ais-accent']) : '',
                al: P.align || ''
            };
            return P;
        });
    }
    // One picture or column per line is the design itself here.
    const NO_COLUMNS = { 'contact': 1, 'pricing-compare': 1, 'masonry': 1, 'bento-features': 1, 'hero-app': 1, 'booking': 1, 'gallery-lightbox': 1, 'timeline': 1, 'orbit': 1, 'coverflow': 1, 'hero-slider': 1, 'testimonial-carousel': 1, 'testimonial-stack': 1 };

    function clearMarks(root) {
        [root].concat(all('[data-ais-lk]', root)).forEach(n => n.removeAttribute('data-ais-lk'));
    }

    const SAME_MARKS = ['w', 'r', 'p', 'c'], LINE_MARKS = ['h', 'n', 'j', 'k', 'g', 'il', 'ic', 'ir'];

    /**
     * Puts the marks on the parts that the settings in use belong to.
     *
     * A row on a computer can be a stack on a phone, so the parts to line up
     * are marked for each screen on its own (h, ht, hp) and only while that
     * screen is in view. What was found on another screen stays.
     */
    function mark(root, P) {
        const used = tokens(root.getAttribute('data-ais-look'));
        P = P || partsOf(root);
        const here = SUFFIX[K.device()] || '';
        const line = /^(?:h|n|j|k|g|il|ic|ir)([tp]?)$/;
        const earlier = [root].concat(all('[data-ais-lk]', root)).map(n => [n, tokens(n.getAttribute('data-ais-lk'))]);
        clearMarks(root);
        if (!used.length) { root.removeAttribute('data-ais-look'); return; }
        const need = { edge: 'e', ink: 'tmx', acc: 'a', line: 'l', w: 'w', r: 'r' };
        const letters = new Set(), screens = new Set();
        used.forEach(u => {
            const al = /^al([tp]?)-/.exec(u);
            if (need[u]) need[u].split('').forEach(c => letters.add(c));
            else if (/^p[tb]/.test(u)) letters.add('p');
            else if (/^cl/.test(u)) letters.add('c');
            else if (al) screens.add(al[1]);
        });
        const add = (n, t) => { const v = tokens(n.getAttribute('data-ais-lk')); if (v.indexOf(t) === -1) n.setAttribute('data-ais-lk', v.concat(t).join(' ')); };
        letters.forEach(c => P[c].forEach(n => add(n, c)));
        earlier.forEach(x => x[1].forEach(t => { if (SAME_MARKS.indexOf(t) !== -1 && letters.has(t)) add(x[0], t); }));
        screens.forEach(s => {
            const old = earlier.map(x => [x[0], x[1].filter(t => { const m = line.exec(t); return m && m[1] === s; })]).filter(x => x[1].length);
            if (s === here || !old.length) LINE_MARKS.forEach(c => P[c].forEach(n => add(n, c + s)));
            else old.forEach(x => x[1].forEach(t => add(x[0], t)));
        });
    }

    const TONES = ['--ais-accent', '--ais-accent-dark', '--ais-accent-soft', '--ais-accent-line', '--ais-accent-ink', '--ais-accent-bright', '--ais-accent-rgb'];
    const has = (root, t) => tokens(root.getAttribute('data-ais-look')).indexOf(t) !== -1;
    function use(root, t, on) {
        const v = tokens(root.getAttribute('data-ais-look')).filter(x => x !== t);
        if (on) v.push(t);
        if (v.length) root.setAttribute('data-ais-look', v.join(' ')); else root.removeAttribute('data-ais-look');
    }
    function hold(root, name, value) {
        if (value === '' || value === null) root.style.removeProperty(name); else root.style.setProperty(name, value);
        if (!root.getAttribute('style')) root.removeAttribute('style');
    }

    /** Text, small text, accents and lines that can be read on the chosen background. */
    function colours(root, P) {
        const bg = has(root, 'bg') ? resolve(root, root.style.getPropertyValue('--l-bg')) : P.base;
        const own = has(root, 'own');
        P.e = [];
        if (!has(root, 'bg') && !own) {
            ['ink', 'acc', 'line', 'edge'].forEach(t => use(root, t, false));
            ['--l-ink', '--l-mut', '--l-acc', '--l-line', '--l-edge'].forEach(v => hold(root, v, ''));
            return;
        }
        const design = resolve(root, 'var(--ais-ink,#0f172a)');
        const dark = contrast(design, bg) > 4.5 ? design : [15, 23, 42], white = [255, 255, 255];
        const ink = own ? resolve(root, root.style.getPropertyValue('--l-ink')) : (contrast(dark, bg) >= contrast(white, bg) ? dark : white);
        let share = .74, mut = mix(ink, bg, share);
        while (share < 1 && contrast(mut, bg) < 4.8) { share += .04; mut = mix(ink, bg, Math.min(1, share)); }
        if (!own) hold(root, '--l-ink', hex(ink));
        hold(root, '--l-mut', hex(mut));
        use(root, 'ink', true);
        if (!has(root, 'bg')) { hold(root, '--l-edge', ''); use(root, 'edge', false); return; }
        // A button or card in the same colour as the new background needs an edge.
        const pale = light(bg) > .5;
        P.e = P.solid.filter(x => x[1][3] > .6 && contrast(x[1], bg) < 1.18 && !(pale && x[2]) && !(x[3] && x[3][3] > .3 && contrast(x[3], bg) > (pale ? 1.1 : 1.6))).map(x => x[0]);
        hold(root, '--l-edge', P.e.length ? hex(mix(ink, bg, pale ? .16 : .42)) : ''); use(root, 'edge', P.e.length > 0);
        hold(root, '--l-line', hex(mix(ink, bg, .26)));
        use(root, 'line', true);
        const names = ['var(--ais-accent,#ea580c)', 'var(--ais-accent-bright,#fb923c)', 'var(--ais-accent-dark,#c2410c)', 'var(--ais-accent-ink,#9a3412)'];
        hold(root, '--l-acc', names.find(n => contrast(resolve(root, n), bg) >= 4.5) || hex(ink));
        use(root, 'acc', true);
    }

    const SUFFIX = { desktop: '', tablet: 't', mobile: 'p' };
    const between = (v, a, b) => Math.min(b, Math.max(a, Math.round(parseFloat(v))));

    /** One look setting. An empty value goes back to the design's own. */
    function setLook(root, key, value, device) {
        const P = partsOf(root), d = SUFFIX[device] || '';
        const off = value === '' || value === null || value === undefined;
        if (key === 'bg') {
            if (!off && !COLOUR.test(value)) return false;
            hold(root, '--l-bg', off ? '' : value); use(root, 'bg', !off);
            // One place decides: a background from the Style tab steps aside.
            if (!off) K.dropManaged(root, /^background(-color|-image)?$/);
            colours(root, P);
        } else if (key === 'ink') {
            if (!off && !COLOUR.test(value)) return false;
            hold(root, '--l-ink', off ? '' : value); use(root, 'own', !off);
            colours(root, P);
        } else if (key === 'accent') {
            if (!off && !/^#[0-9a-f]{6}$/i.test(value)) return false;
            TONES.forEach(t => hold(root, t, ''));
            if (!off) {
                const a = rgba(resolveHex(value)), k = [0, 0, 0], w = [255, 255, 255];
                const v = [value, hex(mix(a, k, .78)), hex(mix(a, w, .08)), hex(mix(a, w, .3)), hex(mix(a, k, .62)), hex(mix(a, w, .42)), a.slice(0, 3).join(',')];
                TONES.forEach((t, i) => hold(root, t, v[i]));
            }
            colours(root, P);
        } else if (key === 'pt' || key === 'pb') {
            hold(root, '--l-' + key + d, off ? '' : between(value, 0, 400) + 'px'); use(root, key + d, !off);
        } else if (key === 'cl') {
            hold(root, '--l-cl' + d, off ? '' : String(between(value, 1, d === 'p' ? 2 : 6)));
            if (!d) hold(root, '--l-cla', off ? '' : String(Math.min(3, between(value, 1, 6) > 3 ? 2 : between(value, 1, 6))));
            use(root, 'cl' + d, !off);
        } else if (key === 'w') {
            const v = String(value);
            hold(root, '--l-w', off ? '' : v === 'full' ? '100%' : between(v, 320, 2400) + 'px'); use(root, 'w', !off);
        } else if (key === 'r') {
            hold(root, '--l-r', off ? '' : between(value, 0, 80) + 'px'); use(root, 'r', !off);
        } else if (key === 'al') {
            ['l', 'c', 'r'].forEach(x => use(root, 'al' + d + '-' + x, !off && x === value));
        } else return false;
        if (!/^(bg|ink|accent)$/.test(key)) colours(root, P);
        mark(root, P);
        return true;
    }
    function resolveHex(h) { return 'rgb(' + [1, 3, 5].map(i => parseInt(h.substr(i, 2), 16)).join(', ') + ')'; }

    function clearLook(root) {
        tokens(root.getAttribute('data-ais-look')).forEach(t => use(root, t, false));
        Array.from(root.style).filter(p => /^--l-/.test(p) || TONES.indexOf(p) !== -1).forEach(p => root.style.removeProperty(p));
        if (!root.getAttribute('style')) root.removeAttribute('style');
        clearMarks(root);
    }

    function describeLook(root) {
        const P = partsOf(root), dev = K.device(), d = SUFFIX[dev] || '';
        const get = n => root.style.getPropertyValue(n).trim();
        const num = (key, fall) => { const v = parseFloat(get('--l-' + key)); return isNaN(v) ? fall : v; };
        const base = num('pt', NaN), basb = num('pb', NaN), f = d === 'p' ? .6 : d === 't' ? .8 : 1;
        const follow = (v, own) => isNaN(v) ? own : Math.round(v * f);
        const kind = P.kind;
        const plain = /^(divider|floating|cookie|calm)/.test(kind);
        const w = get('--l-w');
        const alignOf = s => ['l', 'c', 'r'].find(x => has(root, 'al' + s + '-' + x)) || (s === 'p' ? alignOf('t') : s === 't' ? alignOf('') : '');
        // Where a value for this screen comes from.
        const from = (key, list) => { if (!d) return ''; const wider = d === 'p' ? [['t', 'tablet'], ['', 'computer']] : [['', 'computer']]; const hit = wider.find(x => list(x[0])); return hit ? hit[1] : 'design'; };
        return {
            device: dev,
            can: {
                bg: !plain && !P.cover, ink: !plain && (P.t.length + P.m.length > 0), accent: !!P.now.accent && !/^divider/.test(kind),
                space: P.p.length > 0, w: P.w.length > 0, r: P.r.length > 0, al: !!P.align, cl: P.c.length > 0
            },
            cover: P.cover && !plain,
            value: {
                bg: get('--l-bg') || '', bgSeen: has(root, 'bg') ? hex(resolve(root, get('--l-bg'))) : P.now.bg,
                ink: has(root, 'own') ? get('--l-ink') : '', inkSeen: has(root, 'ink') ? hex(resolve(root, get('--l-ink'))) : P.now.ink,
                accent: get('--ais-accent'), accentSeen: get('--ais-accent') || P.now.accent,
                pt: num('pt' + d, follow(base, P.now.pt)), pb: num('pb' + d, follow(basb, P.now.pb)),
                w: w === '100%' ? 'full' : w ? parseFloat(w) : '', wSeen: P.now.w,
                r: num('r', P.now.r),
                al: alignOf(d) || P.align || '',
                cl: num('cl' + d, d === 't' ? num('cla', P.now.cl) : P.now.cl)
            },
            changed: {
                bg: has(root, 'bg'), ink: has(root, 'own'), accent: !!get('--ais-accent'), pt: has(root, 'pt' + d), pb: has(root, 'pb' + d),
                w: has(root, 'w'), r: has(root, 'r'), al: ['l', 'c', 'r'].some(x => has(root, 'al' + d + '-' + x)), cl: has(root, 'cl' + d)
            },
            from: { pt: from('pt', s => has(root, 'pt' + s)), pb: from('pb', s => has(root, 'pb' + s)), cl: from('cl', s => has(root, 'cl' + s)), al: from('al', s => ['l', 'c', 'r'].some(x => has(root, 'al' + s + '-' + x))) },
            weak: get('--ais-accent') ? contrast(resolve(root, get('--ais-accent')), [255, 255, 255]) < 3 : false,
            faint: has(root, 'own') && contrast(resolve(root, get('--l-ink')), has(root, 'bg') ? resolve(root, get('--l-bg')) : P.base) < 4.5
        };
    }

    // ------------------------------------------------------------------
    // Settings of moving and counting sections
    // ------------------------------------------------------------------
    const words = n => (n ? n.textContent.replace(/\s+/g, ' ').trim() : '');
    const brief = s => (s.length > 34 ? s.slice(0, 33) + '…' : s);
    const plainNumber = s => parseFloat(String(s).replace(/,/g, ''));
    const written = v => { const dec = (String(v).split('.')[1] || '').length; return Number(v).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec }); };
    const PARTS = /^([^\d]*?)(\d[\d,]*(?:\.\d+)?)(.*)$/;

    function countText(el) {
        el.textContent = (el.getAttribute('data-ais-prefix') || '') + written(plainNumber(el.getAttribute('data-ais-count')) || 0) + (el.getAttribute('data-ais-suffix') || '');
    }

    /** Text typed on the page wins over the value the live page counts to. */
    function syncNumbers(scope) {
        all('[data-ais-count]', scope).forEach(el => {
            if (!el.children.length && !words(el)) return;
            const live = (el.getAttribute('data-ais-prefix') || '') + written(plainNumber(el.getAttribute('data-ais-count')) || 0) + (el.getAttribute('data-ais-suffix') || '');
            if (words(el) === live.replace(/\s+/g, ' ').trim()) return;
            const m = PARTS.exec(words(el));
            if (!m) { el.removeAttribute('data-ais-count'); return; }
            const v = m[2].replace(/,/g, '');
            if (plainNumber(el.getAttribute('data-ais-count')) !== parseFloat(v)) el.setAttribute('data-ais-count', v);
            [['prefix', m[1]], ['suffix', m[3]]].forEach(x => {
                if ((el.getAttribute('data-ais-' + x[0]) || '').trim() === x[1].trim()) return;
                if (x[1]) el.setAttribute('data-ais-' + x[0], x[1]); else el.removeAttribute('data-ais-' + x[0]);
            });
        });
        all('[data-ais-ring]', scope).forEach(el => {
            const m = /\d+(?:\.\d+)?/.exec(words(el));
            if (!m) return;
            const v = String(Math.min(100, parseFloat(m[0])));
            if (el.getAttribute('data-ais-ring') !== v) { el.setAttribute('data-ais-ring', v); el.style.setProperty('--pf', v); }
        });
        all('[data-m]', scope).forEach(el => { const t = words(el); if (t && t !== el.getAttribute('data-m') && t !== el.getAttribute('data-y')) el.setAttribute('data-m', t); });
    }

    function estimate(c) {
        const cur = c.getAttribute('data-cur') || '', base = +c.getAttribute('data-base') || 0, sp = +c.getAttribute('data-spread') || 0, rd = +c.getAttribute('data-round') || 1;
        const money = n => cur.replace(/ /g, '\u00a0') + Math.round(n).toLocaleString('en-US');
        let t = base;
        all('input[type=range]', c).forEach(i => {
            const o = i.parentNode.querySelector('[data-calc-v]'), v = +i.getAttribute('value');
            if (o) o.textContent = v;
            t += v * (+i.getAttribute('data-per') || 0);
        });
        const out = c.querySelector('[data-calc-out]');
        const lo = money(Math.round(t * (1 - sp / 100) / rd) * rd), hi = money(Math.round(t * (1 + sp / 100) / rd) * rd);
        if (out) out.textContent = sp > 0 && lo !== hi ? lo + ' to ' + hi : money(Math.round(t / rd) * rd);
    }

    function clock(el) {
        const ms = Math.max(0, Date.parse(el.getAttribute('data-ais-countdown')) - Date.now()), s = Math.floor(ms / 1000);
        const v = { d: Math.floor(s / 86400), h: Math.floor(s % 86400 / 3600), m: Math.floor(s % 3600 / 60), s: s % 60 };
        Object.keys(v).forEach(k => { const n = el.querySelector('[data-u="' + k + '"]'); if (n) n.textContent = String(v[k]).padStart(2, '0'); });
    }

    const attr = (el, name, fall) => ({ get: () => el.getAttribute(name) || fall || '', set: v => { if (v === '') el.removeAttribute(name); else el.setAttribute(name, v); } });
    const number = (v, a, b, step) => { v = parseFloat(v); if (isNaN(v)) return null; v = Math.min(b, Math.max(a, v)); return step ? Math.round(v / step) * step : v; };

    /**
     * What can be set in this section: { k key, label, t type, get, set, ... }.
     * set() returns false when the value cannot be used.
     */
    function settingsOf(root) {
        const S = [];
        const add = (k, label, t, get, set, more) => S.push(Object.assign({ k: k, label: label, t: t, get: get, set: set }, more || {}));
        const toggle = (k, label, sel, host) => {
            const els = all(sel, host);
            if (els.length) add(k, label, 'toggle', () => (els.every(e => !e.hasAttribute('data-ais-off')) ? '1' : ''), v => els.forEach(e => { if (v) e.removeAttribute('data-ais-off'); else e.setAttribute('data-ais-off', ''); }));
        };
        const each = sel => (root.matches(sel) ? [root] : []).concat(all(sel, root)).filter(n => !isUI(n));

        each('[data-ais-slider]').forEach((el, i) => {
            const speed = attr(el, 'data-ais-autoplay');
            add('auto' + i, 'Move by itself', 'toggle', () => (+speed.get() > 0 ? '1' : ''), v => {
                // Switching off keeps the speed for later.
                if (v) { speed.set(el.getAttribute('data-ais-auto-was') || '6000'); el.removeAttribute('data-ais-auto-was'); }
                else { if (+speed.get() > 0) el.setAttribute('data-ais-auto-was', speed.get()); speed.set('0'); }
            });
            if (+speed.get() > 0) add('speed' + i, 'Seconds on each slide', 'number', () => String(+speed.get() / 1000), v => { v = number(v, 2, 60); if (v === null) return false; speed.set(String(Math.round(v * 1000))); }, { min: 2, max: 60, step: .5 });
            toggle('arrows' + i, 'Show arrows', '[data-ais-prev],[data-ais-next]', el);
            toggle('dots' + i, 'Show dots', '[data-ais-dots]', el);
        });

        // v15.25.0: the newest posts by themselves; each card takes one post. More cards show more posts.
        each('[data-ais-section="blog-grid"],[data-ais-section="blog-featured"],[data-ais-section="blog-rows"]').forEach((el, i) => {
            const live = attr(el, 'data-posts');
            add('posts' + i, 'Show my newest posts by itself', 'toggle', () => (live.get() === 'live' ? '1' : ''), v => { if (v) live.set('live'); else el.removeAttribute('data-posts'); }, { hint: live.get() === 'live' ? 'Write posts under Blog in the menu. Each card shows one of them, the newest first.' : 'Off: the cards show what you write here.' });
        });

        each('[data-ais-countdown]').forEach((el, i) => {
            const a = attr(el, 'data-ais-countdown');
            add('date' + i, 'Ends on', 'date', () => {
                const d = new Date(a.get());
                return isNaN(d) ? '' : new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
            }, v => { const d = new Date(v); if (!v || isNaN(d)) return false; a.set(d.toISOString().replace(/\.\d+Z$/, 'Z')); clock(el); },
            { hint: new Date(a.get()) < new Date() ? 'This date has passed. Visitors now see the message below.' : 'Your own time. Visitors in other countries see the same moment.' });
            const end = el.querySelector('[data-cd-end]');
            if (end) add('end' + i, 'Message when time is up', 'text', () => words(end), v => { end.textContent = v; });
        });

        each('[data-ais-count]').forEach((el, i) => {
            const name = brief(words(el.nextElementSibling) || 'Number ' + (i + 1));
            add('count' + i, name, 'number', () => el.getAttribute('data-ais-count'), v => { v = number(v, 0, 1e12); if (v === null) return false; el.setAttribute('data-ais-count', String(v)); countText(el); }, { min: 0, step: 'any', head: name });
            add('before' + i, 'Before the number', 'text', () => el.getAttribute('data-ais-prefix') || '', v => { attr(el, 'data-ais-prefix').set(v); countText(el); }, { half: 1, hint0: 'for example $' });
            add('after' + i, 'After the number', 'text', () => el.getAttribute('data-ais-suffix') || '', v => { attr(el, 'data-ais-suffix').set(v); countText(el); }, { half: 1, hint0: 'for example +' });
        });

        each('[data-ais-ring]').forEach((el, i) => {
            const host = el.parentElement, h = host && host.querySelector('h3,h4');
            add('ring' + i, brief(words(h) || 'Ring ' + (i + 1)), 'number', () => el.getAttribute('data-ais-ring'), v => {
                v = number(v, 0, 100); if (v === null) return false;
                el.setAttribute('data-ais-ring', String(v)); el.style.setProperty('--pf', String(v));
                const b = el.querySelector('b'); if (b) b.textContent = /\d/.test(b.textContent) ? b.textContent.replace(/\d+(\.\d+)?/, String(v)) : v + '%';
            }, { min: 0, max: 100, step: 1, unit: '%' });
        });

        each('[data-ais-calc]').forEach((el, i) => {
            const num = (k, label, name, lo, hi, more) => add(k + i, label, 'number', () => el.getAttribute(name) || '0', v => { v = number(v, lo, hi); if (v === null) return false; el.setAttribute(name, String(v)); estimate(el); }, Object.assign({ min: lo, step: 'any' }, more));
            add('cur' + i, 'Currency', 'text', () => el.getAttribute('data-cur') || '', v => { el.setAttribute('data-cur', v); estimate(el); }, { hint0: 'for example $ or Rs.' });
            num('base', 'Starting price', 'data-base', 0, 1e12);
            num('spread', 'Show a range of plus or minus', 'data-spread', 0, 90, { max: 90, unit: '%', hint: '0 shows one price.' });
            num('round', 'Round to the nearest', 'data-round', 1, 1e9);
            all('.ais-es__row', el).forEach((row, j) => {
                const inp = row.querySelector('input[type=range]'), lab = row.querySelector('.ais-es__l');
                if (!inp) return;
                const name = brief(words(lab) || 'Slider ' + (j + 1));
                const f = (k, label, a, check) => add('row' + i + '-' + j + k, label, 'number', () => inp.getAttribute(a) || '0', v => {
                    v = parseFloat(v); if (isNaN(v)) return false;
                    inp.setAttribute(a, String(v));
                    const lo = +inp.getAttribute('min'), hi = +inp.getAttribute('max');
                    if (check && hi <= lo) { if (a === 'max') inp.setAttribute('max', String(lo + 1)); else inp.setAttribute('min', String(hi - 1)); }
                    const now = Math.min(+inp.getAttribute('max'), Math.max(+inp.getAttribute('min'), +inp.getAttribute('value')));
                    inp.setAttribute('value', String(now)); inp.value = now;
                    estimate(el);
                }, { half: 1, step: 'any', head: k === 'per' ? name : '' });
                f('per', 'Price for each', 'data-per'); f('val', 'Starts at', 'value'); f('min', 'Lowest', 'min', 1); f('max', 'Highest', 'max', 1);
            });
        });

        each('[data-ais-compare]').forEach((el, i) => {
            const inp = el.querySelector('input[type=range]');
            if (inp) add('split' + i, 'Line starts at', 'range', () => inp.getAttribute('value') || '50', v => { v = number(v, 0, 100); if (v === null) return false; inp.setAttribute('value', String(v)); inp.value = v; el.style.setProperty('--ais-c', v + '%'); }, { min: 0, max: 100, step: 1, unit: '%', hint: 'How much of the "after" picture shows first.' });
        });

        const chips = all('[data-ais-chip]', root).filter(c => c.getAttribute('data-ais-chip') !== 'all');
        if (chips.length) {
            chips.forEach((c, i) => add('chip' + i, i ? '' : 'Group names', 'text', () => words(c), v => { if (!v.trim()) return false; c.textContent = v.trim(); }, { drop: chips.length > 1 ? 'chip-drop:' + i : '' }));
            S.push({ k: 'chip-add', t: 'button', label: '+ Add a group', get: () => '', set: () => {
                let n = 1; while (all('[data-ais-chip="group-' + n + '"]', root).length) n++;
                const last = chips[chips.length - 1], c = K.stripEditor(last.cloneNode(true));
                c.setAttribute('data-ais-chip', 'group-' + n); c.setAttribute('aria-pressed', 'false'); c.classList.remove('is-on'); c.textContent = 'New group';
                last.after(c); K.adoptNewMarkup(c);
            } });
            chips.forEach((c, i) => S.push({ k: 'chip-drop:' + i, t: 'hidden', get: () => '', set: () => {
                const key = c.getAttribute('data-ais-chip');
                all('[data-ais-cat]', root).forEach(n => n.setAttribute('data-ais-cat', tokens(n.getAttribute('data-ais-cat')).filter(x => x !== key).join(' ')));
                c.remove();
            } }));
            all('[data-ais-cat]', root).forEach((card, i) => add('cat' + i, brief(words(card.querySelector('h3,h4,strong')) || 'Card ' + (i + 1)), 'checks',
                () => tokens(card.getAttribute('data-ais-cat')).join(' '),
                v => { const ok = chips.map(c => c.getAttribute('data-ais-chip')); card.setAttribute('data-ais-cat', tokens(v).filter(x => ok.indexOf(x) !== -1).join(' ')); },
                { opts: chips.map(c => [c.getAttribute('data-ais-chip'), words(c)]), head: i ? '' : 'Which groups each card is in' }));
        }

        each('iframe[data-ais-map]').forEach((el, i) => add('map' + i, 'Address on the map', 'text', () => el.getAttribute('data-ais-map') || '', v => {
            v = v.trim().slice(0, 200); if (v.length < 3) return false;
            el.setAttribute('data-ais-map', v); el.setAttribute('src', 'https://www.google.com/maps?q=' + encodeURIComponent(v) + '&output=embed');
            const go = root.querySelector('a[data-ais-route]'); if (go) go.setAttribute('href', 'https://www.google.com/maps/dir/?api=1&destination=' + encodeURIComponent(v));
        }, { hint: 'Street, number and city, or the name of your shop on Google.' }));

        each('.ais-pp__p').forEach((el, i) => {
            const name = brief(words(el.querySelector('b')) || 'Point ' + (i + 1));
            [['left', 'From the left'], ['top', 'From the top']].forEach(([k, label], j) => add(k + i, label, 'range', () => String(parseFloat(el.style[k]) || 0), v => { v = number(v, 0, 100); if (v === null) return false; el.style[k] = v + '%'; }, { min: 2, max: 98, step: 1, unit: '%', half: 1, head: j ? '' : name }));
        });

        each('[data-ais-video],a[data-ais-lite]').forEach((el, i) => {
            if (el.tagName !== 'A') return;
            const ok = v => /^https?:\/\/((www\.|m\.)?youtube\.com\/(watch|embed|shorts)|youtu\.be\/|((www|player)\.)?vimeo\.com\/)/i.test(v) || /\.(mp4|webm)(\?|$)/i.test(v);
            add('video' + i, 'Video link', 'text', () => { const h = el.getAttribute('href') || ''; return h === '#' ? '' : h; }, v => {
                v = v.trim();
                if (v && !/^(https?:\/\/|\/)/i.test(v)) return false;
                el.setAttribute('href', v || '#');
            }, { hint0: 'https://www.youtube.com/watch?v=…', hint: (el.getAttribute('href') || '#') !== '#' && !ok(el.getAttribute('href')) ? 'Use a YouTube or Vimeo link, or a video file from your Media Library.' : 'YouTube, Vimeo, or a video file from your Media Library.' });
        });

        each('[data-ais-rotate]').forEach((el, i) => add('rot' + i, 'Seconds for each message', 'number', () => String((parseInt(el.getAttribute('data-ais-rotate'), 10) || 4500) / 1000), v => { v = number(v, 2, 60); if (v === null) return false; el.setAttribute('data-ais-rotate', String(Math.round(v * 1000))); }, { min: 2, max: 60, step: .5 }));
        each('[data-ais-marquee]').forEach((el, i) => add('marq' + i, 'Seconds for one full round', 'range', () => String(parseFloat(el.style.getPropertyValue('--ais-speed')) || 34), v => { v = number(v, 5, 120); if (v === null) return false; el.style.setProperty('--ais-speed', v + 's'); }, { min: 5, max: 120, step: 1, unit: 's', hint: 'Higher is slower.' }));
        each('[data-ais-fxloop]').forEach((el, i) => {
            if (!i) add('loop', 'Seconds for each card to pass', 'range', () => String((+el.getAttribute('data-ais-secs')) || 9), v => { v = number(v, 3, 30); if (v === null) return false; each('[data-ais-fxloop]').forEach(r => r.setAttribute('data-ais-secs', String(v))); }, { min: 3, max: 30, step: 1, unit: 's', hint: 'Higher is slower.' });
            add('dir' + i, 'Row ' + (i + 1) + ' moves', 'select', () => el.getAttribute('data-ais-fxloop') || 'left', v => { el.setAttribute('data-ais-fxloop', v === 'right' ? 'right' : 'left'); }, { opts: [['left', 'To the left'], ['right', 'To the right']] });
        });
        each('[data-ais-words]').forEach((el, i) => add('words' + i, 'Changing words, one on each line', 'area', () => (el.getAttribute('data-ais-words') || '').split('|').join('\n'), v => {
            const list = v.split('\n').map(x => x.replace(/\|/g, ' ').trim()).filter(Boolean);
            if (!list.length) return false;
            el.setAttribute('data-ais-words', list.join('|')); el.textContent = list[0];
        }));
        each('[data-m]').forEach((el, i) => {
            const card = el.closest('article,li,[class*="__card"]'), name = brief(words(card && card.querySelector('h3,h4')) || 'Plan ' + (i + 1));
            add('mo' + i, 'Monthly price', 'text', () => el.getAttribute('data-m') || '', v => { if (!v.trim()) return false; el.setAttribute('data-m', v.trim()); el.textContent = v.trim(); }, { half: 1, head: name });
            add('yr' + i, 'With yearly', 'text', () => el.getAttribute('data-y') || '', v => { if (!v.trim()) return false; el.setAttribute('data-y', v.trim()); }, { half: 1 });
        });
        if (root.getAttribute('data-ais-section') === 'floating-contact') {
            const wa = root.querySelector('a[href*="wa.me"]'), tel = root.querySelector('a[href^="tel:"]');
            if (wa) add('wa', 'WhatsApp number', 'text', () => (wa.getAttribute('href').split('wa.me/')[1] || '').split('?')[0], v => { wa.setAttribute('href', 'https://wa.me/' + v.replace(/\D/g, '')); }, { hint0: '92 300 1234567', hint: 'With the country code, without + or 0 in front.' });
            if (tel) add('tel', 'Phone number', 'text', () => tel.getAttribute('href').slice(4), v => { tel.setAttribute('href', 'tel:' + v.replace(/[^\d+]/g, '')); }, { hint0: '+92 300 1234567' });
        }
        if (/^divider-/.test(root.getAttribute('data-ais-section') || '')) [['--dv-top', 'Color above', '#ffffff'], ['--dv-bot', 'Color below', '#0f172a']].forEach((x, i) => add('dv' + i, x[1], 'colour', () => hex(resolve(root, root.style.getPropertyValue(x[0]) || x[2])), v => { if (!COLOUR.test(v)) return false; root.style.setProperty(x[0], v); }));
        return S;
    }

    const first = root => { try { return JSON.parse(root.getAttribute('data-ais-set0') || '{}'); } catch (e) { return {}; } };
    function keepFirst(root, was) {
        if (Object.keys(was).length) root.setAttribute('data-ais-set0', JSON.stringify(was)); else root.removeAttribute('data-ais-set0');
    }

    /** Remembers the first value, so a setting can go back to it. */
    function setSetting(root, key, value) {
        const s = settingsOf(root).find(x => x.k === key);
        if (!s) return false;
        const old = s.get(), was = first(root);
        const before = {}; settingsOf(root).forEach(x => { if (x.t !== 'button' && x.t !== 'hidden') before[x.k] = x.get(); });
        if (s.set(String(value)) === false) return false;
        // A new limit can move its neighbours: they can go back too.
        if (!/^chip-/.test(key)) settingsOf(root).forEach(x => { if (x.k !== key && x.k in before && !(x.k in was) && x.get() !== before[x.k]) was[x.k] = before[x.k]; });
        if (/^chip-/.test(key)) { Object.keys(was).forEach(k => { if (/^(chip|cat)/.test(k)) delete was[k]; }); }
        else {
            if (!(key in was)) was[key] = old;
            const now = settingsOf(root).find(x => x.k === key);
            if (now && now.get() === was[key]) delete was[key];
        }
        keepFirst(root, was);
        return true;
    }
    function resetSetting(root, key) {
        const was = first(root), s = settingsOf(root).find(x => x.k === key);
        if (s && key in was) s.set(was[key]);
        delete was[key];
        keepFirst(root, was);
    }
    function resetSettings(root) {
        // Some settings appear only after another one is on.
        for (let i = 0; i < 2; i++) Object.keys(first(root)).forEach(k => { const s = settingsOf(root).find(x => x.k === k); if (s) s.set(first(root)[k]); });
        root.removeAttribute('data-ais-set0');
    }

    function describeSettings(root) {
        const was = first(root);
        return settingsOf(root).filter(s => s.t !== 'hidden').map(s => {
            const o = Object.assign({}, s, { v: s.get(), changed: s.k in was });
            delete o.get; delete o.set;
            return o;
        });
    }

    // ------------------------------------------------------------------
    // Change design: read the content of one section, write it in another
    // ------------------------------------------------------------------
    const KINDS = [
        ['hero-center', 'hero-split', 'hero-minimal', 'hero-video', 'hero-full', 'hero-lamp', 'hero-grid', 'aurora-hero', 'hero-app'],
        ['nav-simple', 'nav-dark', 'nav-floating'],
        ['announcement-bar', 'announcement-rotate'],
        ['features', 'services', 'cards-image', 'spotlight-cards', 'tilt-cards', 'focus-cards', 'flip-cards', 'cards-slider', 'reveal-rows', 'accordion-slider', 'bento-features', 'coverflow'],
        ['process', 'timeline', 'beam-timeline', 'card-stack', 'scroll-story'],
        ['testimonials', 'testimonial-carousel', 'testimonial-stack', 'reviews-wall', 'moving-cards'],
        ['pricing', 'pricing-toggle'],
        ['gallery', 'gallery-lightbox', 'masonry', 'hscroll-gallery', 'drift-columns'],
        ['stats', 'counters'],
        ['logos', 'client-grid'],
        ['tabs', 'tabs-slide', 'tabs-showcase'],
        ['split-about', 'split-reverse', 'checklist'],
        ['blog-grid', 'blog-featured'],
        ['video-modal', 'video-lite'],
        ['divider-wave', 'divider-curve', 'divider-slant']
    ];
    // Can be changed into the kind beside it, but holds too little to change back into.
    const ONE_WAY = { 'testimonial-slider': 'testimonials', 'hero-scene': 'hero-center', 'filter-grid': 'features' };
    const LONE = { 'announcement-bar': '.ais-s-ann>p', 'testimonial-slider': '.ais-s-tspot__inner', 'filter-grid': '.ais-fg__card' };

    function sameKind(id) {
        const g = KINDS.find(k => k.indexOf(ONE_WAY[id] || id) !== -1);
        return g ? g.filter(x => x !== id) : [];
    }

    const LETTERS = /[\p{L}\p{N}]/u;
    const KEEP_TAG = /^(BR|STRONG|EM|B|I|U|S|SMALL|SUP|SUB|MARK|A|CODE)$/;
    /** Inline text without the old design's classes. */
    function cleanText(el) {
        const box = document.createElement('div');
        (function copy(from, to) {
            from.childNodes.forEach(n => {
                if (n.nodeType === 3) { to.appendChild(document.createTextNode(n.nodeValue)); return; }
                if (n.nodeType !== 1 || /^svg$/i.test(n.tagName) || SKIP.test(n.tagName)) return;
                const style = n.getAttribute('style');
                if (KEEP_TAG.test(n.tagName) || (n.tagName === 'SPAN' && style && !/--/.test(style))) {
                    const c = document.createElement(n.tagName);
                    if (style) c.setAttribute('style', style);
                    if (n.tagName === 'A') ['href', 'target', 'rel'].forEach(a => { if (n.hasAttribute(a)) c.setAttribute(a, n.getAttribute(a)); });
                    copy(n, c); to.appendChild(c);
                } else copy(n, to);
            });
        })(el, box);
        return box.innerHTML.replace(/\s+/g, ' ').trim();
    }
    /** Where the words really sit: h3 > button, h3 > a. */
    function inner(el) {
        while (el.children.length === 1 && !Array.from(el.childNodes).some(n => n.nodeType === 3 && n.nodeValue.trim()) && !/^(svg|img|br)$/i.test(el.children[0].tagName)) el = el.children[0];
        return el;
    }
    function putText(el, html) {
        const spot = inner(el);
        const icons = Array.from(spot.children).filter(c => /^svg$/i.test(c.tagName) || (c.querySelector && c.querySelector(':scope>svg') && !words(c)) || (!words(c) && !/^BR$/.test(c.tagName) && !c.children.length));
        const lead = icons.filter(i => { for (let p = i.previousSibling; p; p = p.previousSibling) if (words2(p)) return false; return true; });
        const rest = icons.filter(i => lead.indexOf(i) === -1);
        const box = document.createElement('div');
        box.innerHTML = spot.tagName === 'A' || spot.tagName === 'BUTTON' ? html.replace(/<\/?a\b[^>]*>/gi, '') : html;
        spot.textContent = '';
        lead.forEach(i => spot.appendChild(i));
        while (box.firstChild) spot.appendChild(box.firstChild);
        if (rest.length) { spot.appendChild(document.createTextNode(' ')); rest.forEach(i => spot.appendChild(i)); }
        if (spot.hasAttribute('data-ais-words')) spot.setAttribute('data-ais-words', words(spot));
    }
    const words2 = n => (n.textContent || '').trim();
    function dropNode(el, root) {
        let p = el.parentElement;
        el.remove();
        while (p && p !== root && !p.children.length && !words2(p)) { const q = p.parentElement; p.remove(); p = q; }
    }

    const SLOTS = K.slots.map(s => s.sel).join(',');
    const OWN_THING = '[class*="ais-el-"],iframe,video,form,object,embed';

    /** The parts of a section, or of one item in it, by the job they do. */
    function roles(scope, o) {
        const R = { title: null, pre: [], texts: [], links: [], pics: [], lists: [], slots: [], price: null, icon: null, wrap: null, things: [], small: [] };
        const text = el => {
            // Ratings and small floating notes belong to one opening section only.
            if (o.hero && (R.title && el.tagName !== 'P' || el.closest('[class*="trust"],[class*="stars"],[class*="float"]'))) { R.small.push(el); return; }
            (R.title || o.flat ? R.texts : R.pre).push(el);
        };
        const isText = el => Array.from(el.childNodes).some(n => n.nodeType === 3 && n.nodeValue.trim());
        (function walk(el, top) {
            const tag = el.tagName;
            if (!top) {
                if (SKIP.test(tag) || el.classList.contains('ai-editor-ui') || el.classList.contains('screen-reader-text') || (o.skip && o.skip(el))) return;
                if (el.matches(OWN_THING)) { R.things.push(el); return; }
                // The monthly / yearly switch and menu buttons belong to one design.
                if (el.querySelector(':scope>[data-ais-switch]') || tag === 'SUMMARY' && el.closest('header')) return;
            }
            if (el.matches(SLOTS)) { R.slots.push(el); return; }
            if (/^svg$/i.test(tag)) { if (!R.icon && K.isIconSvg(el) && !el.closest('a,button,li,[class*="stars"]')) R.icon = el; return; }
            if (tag === 'IMG') { R.pics.push(el); return; }
            if (el.getAttribute('aria-hidden') === 'true' && !el.querySelector('img')) return;
            if (/^(INPUT|SELECT|TEXTAREA|LABEL)$/.test(tag)) return;
            if (/(^|\s)[\w-]*__price(\s|$)/.test(el.className) && /\d/.test(el.textContent)) { R.price = el; return; }
            if (el.hasAttribute('data-ais-per')) return;
            if ((tag === 'A' || tag === 'BUTTON') && !top) {
                if (el.querySelector('img,h1,h2,h3,h4')) R.wrap = R.wrap || el;
                else { if (LETTERS.test(el.textContent)) R.links.push(el); return; }
            }
            if (/^(UL|OL)$/.test(tag) && !el.querySelector('img,h3,h4')) { if (el.children.length) R.lists.push(el); return; }
            if (/^H[1-6]$/.test(tag)) { if (words(el)) { if (!R.title) R.title = el; else text(el); } return; }
            if (o.item && !R.title && /^(STRONG|B|SUMMARY)$/.test(tag) && words(el)) { R.title = el; return; }
            if (isText(el)) {
                const bold = o.item && !R.title && !/^(P|BLOCKQUOTE|LI)$/.test(tag) && el.querySelector(':scope>strong,:scope>b');
                R.pics.push(...el.querySelectorAll('img'));
                if (bold) {
                    // "<strong>Name</strong> Their town" in one line.
                    const rest = Array.from(el.childNodes).find(n => n.nodeType === 3 && n.nodeValue.trim());
                    if (o.skip && o.skip(bold)) { R.title = rest; return; }
                    R.title = bold;
                    if (rest) R.texts.push(rest);
                    return;
                }
                if (LETTERS.test(el.textContent)) text(el);
                return;
            }
            Array.from(el.children).forEach(c => walk(c));
        })(scope, true);
        // A card with one short text and no heading: that text is its heading.
        if (o.item && !o.flat && !R.title && R.pre.length) R.title = R.pre.shift();
        return R;
    }

    const isSample = src => !src || /^data:image\/svg/i.test(src);
    function readPic(img) {
        const p = {};
        ['src', 'srcset', 'alt', 'data-attachment-id', 'width', 'height', 'title', 'data-ais-phone', 'data-ais-phone-set', 'data-ais-phone-id'].forEach(a => { if (img.hasAttribute(a)) p[a] = img.getAttribute(a); });
        if (img.style.objectPosition) p.pos = img.style.objectPosition;
        return p;
    }
    function putPic(img, p) {
        ['src', 'srcset', 'sizes', 'alt', 'data-attachment-id', 'width', 'height', 'title'].forEach(a => img.removeAttribute(a));
        ['src', 'srcset', 'alt', 'data-attachment-id', 'width', 'height', 'title', 'data-ais-phone', 'data-ais-phone-set', 'data-ais-phone-id'].forEach(a => { if (a in p) img.setAttribute(a, p[a]); });
        if (!('alt' in p)) img.setAttribute('alt', '');
        if (p.srcset) img.setAttribute('sizes', '(max-width: 767px) 100vw, ' + Math.max(40, Math.round(img.getBoundingClientRect().width) || 800) + 'px');
        if (p.pos) img.style.objectPosition = p.pos;
    }
    const readLink = a => ({ html: cleanText(a), href: a.getAttribute('href') || '', target: a.getAttribute('target') || '', rel: a.getAttribute('rel') || '' });
    function putLink(a, l) {
        putText(a, l.html);
        if (a.tagName !== 'A') return;
        a.setAttribute('href', l.href || '#');
        ['target', 'rel'].forEach(k => { if (l[k]) a.setAttribute(k, l[k]); else a.removeAttribute(k); });
    }
    function readPrice(el) {
        const amt = el.querySelector('[data-m]'), em = el.querySelector('em,small');
        const c = el.cloneNode(true); all('em,small', c).forEach(x => x.remove());
        const m = PARTS.exec(words(c)) || [0, '', words(c), ''];
        return { cur: m[1].trim(), amt: m[2] + m[3].trim(), per: em ? words(em) : '', year: amt ? amt.getAttribute('data-y') : '' };
    }
    function putPrice(el, p) {
        const cur = el.querySelector('span'), amt = el.querySelector('[data-m]'), em = el.querySelector('em');
        if (amt) { amt.textContent = p.amt; amt.setAttribute('data-m', p.amt); amt.setAttribute('data-y', p.year || p.amt); if (cur) cur.textContent = p.cur; return; }
        const per = p.per || '/month';
        el.textContent = '';
        if (cur) { cur.textContent = p.cur; el.appendChild(cur); } else if (p.cur) el.appendChild(document.createTextNode(p.cur));
        el.appendChild(document.createTextNode(p.amt));
        if (em) { em.textContent = per; el.appendChild(em); }
    }
    const readText = n => (n.nodeType === 3 ? n.nodeValue.trim().replace(/&/g, '&amp;').replace(/</g, '&lt;') : cleanText(n));
    function putAny(n, html) {
        if (n.nodeType !== 3) { putText(n, html); return; }
        const b = document.createElement('div'); b.innerHTML = html;
        n.nodeValue = ' ' + b.textContent;
    }
    function readSlot(el) {
        const img = el.querySelector(':scope>img[data-ais-slot]');
        return { kind: K.slotKind(el), pic: img ? readPic(img) : null, html: img ? '' : cleanText(el), was: el.getAttribute('data-ais-was') || '', svg: el.querySelector('svg') ? el.querySelector('svg').outerHTML : '', href: el.getAttribute('href') || '' };
    }

    function take(scope, o) {
        const R = roles(scope, o);
        const t = R.title, ta = t && t.nodeType === 1 && (t.closest('a') || t.querySelector('a'));
        return {
            title: t ? (t.nodeType === 3 ? readText(t) : cleanText(inner(t))) : '', href: (ta && scope.contains(ta) ? ta : R.wrap) ? (ta && scope.contains(ta) ? ta : R.wrap).getAttribute('href') || '' : (scope.tagName === 'A' ? scope.getAttribute('href') || '' : ''),
            pre: R.pre.map(readText), texts: R.texts.map(readText), links: R.links.map(readLink), pics: R.pics.map(readPic),
            lists: R.lists.map(l => Array.from(l.children).map(cleanText)), slots: R.slots.map(readSlot),
            price: R.price ? readPrice(R.price) : null, icon: R.icon ? R.icon.outerHTML : '', things: R.things, small: R.small.length
        };
    }

    /** Writes content into the parts of a design. What finds no place is returned. */
    function give(scope, o, c, root) {
        const R = roles(scope, o), left = { title: '', pre: [], texts: [], links: [], pics: [], lists: [], slots: [] };
        const gone = n => { if (o.keep) return; if (n.nodeType === 3) n.nodeValue = ''; else if (n !== scope) dropNode(n, scope === root ? root : scope); };
        let title = c.title;
        const pre = c.pre.slice(), texts = c.texts.slice();
        if (!title && R.title && !o.keepEmpty) { if (o.item && texts.length && !R.texts.length) title = texts.shift(); }
        if (R.title) {
            if (title) {
                putAny(R.title, title);
                const a = R.title.nodeType === 1 && (R.title.closest('a') || R.title.querySelector('a'));
                if (a && scope.contains(a) && c.href) a.setAttribute('href', c.href);
            } else gone(R.title);
        } else if (title) left.title = title;
        if (R.wrap && R.wrap.tagName === 'A' && c.href) R.wrap.setAttribute('href', c.href);
        if (scope.tagName === 'A' && c.href) scope.setAttribute('href', c.href);

        R.pre.forEach((n, i) => { if (pre[i]) putAny(n, pre[i]); else gone(n); });
        left.pre = pre.slice(R.pre.length);
        // More paragraphs than the design shows: repeat its last one.
        const last = R.texts.length ? R.texts[R.texts.length - 1] : null;
        R.texts.forEach((n, i) => { if (texts[i]) putAny(n, texts[i]); });
        if (texts.length > R.texts.length) {
            const more = texts.slice(R.texts.length);
            if (last && last.nodeType === 1 && last.tagName === 'P' && !o.item) { let at = last; more.forEach(h => { const p = K.stripEditor(last.cloneNode(true)); putText(p, h); at.after(p); at = p; }); }
            else left.texts = left.texts.concat(more);
        }
        R.texts.slice(texts.length).forEach(gone);

        R.links.forEach((a, i) => { if (c.links[i]) putLink(a, c.links[i]); else gone(a); });
        left.links = c.links.slice(R.links.length);
        const real = c.pics.filter(p => !isSample(p.src)), pics = real.concat(c.pics.filter(p => isSample(p.src)));
        R.pics.forEach((img, i) => { if (real[i]) putPic(img, real[i]); });
        left.pics = pics.slice(R.pics.length).filter(p => !isSample(p.src));

        R.lists.forEach((ul, i) => {
            const li = c.lists[i];
            if (!li || !li.length) { gone(ul); return; }
            const model = ul.children[0].cloneNode(true);
            while (ul.children.length > li.length) ul.lastElementChild.remove();
            while (ul.children.length < li.length) ul.appendChild(K.stripEditor(model.cloneNode(true)));
            li.forEach((h, j) => putText(ul.children[j], h));
        });
        left.lists = c.lists.slice(R.lists.length);
        if (R.price) { if (c.price) putPrice(R.price, c.price); } else if (c.price) left.price = c.price;
        if (R.price && c.price && c.price.year && !R.price.querySelector('[data-m]')) left.year = c.price.year;

        // Logos, faces and icons.
        const used = [];
        R.slots.forEach(el => {
            const kind = K.slotKind(el), i = c.slots.findIndex((s, j) => s.kind === kind && used.indexOf(j) === -1);
            const s = c.slots[i];
            if (!s) {
                if (kind === 'icon' && c.icon) swapSvg(el.querySelector('svg'), c.icon);
                return;
            }
            used.push(i);
            if (kind === 'logo' && s.html) putText(el, s.html);
            else if (kind === 'face' && s.html && LETTERS.test(s.html)) el.textContent = words({ textContent: s.html });
            else if (kind === 'icon' && s.svg) swapSvg(el.querySelector('svg'), s.svg);
            if (s.href && el.tagName === 'A') el.setAttribute('href', s.href);
            if (s.pic) { const img = K.fillSlot(el, { url: s.pic.src }); putPic(img, s.pic); img.removeAttribute('width'); img.removeAttribute('height'); }
        });
        c.slots.forEach((s, j) => { if (used.indexOf(j) === -1) { if (s.kind === 'icon' && R.icon && s.svg) swapSvg(R.icon, s.svg); else if (s.pic) left.slots.push(s); } });
        if (R.icon && c.icon) swapSvg(R.icon, c.icon);
        // A face or logo picture may still fit a normal picture, and the other way round.
        left.slots = left.slots.filter(s => { const img = R.pics.slice(real.length)[0]; if (img && isSample(img.getAttribute('src'))) { putPic(img, s.pic); return false; } return true; });
        if (left.pics.length) R.slots.forEach(el => { if (K.slotKind(el) === 'face' && left.pics.length && !el.querySelector('img')) { const p = left.pics.shift(); putPic(K.fillSlot(el, { url: p.src }), p); } });
        return left;
    }
    function swapSvg(old, svg) {
        if (!old) return;
        const b = document.createElement('div'); b.innerHTML = svg;
        const n = b.firstElementChild; if (!n) return;
        ['width', 'height', 'class', 'style'].forEach(a => { if (old.hasAttribute(a)) n.setAttribute(a, old.getAttribute(a)); else n.removeAttribute(a); });
        n.removeAttribute('data-ais-id');
        old.replaceWith(n);
    }
    function amount(l) {
        if (!l) return 0;
        return ['pre', 'texts', 'links', 'pics', 'lists', 'slots'].reduce((n, k) => n + (l[k] || []).length, 0) + (l.price ? 1 : 0) + (l.title ? 1 : 0) + (l.label ? 1 : 0) + (l.year ? 1 : 0);
    }
    function join(c, l) {
        if (!l) return c;
        ['pre', 'texts', 'links', 'pics', 'lists', 'slots'].forEach(k => { c[k] = c[k].concat(l[k] || []); });
        if (!c.title && l.title) c.title = l.title;
        if (!c.price && l.price) c.price = l.price;
        if (c.price && l.year && !c.price.year) c.price.year = l.year;
        if (!c.label && l.label) c.label = l.label;
        return c;
    }

    // What did not fit in a design comes back when the design changes again.
    const spare = {};
    const HERO = /^(hero-|aurora-hero)/;

    function itemSetup(root) {
        const id = root.getAttribute('data-ais-section');
        const rule = K.itemRule(root) || (LONE[id] ? { sel: LONE[id], word: 'Item', o: { max: id === 'filter-grid' ? 60 : 1 } } : null);
        return HERO.test(id) ? null : rule;
    }
    function extrasOf(root) {
        // Small lists inside a hero belong to that one design.
        const rule = K.itemRule(root);
        return rule ? K.sectionItems(root, rule) : [];
    }
    function readSection(root, bank) {
        const rule = itemSetup(root), items = rule ? K.sectionItems(root, rule) : [], hero = HERO.test(root.getAttribute('data-ais-section')) ? extrasOf(root) : [];
        const reviews = K.itemRule(root) ? K.itemRule(root).word === 'Review' : root.getAttribute('data-ais-section') === 'testimonial-slider';
        const partners = items.map((it, i) => (rule.o.pair ? K.partnersOf(root, rule, i) : []));
        const flat = [].concat(...partners);
        const skip = el => items.indexOf(el) !== -1 || hero.indexOf(el) !== -1 || flat.indexOf(el) !== -1;
        const c = {
            reviews: reviews,
            out: take(root, { skip: skip, hero: HERO.test(root.getAttribute('data-ais-section')) }),
            items: items.map((it, i) => {
                const x = take(it, { item: 1, flat: reviews, skip: el => (rule.o.num && el.matches(rule.o.num.replace(':scope>', '')) && /\d/.test(el.textContent)) });
                x.label = partners[i][0] ? cleanText(partners[i][0]) : '';
                return x;
            }),
            hero: hero.map(h => take(h, { item: 1 }))
        };
        if (bank) {
            join(c.out, bank.out);
            items.forEach((it, i) => join(c.items[i], bank.items[it.getAttribute('data-ais-id')]));
            c.items = c.items.concat(bank.items.rest || []);
            if (bank.hero) c.hero = c.hero.concat(bank.hero);
        }
        if (!c.out.title && c.hero.length) join(c.out, c.hero.shift());
        return c;
    }

    function writeSection(root, c, again) {
        const rule = itemSetup(root), left = { out: null, items: {}, hero: null };
        const id = root.getAttribute('data-ais-section');
        if (HERO.test(id)) {
            // Sample facts and faces must not end up on a real page as claims.
            if (id !== 'hero-app' && !again) extrasOf(root).forEach(e => dropNode(e, root));
            if (!again) {
                all('[class*="stars"],[class*="rating"]>svg', root).forEach(n => dropNode(n, root));
                roles(root, { hero: 1 }).small.forEach(n => {
                    if (!root.contains(n)) return;
                    let box = n;
                    while (box.parentElement !== root && !box.parentElement.querySelector('img,a,button,h1,h2,p,input')) box = box.parentElement;
                    dropNode(box, root);
                });
            }
            if (c.hero.length && !again) left.hero = c.hero;
        }
        if (rule && c.items.length) {
            let items = K.sectionItems(root, rule), guard = 0;
            const groups = () => { const m = new Map(); K.sectionItems(root, rule).forEach(i => m.set(i.parentNode, (m.get(i.parentNode) || []).concat(i))); return Array.from(m.values()); };
            while (items.length < Math.min(c.items.length, rule.o.max || 60) && guard++ < 80) {
                const g = groups().sort((a, b) => a.length - b.length)[0];
                if (!K.copyItem(root, rule, g[g.length - 1])) break;
                items = K.sectionItems(root, rule);
            }
            while (items.length > c.items.length && items.length > 1 && guard++ < 160) {
                const g = groups().sort((a, b) => b.length - a.length)[0];
                if (!K.removeItem(root, rule, g[g.length - 1])) break;
                items = K.sectionItems(root, rule);
            }
            items.forEach((it, i) => {
                const x = c.items[i]; if (!x) return;
                const pair = rule.o.pair ? K.partnersOf(root, rule, i)[0] : null;
                if (pair) putText(pair, x.label || x.title.replace(/<[^>]+>/g, '') || rule.word + ' ' + (i + 1));
                const l = give(it, { item: 1, flat: c.reviews, skip: el => (rule.o.num && el.matches(rule.o.num.replace(':scope>', '')) && /\d/.test(el.textContent)) }, x, root);
                if (!pair && x.label && x.label !== x.title) l.label = x.label;
                if (l.pics.length && rule.o.pic !== 0) K.addPicture(it, { url: l.pics[0].src, alt: l.pics[0].alt || '', id: l.pics[0]['data-attachment-id'] || 0, srcset: l.pics[0].srcset || '' }, rule), l.pics.shift();
                left.items[K.ensureAisId(it)] = l;
            });
            if (c.items.length > items.length) left.items.rest = c.items.slice(items.length);
        }
        const items = rule ? K.sectionItems(root, rule) : [], hero = HERO.test(id) ? extrasOf(root) : [];
        const flat = rule && rule.o.pair ? [].concat(...items.map((it, i) => K.partnersOf(root, rule, i))) : [];
        left.out = give(root, { skip: el => items.indexOf(el) !== -1 || hero.indexOf(el) !== -1 || flat.indexOf(el) !== -1, keep: again, hero: HERO.test(id) }, c.out, root);
        while (left.out.pics.length && !K.noPicture.test(id)) { const p = left.out.pics.shift(); K.addPicture(root, { url: p.src, alt: p.alt || '', id: p['data-attachment-id'] || 0, srcset: p.srcset || '' }, null); }
        // The user's own widgets move along, whole.
        const things = c.out.things.concat(...c.items.map(x => x.things));
        const at = partsOf(root).w[0] || root;
        things.filter(t => !t.matches('.ais-bg-video,[data-ais-bg-video]')).forEach(t => at.appendChild(t));
        if (rule) K.settleItems(root, rule);
        return left;
    }

    const LAYERS = ':scope>.ais-bg-video,:scope>[data-ais-bg-video],:scope>.ais-bg-video-overlay,:scope>.ais-shape-divider,:scope>.ais-section-bg';

    function changeDesign(root, data) {
        const from = root.getAttribute('data-ais-section');
        if (sameKind(from).indexOf(data.section) === -1) return null;
        const t = document.createElement('template');
        t.innerHTML = String(data.html || '').trim();
        const key = K.ensureAisId(root), bank = spare[key], old = bank && bank.old || {};
        // Back to an opening section used before: its small extras are still there.
        const again = HERO.test(data.section) && !!old[data.section];
        const next = again ? old[data.section].cloneNode(true) : t.content.firstElementChild;
        if (!next) return null;
        if (HERO.test(from)) { old[from] = K.stripEditor(root.cloneNode(true)); clearLook(old[from]); }
        const c = readSection(root, bank);
        K.appendSectionCss(data.section, data.css);

        ['id', 'data-ais-id', 'data-ais-uid', 'data-ais-label', 'data-ais-look', 'data-ais-part', 'data-ais-hidden'].forEach(a => { if (root.hasAttribute(a)) next.setAttribute(a, root.getAttribute(a)); });
        root.classList.forEach(x => { if (!/^(ais?|is)-/.test(x)) next.classList.add(x); });
        Array.from(root.style).forEach(p => { if (/^--(l-|ais-accent|dv-)/.test(p)) next.style.setProperty(p, root.style.getPropertyValue(p)); });
        const bg = root.style.getPropertyValue('background-image');
        if (/url\(/.test(bg)) ['background-image', 'background-size', 'background-position', 'background-repeat'].forEach(p => next.style.setProperty(p, root.style.getPropertyValue(p), root.style.getPropertyPriority(p)));
        const layers = all(LAYERS, root);

        root.replaceWith(next);
        K.freshIds(next);
        layers.reverse().forEach(l => next.prepend(l));
        const left = writeSection(next, c, again);
        left.old = old;
        ['data-ais-autoplay'].forEach(a => { if (next.hasAttribute(a) && root.hasAttribute(a)) next.setAttribute(a, root.getAttribute(a)); });
        K.adoptNewMarkup(next);
        syncNumbers(next);
        if (next.hasAttribute('data-ais-look')) { const P = partsOf(next); colours(next, P); mark(next, P); }
        spare[key] = left;
        const n = amount(left.out) + Object.values(left.items).reduce((s, l) => s + (Array.isArray(l) ? l.length : amount(l)), 0) + (left.hero ? left.hero.length : 0) + c.out.small;
        post({ type: 'ai-editor-design-changed', left: n });
        return next;
    }

    // ------------------------------------------------------------------
    // Reset of single elements
    // ------------------------------------------------------------------
    function changedStyles(el) {
        const id = el && el.getAttribute('data-ais-id'), out = {};
        if (!id) return out;
        ['desktop', 'tablet', 'mobile'].forEach(d => ['', 'hover'].forEach(s => {
            const v = Object.keys(K.managed(id, d, s)).filter(p => p !== 'box-sizing');
            if (v.length) out[d + (s ? ':hover' : '')] = v;
        }));
        return out;
    }
    function resetStyles(el, props, device, state) {
        const id = el.getAttribute('data-ais-id');
        if (!id) return;
        const one = (d, s, list) => (list || Object.keys(K.managed(id, d, s))).forEach(p => K.setManaged(id, d, p, '', s));
        if (props) {
            const now = Object.keys(K.managed(id, device, state));
            one(device, state, now.filter(p => props.some(x => p === x || p.indexOf(x + '-') === 0)));
        } else ['desktop', 'tablet', 'mobile'].forEach(d => { one(d, ''); one(d, 'hover'); });
    }

    // ------------------------------------------------------------------
    // Operations from the side panel
    // ------------------------------------------------------------------
    K.ops = {
        look: (root, d) => { K.historyBurst(); if (!setLook(root, d.key, d.value, d.device)) K.say(false, 'That value cannot be used here.'); return root; },
        setting: (root, d) => {
            K.historyBurst();
            if (!setSetting(root, d.key, d.value)) K.say(false, 'That value cannot be used here.');
            return root;
        },
        'setting-reset': (root, d) => { K.history(); resetSetting(root, d.key); return root; },
        'section-reset': root => {
            K.history();
            clearLook(root); resetSettings(root);
            [root].concat(all('[data-ais-id]', root)).forEach(n => resetStyles(n));
            return root;
        },
        'item-to': (root, d, el) => {
            const rule = K.itemRule(root);
            if (!rule || !el) return root;
            const kin = () => K.sectionItems(root, rule).filter(x => x.parentNode === el.parentNode);
            const goal = Math.max(0, Math.min(kin().length - 1, d.to));
            if (kin().indexOf(el) === goal) return null;
            K.history();
            let guard = 0;
            while (kin().indexOf(el) !== goal && guard++ < 99) if (!K.moveItem(root, rule, el, kin().indexOf(el) > goal ? 'up' : 'down')) break;
            K.settleItems(root, rule);
            return el;
        },
        design: (root, d) => { K.history(); const n = changeDesign(root, d); if (!n) K.say(false, 'That design cannot be used here.'); return n; }
    };
    K.describe = root => {
        syncNumbers(root);
        const id = root.getAttribute('data-ais-section') || '';
        const look = describeLook(root), settings = describeSettings(root);
        return {
            look: look, settings: settings, kinds: sameKind(id),
            touched: Object.values(look.changed).some(Boolean) || tokens(root.getAttribute('data-ais-look')).length > 0 || settings.some(s => s.changed) || [root].concat(all('[data-ais-id]', root)).some(n => Object.keys(changedStyles(n)).length > 0)
        };
    };
    K.changedStyles = changedStyles;
    K.resetStyles = resetStyles;
    /** New or changed items take the look of their section. */
    K.afterChange = root => { if (root && root.hasAttribute('data-ais-look')) { const P = partsOf(root); colours(root, P); mark(root, P); } };
    K.beforeSave = () => { all('[data-ais-section]', document.body).forEach(syncNumbers); };

    // ------------------------------------------------------------------
    // Dragging an item to a new place
    // ------------------------------------------------------------------
    let drag = null, line = null, grip = null;

    function itemAround(node) {
        const root = K.sectionRootOf(node), rule = K.itemRule(root);
        if (!rule || K.locked(node) || K.componentHost(root)) return null;
        const el = K.sectionItems(root, rule).find(i => i.contains(node));
        return el ? { root: root, rule: rule, el: el } : null;
    }
    const kinOf = d => K.sectionItems(d.root, d.rule).filter(x => x.parentNode === d.el.parentNode);

    function start(d) { drag = d; d.el.classList.add('ai-editor-dragging'); }
    function stop() {
        if (drag) drag.el.classList.remove('ai-editor-dragging');
        drag = null;
        if (line) line.style.display = 'none';
        K.finishDrag();
    }
    document.addEventListener('dragstart', e => {
        if (K.preview()) return;
        const on = e.target.closest && e.target.closest('[data-ais-id]');
        const d = on ? itemAround(on) : null;
        if (d && d.el === on && on.getAttribute('contenteditable') !== 'true') start(d);
    }, true);
    document.addEventListener('dragend', () => { if (drag) stop(); }, true);

    function target(e) {
        const kin = kinOf(drag);
        let best = null, d0 = Infinity;
        kin.forEach((k, i) => {
            const r = k.getBoundingClientRect();
            if (!r.width) return;
            const dx = Math.max(r.left - e.clientX, 0, e.clientX - r.right), dy = Math.max(r.top - e.clientY, 0, e.clientY - r.bottom), dist = dx * dx + dy * dy;
            if (dist < d0) { d0 = dist; best = { el: k, i: i, r: r }; }
        });
        if (!best) return null;
        // Side by side or one below the other?
        const other = kin[best.i ? best.i - 1 : 1], o = other ? other.getBoundingClientRect() : best.r;
        best.row = Math.abs(o.top - best.r.top) < best.r.height / 2 && Math.abs(o.left - best.r.left) > 4;
        const rtl = css(best.el.parentElement).direction === 'rtl';
        const half = best.row ? (e.clientX > best.r.left + best.r.width / 2) !== rtl : e.clientY > best.r.top + best.r.height / 2;
        best.after = half; best.rtl = rtl;
        const from = kin.indexOf(drag.el);
        let to = best.i + (half ? 1 : 0);
        if (to > from) to--;
        best.to = to;
        return best;
    }
    document.addEventListener('dragover', e => {
        if (!drag || !drag.root.contains(e.target)) { if (line) line.style.display = 'none'; return; }
        const t = target(e);
        e.preventDefault(); e.stopImmediatePropagation();
        K.clearDrop();
        if (!t) return;
        if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
        if (!line || !line.isConnected) {
            line = document.createElement('div');
            line.className = 'ai-editor-ui ais-item-line';
            document.body.appendChild(line);
        }
        const end = t.after !== (t.row && t.rtl);
        line.style.cssText = 'display:block;' + (t.row
            ? 'left:' + ((end ? t.r.right + 5 : t.r.left - 8) + window.scrollX) + 'px;top:' + (t.r.top + window.scrollY) + 'px;width:3px;height:' + t.r.height + 'px'
            : 'left:' + (t.r.left + window.scrollX) + 'px;top:' + ((t.after ? t.r.bottom + 4 : t.r.top - 7) + window.scrollY) + 'px;width:' + t.r.width + 'px;height:3px');
    }, true);
    document.addEventListener('drop', e => {
        if (!drag || !drag.root.contains(e.target)) return;
        const d = drag, t = target(e);
        e.preventDefault(); e.stopImmediatePropagation();
        stop();
        if (t) K.run({ op: 'item-to', root: K.ensureAisId(d.root), id: K.ensureAisId(d.el), to: t.to });
    }, true);

    /** A handle on the item, because pressing on its text or picture would drag only that part. */
    K.onSelect = el => {
        const d = el && !K.preview() ? itemAround(el) : null;
        if (!d || kinOf(d).length < 2) { if (grip) grip.style.display = 'none'; return; }
        if (!grip || !grip.isConnected) {
            grip = document.createElement('div');
            grip.className = 'ai-editor-ui ais-item-grip';
            grip.draggable = true;
            grip.addEventListener('click', e => { e.stopPropagation(); e.preventDefault(); if (grip.item) K.select(grip.item.el); });
            grip.addEventListener('dragstart', e => {
                e.stopPropagation();
                if (!grip.item) { e.preventDefault(); return; }
                try { e.dataTransfer.setData('text/plain', 'item'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setDragImage(grip.item.el, 20, 20); } catch (err) { /* the drag still works */ }
                start(grip.item);
            });
            grip.innerHTML = '<svg viewBox="0 0 16 16" width="14" height="14" aria-hidden="true"><g fill="currentColor"><circle cx="5" cy="3" r="1.5"/><circle cx="11" cy="3" r="1.5"/><circle cx="5" cy="8" r="1.5"/><circle cx="11" cy="8" r="1.5"/><circle cx="5" cy="13" r="1.5"/><circle cx="11" cy="13" r="1.5"/></g></svg><span></span>';
            document.body.appendChild(grip);
        }
        grip.item = d;
        grip.lastChild.textContent = 'Move ' + d.rule.word.toLowerCase();
        grip.title = 'Drag to change the order. Or click here, then press Alt with an arrow key.';
        const r = d.el.getBoundingClientRect();
        grip.style.display = r.width ? 'flex' : 'none';
        grip.style.left = Math.max(4, r.right + window.scrollX - grip.offsetWidth - 6) + 'px';
        grip.style.top = Math.max(4, r.bottom + window.scrollY - grip.offsetHeight - 6) + 'px';
    };
    window.addEventListener('resize', () => { if (grip && grip.style.display !== 'none') K.onSelect(K.selected()); });

    document.addEventListener('keydown', e => {
        if (!e.altKey || e.ctrlKey || e.metaKey || !/^Arrow/.test(e.key) || K.preview()) return;
        if (e.target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName)) return;
        const d = itemAround(K.selected() || document.body);
        if (!d || d.el !== K.selected()) return;
        e.preventDefault(); e.stopImmediatePropagation();
        const kin = kinOf(d), to = kin.indexOf(d.el) + (/Up|Left/.test(e.key) ? -1 : 1);
        if (to >= 0 && to < kin.length) K.run({ op: 'item-to', root: K.ensureAisId(d.root), id: K.ensureAisId(d.el), to: to });
    }, true);

    if (K.selected()) K.refresh();
})();
