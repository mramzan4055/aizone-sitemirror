/**
 * v15.9.0: makes the shop parts smooth. Every part works without it: links,
 * forms and WooCommerce's own pages do the real work.
 */
(function ($) {
    'use strict';
    const S = window.smwpStore || {}, T = S.text || {}, still = matchMedia('(prefers-reduced-motion:reduce)').matches;
    const q = (s, r) => (r || document).querySelector(s), qa = (s, r) => Array.from((r || document).querySelectorAll(s));
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
    const arrow = d => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' + (d < 0 ? 'm15 5-7 7 7 7' : 'm9 5 7 7-7 7') + '"/></svg>';
    const store = { get(k) { try { return JSON.parse(localStorage.getItem(k)) || []; } catch (e) { return []; } }, set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* private window */ } } };
    const safe = u => { try { return new URL(u, location.href).origin === location.origin ? u : ''; } catch (e) { return ''; } };

    /* ---- Side panels ---- */
    function drawer(title, body, left) {
        const d = el('dialog', 'smx-drawer' + (left ? ' is-left' : '')), head = el('div', 'smx-drawer__head'), h = el('h2', '', title), x = el('button', 'smx-drawer__x', '×'), b = el('div', 'smx-drawer__body');
        x.type = 'button'; x.setAttribute('aria-label', T.close || 'Close'); d.setAttribute('aria-label', title);
        head.append(h, x); b.append(body); d.append(head, b); document.body.append(d);
        const close = () => { if (still) { d.close(); return; } d.classList.add('is-closing'); setTimeout(() => d.close(), 190); };
        x.onclick = close;
        d.addEventListener('click', e => { if (e.target === d) close(); });
        d.addEventListener('cancel', e => { e.preventDefault(); close(); });
        d.smx = { open() { d.classList.remove('is-closing'); d.showModal(); }, close: close };
        return d;
    }
    let side = null;
    function cart() {
        if (!side) { side = drawer(T.cart, el('div', 'widget_shopping_cart_content')); }
        $(document.body).trigger('wc_fragment_refresh');
        if (!side.open) side.smx.open();
    }
    document.addEventListener('click', e => {
        const a = e.target.closest('a.smwp-cart');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || location.pathname + location.search === new URL(a.href).pathname + new URL(a.href).search) return;
        e.preventDefault(); cart();
    });
    $(document.body).on('added_to_cart', (e, fragments, hash, $b) => {
        const bump = () => qa('.smwp-cart').forEach(c => { c.classList.remove('is-bump'); void c.offsetWidth; c.classList.add('is-bump'); });
        const card = $b && $b[0] && $b[0].closest('article'), img = card && q('.smx-media img', card), to = q('.smwp-cart');
        if (img && to && !still) {
            const a = img.getBoundingClientRect(), z = to.getBoundingClientRect(), c = img.cloneNode();
            c.removeAttribute('id'); Object.assign(c.style, { position: 'fixed', zIndex: 999, left: a.left + 'px', top: a.top + 'px', width: a.width + 'px', height: a.height + 'px', margin: 0, borderRadius: '16px', pointerEvents: 'none', objectFit: 'cover' });
            document.body.append(c);
            c.animate([{ transform: 'none', opacity: 1 }, { transform: 'translate(' + (z.left - a.left - a.width / 2 + 20) + 'px,' + (z.top - a.top - a.height / 2 + 20) + 'px) scale(.08)', opacity: .5 }], { duration: 620, easing: 'cubic-bezier(.5,-.1,.3,1)' }).onfinish = () => { c.remove(); bump(); };
        } else bump();
        if (!card || !still) setTimeout(cart, card ? 700 : 0);
    });

    /* ---- Search as you type ---- */
    function suggest(root) { qa('.smx-search', root).forEach(form => {
        const input = q('input[type=search]', form), list = q('.smx-search__list', form); let timer, last = '', at = -1, ask = null;
        const hide = () => { list.hidden = true; at = -1; input.removeAttribute('aria-activedescendant'); };
        input.setAttribute('role', 'combobox'); input.setAttribute('aria-expanded', 'false');
        const show = (items, word) => {
            list.textContent = '';
            items.forEach((p, i) => {
                const a = el('a'), url = safe(p.permalink); if (!url) return;
                a.href = url; a.id = 'smx-s' + i;
                const im = p.images && p.images[0]; if (im) { const n = el('img'); n.src = im.thumbnail; n.alt = ''; a.append(n); }
                const box = el('span'), m = p.prices || {}, amount = (Number(m.price) / Math.pow(10, m.currency_minor_unit || 0)).toLocaleString(undefined, { minimumFractionDigits: 0 });
                const name = el('b'); name.innerHTML = p.name.replace(/<[^>]*>/g, ''); box.append(name, el('small', '', (m.currency_prefix || '') + amount + (m.currency_suffix || ''))); a.append(box); list.append(a);
            });
            if (items.length) { const all = el('a', 'is-all', T.all); all.href = S.shop + (S.shop.includes('?') ? '&' : '?') + 's=' + encodeURIComponent(word); list.append(all); } else list.append(el('p', '', T.nothing));
            list.hidden = false; at = -1; input.setAttribute('aria-expanded', 'true');
        };
        input.addEventListener('input', () => {
            clearTimeout(timer); const word = input.value.trim();
            if (word.length < 2) { hide(); last = ''; return; }
            timer = setTimeout(() => {
                if (word === last) { list.hidden = false; return; }
                last = word; if (ask) ask.abort(); ask = new AbortController();
                fetch(S.api + (S.api.includes('?') ? '&' : '?') + 'per_page=6&search=' + encodeURIComponent(word), { signal: ask.signal }).then(r => r.ok ? r.json() : Promise.reject()).then(r => { if (word === input.value.trim()) show(r, word); }).catch(() => {});
            }, 220);
        });
        input.addEventListener('focus', () => { if (last && last === input.value.trim() && list.children.length) list.hidden = false; });
        input.addEventListener('keydown', e => {
            const links = qa('a', list);
            if (e.key === 'Escape') { hide(); return; }
            if (list.hidden || !links.length) return;
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); at = (at + (e.key === 'ArrowDown' ? 1 : -1) + links.length) % links.length; links.forEach((l, i) => l.classList.toggle('is-on', i === at)); links[at].scrollIntoView({ block: 'nearest' }); if (links[at].id) input.setAttribute('aria-activedescendant', links[at].id); }
            if (e.key === 'Enter' && at >= 0) { e.preventDefault(); links[at].click(); }
        });
        document.addEventListener('click', e => { if (!form.contains(e.target)) hide(); });
    }); }
    suggest(document);

    /* ---- Header gets smaller while scrolling down ---- */
    const head = q('.smx-hd');
    if (head) { let y = scrollY; addEventListener('scroll', () => { const d = scrollY - y; if (Math.abs(d) < 12) return; const strip = q('.smx-hd [data-part=strip]'); head.style.setProperty('--smx-strip', (strip ? strip.offsetHeight + 1 : 0) + 'px'); head.classList.toggle('is-down', scrollY > 260 && (d > 0 || innerWidth < 821)); y = scrollY; }, { passive: true }); }

    /* ---- Banners ---- */
    qa('[data-smx-slides]').forEach(box => {
        const track = box.firstElementChild, slides = Array.from(track.children); if (slides.length < 2) { slides.forEach(s => s.classList.add('is-seen')); return; }
        const nav = el('div', 'smx-slides-nav'), dots = slides.map((s, i) => { const b = el('button'); b.type = 'button'; b.append(el('i')); b.setAttribute('aria-label', String(i + 1) + ' / ' + slides.length); b.onclick = () => go(i, true); nav.append(b); return b; });
        let at = 0, timer = null, stopped = still;
        const go = (i, hand) => { if (hand) stop(); at = (i + slides.length) % slides.length; track.scrollTo({ left: slides[at].offsetLeft - track.offsetLeft, behavior: still ? 'auto' : 'smooth' }); };
        const run = () => { clearInterval(timer); if (!stopped) timer = setInterval(() => go(at + 1), 5500); };
        const stop = () => { stopped = true; clearInterval(timer); };
        [-1, 1].forEach(d => { const b = el('button', 'smx-go ' + (d < 0 ? 'is-prev' : 'is-next')); b.type = 'button'; b.innerHTML = arrow(d); b.setAttribute('aria-label', d < 0 ? '←' : '→'); b.onclick = () => go(at + d, true); box.append(b); });
        box.append(nav);
        const watch = new IntersectionObserver(es => es.forEach(e => { e.target.classList.toggle('is-seen', e.isIntersecting); if (e.isIntersecting) { at = slides.indexOf(e.target); dots.forEach((b, i) => b.setAttribute('aria-current', String(i === at))); } }), { root: track, threshold: .55 });
        slides.forEach(s => watch.observe(s));
        box.addEventListener('pointerenter', () => clearInterval(timer)); box.addEventListener('pointerleave', run);
        box.addEventListener('focusin', () => clearInterval(timer)); box.addEventListener('focusout', run); track.addEventListener('touchstart', stop, { passive: true });
        document.addEventListener('visibilitychange', () => document.hidden ? clearInterval(timer) : run());
        run();
    });

    /* ---- Sliding rows ---- */
    function rows(root) {
        qa('.smx-row', root).forEach(row => {
            if (row.parentElement.classList.contains('smx-rowbox')) return;
            const box = el('div', 'smx-rowbox'); row.before(box); box.append(row);
            const b = [-1, 1].map(d => { const n = el('button', 'smx-go ' + (d < 0 ? 'is-prev' : 'is-next')); n.type = 'button'; n.innerHTML = arrow(d); n.setAttribute('aria-label', d < 0 ? '←' : '→'); n.onclick = () => row.scrollBy({ left: d * row.clientWidth * .85, behavior: still ? 'auto' : 'smooth' }); box.append(n); return n; });
            const see = () => { b[0].disabled = Math.abs(row.scrollLeft) < 8; b[1].disabled = Math.abs(row.scrollLeft) + row.clientWidth > row.scrollWidth - 8; };
            row.addEventListener('scroll', see, { passive: true }); new ResizeObserver(see).observe(row); see();
        });
    }
    rows(document);
    if (!still && 'IntersectionObserver' in window) {
        const rise = new IntersectionObserver(es => es.forEach(e => { if (!e.isIntersecting) return; rise.unobserve(e.target); Array.from(e.target.children).slice(0, 8).forEach((c, i) => { c.style.animationDelay = i * 45 + 'ms'; c.classList.add('smx-rise'); c.addEventListener('animationend', () => { c.classList.remove('smx-rise'); c.style.animationDelay = ''; }, { once: true }); }); }), { rootMargin: '0px 0px -8% 0px' });
        qa('.smx-row .smx-loop,.smx-cats,.smx-quad').forEach(n => { if (n.getBoundingClientRect().top > innerHeight) rise.observe(n); });
    }

    /* ---- Menu, search button, countdown, show more ---- */
    qa('.smx-allcats').forEach(d => { document.addEventListener('click', e => { if (d.open && !d.contains(e.target)) d.open = false; }); d.addEventListener('keydown', e => { if (e.key === 'Escape' && d.open) { d.open = false; q('summary', d).focus(); } }); });
    qa('.smx-find').forEach(b => { let d = null; const t = b.parentElement.querySelector('template'); b.onclick = () => { if (!d) { const box = el('div', 'smx-findbox'); box.append(t.content.cloneNode(true)); d = drawer(T.search, box); d.classList.add('is-top'); suggest(d); } d.smx.open(); const i = q('input[type=search]', d); if (i) i.focus(); }; });
    /* ---- Log in or create an account without leaving the page ---- */
    let enter = null;
    document.addEventListener('click', e => {
        const a = e.target.closest('a.smx-enter'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey || q('.smx-cp form.login')) return; e.preventDefault();
        if (enter) { enter.smx.open(); return; }
        const box = el('div', 'smx-door'); box.append(el('div', 'smx-wait')); enter = drawer(T.login, box); enter.smx.open();
        fetch(a.href, { credentials: 'same-origin', cache: 'no-store' }).then(r => r.ok ? r.text() : Promise.reject()).then(t => {
            const doc = new DOMParser().parseFromString(t, 'text/html'), forms = [['login', T.login], ['register', T.signup]].map(x => [q('form.woocommerce-form-' + x[0], doc), x[1]]).filter(x => x[0]);
            if (!forms.length) { location.href = a.href; return; }
            box.textContent = ''; const tabs = el('div', 'smx-door__tabs');
            forms.forEach((x, i) => { const f = document.importNode(x[0], true), b = el('button', '', x[1]); f.action = a.href; qa('script', f).forEach(n => n.remove()); qa('[id]', f).forEach(n => { const old = n.id; n.id = 'smx-' + old; qa('label[for="' + CSS.escape(old) + '"]', f).forEach(l => { l.htmlFor = n.id; }); }); qa('.show-password-input', f).forEach(n => n.remove()); f.hidden = i > 0; b.type = 'button'; b.setAttribute('aria-pressed', String(!i)); b.onclick = () => { qa('form', box).forEach(n => { n.hidden = n !== f; }); qa('button', tabs).forEach(n => n.setAttribute('aria-pressed', String(n === b))); const n = q('input:not([type=hidden])', f); if (n) n.focus(); }; tabs.append(b); box.append(f); });
            if (forms.length > 1) box.prepend(tabs); const first = q('form:not([hidden]) input:not([type=hidden])', box); if (first) first.focus();
        }).catch(() => { location.href = a.href; });
    });
    const clocks = qa('.smx-until[data-until]');
    if (clocks.length) {
        const two = n => String(n).padStart(2, '0'), tick = () => clocks.forEach(c => { let s = Math.max(0, Math.floor(c.dataset.until - Date.now() / 1000)); const d = Math.floor(s / 86400); s %= 86400; const parts = [[Math.floor(s / 3600), T.h], [Math.floor(s / 60) % 60, T.m], [s % 60, T.s]]; if (d) parts.unshift([d, T.d]); if (c.children.length !== parts.length) c.replaceChildren(...parts.map(() => { const n = el('span'); n.append(el('b'), el('small')); return n; })); parts.forEach((x, i) => { const n = c.children[i]; n.firstChild.textContent = i || !d ? two(x[0]) : x[0]; n.lastChild.textContent = x[1]; }); });
        clocks.forEach(c => c.setAttribute('role', 'timer')); tick(); setInterval(tick, 1000);
    }
    document.addEventListener('click', e => {
        const a = e.target.closest('.smx-grid__more'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); a.classList.add('is-busy');
        const boxes = qa('[data-part=grid]'), at = boxes.indexOf(a.closest('[data-part=grid]'));
        fetch(a.href, { credentials: 'same-origin' }).then(r => r.text()).then(t => { const box = qa('[data-part=grid]', new DOMParser().parseFromString(t, 'text/html'))[at], loop = q('.smx-loop', boxes[at]); if (!box) { location.href = a.href; return; } const next = q('.smx-grid__more', box), first = q('article', box); qa('article', box).forEach((n, i) => { const c = document.importNode(n, true); if (!still) { c.classList.add('smx-rise'); c.style.animationDelay = Math.min(i, 11) * 35 + 'ms'; c.addEventListener('animationend', () => { c.classList.remove('smx-rise'); c.style.animationDelay = ''; }, { once: true }); } loop.append(c); if (n === first) setTimeout(() => { const l = q('h3 a', c); if (l) l.focus({ preventScroll: true }); }, 60); }); if (next) { a.href = next.getAttribute('href'); a.classList.remove('is-busy'); } else a.remove(); hearts(); }).catch(() => { location.href = a.href; });
    });

    /* ---- Saved items ---- */
    const KEY = 'smwp-saved', saved = () => store.get(KEY);
    function hearts() {
        const ids = saved().map(x => x.id);
        qa('.smx-heart').forEach(b => { let i; try { i = JSON.parse(b.dataset.item); } catch (e) { return; } b.setAttribute('aria-pressed', String(ids.includes(i.id))); });
        qa('.smx-saved__n').forEach(n => { n.textContent = ids.length; n.hidden = !ids.length; });
    }
    let list = null;
    function drawSaved() {
        const box = q('.smx-savedbox', list); box.textContent = '';
        if (!saved().length) { box.append(el('p', '', T.none)); return; }
        const ul = el('ul', 'smx-savedlist');
        saved().forEach(p => { const url = safe(p.url); if (!url) return; const li = el('li'), a = el('a', '', p.name), im = el('img'), x = el('button', '', '×'); a.href = url; if (safe(p.img)) { im.src = p.img; im.alt = ''; li.append(im); } x.type = 'button'; x.setAttribute('aria-label', T.unsave + ': ' + p.name); x.onclick = () => { store.set(KEY, saved().filter(s => s.id !== p.id)); hearts(); drawSaved(); }; li.append(a, el('small', '', p.price), x); ul.append(li); });
        box.append(ul);
    }
    document.addEventListener('click', e => {
        const b = e.target.closest('.smx-heart');
        if (b) {
            e.preventDefault(); const p = JSON.parse(b.dataset.item), has = saved().some(s => s.id === p.id);
            store.set(KEY, has ? saved().filter(s => s.id !== p.id) : [p].concat(saved()).slice(0, 60)); b.classList.remove('is-pop'); void b.offsetWidth; b.classList.add('is-pop'); hearts(); return;
        }
        if (e.target.closest('.smx-saved')) { if (!list) list = drawer(T.saved, el('div', 'smx-savedbox')); drawSaved(); list.smx.open(); }
    });
    hearts(); addEventListener('storage', hearts); addEventListener('pageshow', hearts);

    /* ---- Recently viewed ---- */
    const SEEN = 'smwp-seen', seen = store.get(SEEN).filter(p => !S.view || p.id !== S.view.id);
    qa('.smx-recent').forEach(box => {
        if (!seen.length) return; const loop = q('.smx-loop', box);
        seen.slice(0, 12).forEach(p => { const url = safe(p.url); if (!url) return; const a = el('article'), m = el('a', 'smx-media'), b = el('div', 'smx-body'), h = el('h3'), l = el('a', '', p.name); m.href = l.href = url; m.tabIndex = -1; m.setAttribute('aria-hidden', 'true'); if (safe(p.img)) { const im = el('img'); im.src = p.img; im.alt = ''; im.loading = 'lazy'; m.append(im); } h.append(l); b.append(h, el('div', 'smx-price', p.price)); a.append(m, b); loop.append(a); });
        box.hidden = false; rows(box);
    });
    if (S.view) store.set(SEEN, [S.view].concat(seen).slice(0, 16));

    /* ---- Filters without a reload ---- */
    const form = q('.smx-filters-form'), main = q('.smx-lp__main') || q('[data-part=products]');
    let wait = null, asking = null;
    function dual(root) {
        qa('.smx-price-range', root).forEach(r => {
            const lo = +r.dataset.lo, hi = +r.dataset.hi, step = +r.dataset.step, nums = qa('input[type=number]', r), two = el('div', 'smx-two');
            const s = nums.map(n => { const i = el('input'); i.type = 'range'; i.min = lo; i.max = hi; i.step = 1; i.value = n.value; i.setAttribute('aria-label', n.parentElement.firstChild.textContent.trim()); two.append(i); return i; });
            const paint = () => { two.style.setProperty('--a', (nums[0].value - lo) / (hi - lo) * 100 + '%'); two.style.setProperty('--b', (nums[1].value - lo) / (hi - lo) * 100 + '%'); };
            s.forEach((i, k) => { i.addEventListener('input', () => { let v = +i.value; if (v !== lo && v !== hi) v = Math.round(v / step) * step; v = k ? Math.max(v, +nums[0].value) : Math.min(v, +nums[1].value); v = Math.min(hi, Math.max(lo, v)); nums[k].value = i.value = v; paint(); }); });
            nums.forEach((n, k) => n.addEventListener('input', () => { s[k].value = n.value; paint(); }));
            r.append(two); paint();
        });
    }
    function address() {
        const p = new URLSearchParams(), r = q('.smx-price-range', form);
        new FormData(form).forEach((v, k) => { if (v === '' || (k === 'min_price' && r && +v <= +r.dataset.lo) || (k === 'max_price' && r && +v >= +r.dataset.hi)) return; if (/^query_type_/.test(k) && !form.elements['filter_' + k.slice(11)].value) return; p.append(k, v); });
        const t = p.toString(); return form.action.split('?')[0] + (t ? '?' + t : '');
    }
    function load(url, push) {
        if (asking) asking.abort(); asking = new AbortController(); const box = q('.smx-list'); if (box) box.classList.add('is-busy');
        return fetch(url, { signal: asking.signal, credentials: 'same-origin' }).then(r => r.ok || r.status === 404 ? r.text() : Promise.reject()).then(t => {
            const doc = new DOMParser().parseFromString(t, 'text/html'), now = q('.smx-lp__main', doc) || q('[data-part=products]', doc);
            if (!now) { location.href = url; return; }
            const swap = () => { main.innerHTML = now.innerHTML; const f = q('.smx-filters-form', doc); if (f && !form.contains(document.activeElement)) { form.innerHTML = f.innerHTML; form.action = f.getAttribute('action'); dual(form); } document.title = doc.title; ready(); hearts(); };
            if (push) history.pushState({ smx: 1 }, '', url);
            if (document.startViewTransition && !still) document.startViewTransition(swap); else swap();
            const top = main.getBoundingClientRect().top + scrollY - (head ? head.offsetHeight : 0) - 14; if (scrollY > top + 200) scrollTo({ top: top, behavior: still ? 'auto' : 'smooth' });
        }).catch(e => { if (!e || e.name !== 'AbortError') location.href = url; });
    }
    let panel = null, place = null;
    function ready() {
        const bar = q('.smx-shop-bar'), chipsAt = q('.smx-list') || q('.woocommerce-info', main);
        if (bar && form && !q('.smx-filter-open', bar)) {
            const b = el('button', 'smx-filter-open', T.filters); b.type = 'button';
            b.onclick = () => { if (!panel) { place = form.parentElement; panel = drawer(T.filters, el('div'), true); panel.addEventListener('close', () => place.append(form)); const go = el('button', 'smx-apply', T.show); go.type = 'button'; go.style.margin = '0'; const foot = el('div'); foot.style.cssText = 'padding:12px 16px;border-top:1px solid #e4e8e6'; go.onclick = () => panel.smx.close(); foot.append(go); panel.append(foot); } q('.smx-drawer__body', panel).append(form); panel.smx.open(); };
            bar.append(b);
        }
        if (form && chipsAt && !q('.smx-chips', main)) {
            const box = el('div', 'smx-chips'), u = new URL(location.href), add = (text, change) => { const a = el('a', '', text + ' ×'), n = new URL(u); change(n.searchParams); n.searchParams.delete('paged'); a.href = n; a.dataset.smxGo = '1'; box.append(a); };
            u.searchParams.forEach((v, k) => { if (/^filter_/.test(k)) v.split(',').forEach(x => { const i = q('input[data-filter="' + CSS.escape(k.slice(7)) + '"][value="' + CSS.escape(x) + '"]', form); if (i) add(i.parentElement.textContent.trim(), p => { const rest = v.split(',').filter(y => y !== x); if (rest.length) p.set(k, rest.join(',')); else { p.delete(k); p.delete('query_type_' + k.slice(7)); } }); }); if (/^smx_(sale|stock)$/.test(k)) add(form.elements[k].parentElement.textContent.trim(), p => p.delete(k)); });
            const a = u.searchParams.get('min_price'), b = u.searchParams.get('max_price'); if (a || b) add((a ? '≥ ' + (+a).toLocaleString() : '') + (a && b ? ' · ' : '') + (b ? '≤ ' + (+b).toLocaleString() : ''), p => { p.delete('min_price'); p.delete('max_price'); });
            if (box.children.length) chipsAt.before(box);
        }
        const sort = q('.woocommerce-ordering select', main); if (sort && form) { sort.onchange = e => { e.stopPropagation(); const u = new URL(location.href); u.searchParams.set('orderby', sort.value); u.searchParams.delete('paged'); load(u.href.replace(/\/page\/\d+/, ''), true).then(() => { const h = form.elements.orderby; if (h) h.value = new URL(location.href).searchParams.get('orderby'); }); }; $(sort).closest('form').off('change'); }
    }
    if (form && main) {
        form.classList.add('is-live'); dual(form); ready();
        const later = ms => { clearTimeout(wait); wait = setTimeout(() => load(address(), true), ms); };
        form.addEventListener('change', e => { const k = e.target.dataset.filter; if (k) form.elements['filter_' + k].value = qa('input[data-filter="' + CSS.escape(k) + '"]:checked', form).map(i => i.value).join(','); later(e.target.type === 'checkbox' ? 60 : 250); });
        form.addEventListener('submit', e => { e.preventDefault(); load(address(), true); });
        document.addEventListener('click', e => { const a = e.target.closest('[data-smx-go],.smx-filters-head a,.smx-lp nav.woocommerce-pagination a'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return; e.preventDefault(); if (panel && panel.open) panel.smx.close(); load(a.href, true); });
        history.replaceState({ smx: 1 }, ''); addEventListener('popstate', e => { if (e.state && e.state.smx) load(location.href, false); });
    }

    /* ---- Minus and plus beside a number ---- */
    function steps(root) {
        qa('.quantity:not(.has-steps)', root).forEach(box => {
            const i = q('input.qty[type=number]', box); if (!i || i.readOnly) return;
            const move = d => { const min = i.min === '' ? 0 : +i.min, max = i.max === '' ? Infinity : +i.max, step = +i.step || 1, v = Math.min(max, Math.max(min, (+i.value || 0) + d * step)); if (v === +i.value) return; i.value = v; $(i).trigger('change'); i.dispatchEvent(new Event('input', { bubbles: true })); };
            [[-1, '−'], [1, '+']].forEach(x => { const b = el('button', '', x[1]); b.type = 'button'; b.setAttribute('aria-label', x[0] < 0 ? T.minus : T.plus); b.onclick = () => move(x[0]); if (x[0] < 0) i.before(b); else i.after(b); }); box.classList.add('has-steps');
        });
    }
    steps(document); $(document.body).on('updated_wc_div updated_cart_totals', () => steps(document));

    if (q('.woocommerce-cart-form')) {
        document.body.classList.add('smx-auto'); let later = null;
        $(document.body).on('change input', '.woocommerce-cart-form input.qty', () => { clearTimeout(later); later = setTimeout(() => { const b = q('.woocommerce-cart-form [name=update_cart]'); if (b) { b.disabled = false; b.click(); } }, 700); });
    }

    /* ---- A product with its choices: on its page and in the quick view ---- */
    const say = t => { qa('.smx-say').forEach(n => n.remove()); const n = el('div', 'smx-say', t); n.setAttribute('role', 'status'); (qa('dialog[open]').pop() || document.body).append(n); setTimeout(() => n.remove(), 2200); };
    const money = v => { const m = S.money, p = Math.abs(v).toFixed(m.n).split('.'); return m.f.replace('%1$s', m.s).replace('%2$s', p[0].replace(/\B(?=(\d{3})+(?!\d))/g, m.t) + (p[1] ? m.d + p[1] : '')); };
    function product(root, quick) {
        const buy = q('form.cart', root); if (!buy) return;
        const vary = buy.classList.contains('variations_form'), priceBox = q('[data-part=price] .smx-shop', root), first = priceBox ? priceBox.innerHTML : '';
        let choices = false; try { choices = vary ? JSON.parse(buy.dataset.product_variations) : false; } catch (e) { choices = false; }
        const picks = qa('.smx-pick', buy).map(box => ({ box: box, select: box.parentElement.querySelector('select'), all: qa('button', box) }));
        const now = () => { const o = {}; picks.forEach(p => { o[p.select.dataset.attribute_name || p.select.name] = p.select.value; }); return o; };
        const fits = (v, want) => Object.keys(want).every(k => !want[k] || !(k in v.attributes) || v.attributes[k] === '' || v.attributes[k] === want[k]);
        function paint() {
            const have = now();
            picks.forEach(p => {
                const key = p.select.dataset.attribute_name || p.select.name, label = p.box.closest('tr') && q('th label', p.box.closest('tr')); let shown = '';
                p.all.forEach(b => {
                    const on = p.select.value === b.dataset.v, want = Object.assign({}, have, { [key]: b.dataset.v });
                    b.setAttribute('aria-pressed', String(on)); if (on) shown = q('b', b).textContent;
                    if (!choices) return;
                    const list = choices.filter(v => fits(v, want) && v.is_purchasable !== false && v.is_in_stock);
                    b.classList.toggle('is-off', !list.length);
                    // A price on the button only where this choice changes it.
                    const cheap = choices.filter(v => fits(v, want)).sort((x, y) => x.display_price - y.display_price)[0];
                    b.smxPrice = cheap ? cheap.display_price : null; q('small', b).textContent = cheap && !b.classList.contains('has-pic') ? cheap.smx_price : '';
                });
                if (new Set(p.all.map(b => b.smxPrice)).size < 2) p.all.forEach(b => { q('small', b).textContent = ''; });
                if (label) label.dataset.now = shown;
            });
        }
        picks.forEach(p => p.all.forEach(b => b.addEventListener('click', () => {
            const key = p.select.dataset.attribute_name || p.select.name, have = now(); let want = Object.assign({}, have, { [key]: b.dataset.v });
            if (choices && !choices.some(v => fits(v, want) && v.is_in_stock)) {
                // This one does not come with the other choices: take the nearest that exists.
                const near = choices.filter(v => fits(v, { [key]: b.dataset.v })).sort((x, y) => (y.is_in_stock - x.is_in_stock) || Object.keys(have).filter(k => y.attributes[k] === have[k]).length - Object.keys(have).filter(k => x.attributes[k] === have[k]).length)[0];
                if (near) Object.keys(want).forEach(k => { if (near.attributes[k]) want[k] = near.attributes[k]; });
            }
            // WooCommerce takes options out of the lists that do not fit; start from the full lists.
            picks.forEach(x => { $(x.select).val(''); }); $(buy).trigger('check_variations');
            picks.forEach(x => { $(x.select).val(want[x.select.dataset.attribute_name || x.select.name]); });
            $(buy).trigger('woocommerce_variation_select_change').trigger('check_variations'); paint();
        })));
        if (vary) {
            $(buy).on('found_variation', (e, v) => {
                if (priceBox && v.price_html) { const old = q('.price', priceBox) || priceBox.appendChild(el('p', 'price')), t = document.createElement('template'); t.innerHTML = v.price_html; const inner = q('.price', t.content), next = inner ? inner.innerHTML : v.price_html; let off = q('.smx-off', priceBox); if (old.innerHTML !== next) { old.innerHTML = next; const w = priceBox.parentElement; w.classList.remove('is-new'); void w.offsetWidth; w.classList.add('is-new'); } if (v.smx_off) { if (!off) { off = el('span', 'smx-off'); priceBox.append(off); } off.textContent = T.off.replace('{n}', v.smx_off); } else if (off) off.remove(); }
                const nail = q('.flex-control-thumbs img', root); if (nail && v.image && v.image.gallery_thumbnail_src) nail.src = v.image.gallery_thumbnail_src;
                const pic = q('.smx-quick__pic', root); if (pic && v.image && v.image.src) pic.src = v.image.src;
                if (!quick) { const u = new URL(location.href); Object.keys(v.attributes).forEach(k => { const val = now()[k]; if (val) u.searchParams.set(k, val); }); history.replaceState(history.state, '', u); }
                const sum = q('.smx-together .is-this input', root); if (sum) { sum.dataset.price = v.display_price; sum.dispatchEvent(new Event('change', { bubbles: true })); }
                paint();
            }).on('reset_data', () => { if (priceBox && !picks.some(p => p.select.value)) priceBox.innerHTML = first; paint(); });
            paint();
        }
        const add = q('.single_add_to_cart_button', buy), fast = q('.smx-buy', buy);
        buy.addEventListener('submit', e => {
            if (!window.fetch || (e.submitter && e.submitter.classList.contains('smx-buy')) || (add && add.classList.contains('disabled'))) return;
            e.preventDefault(); const d = new FormData(buy); if (add && add.name && !d.has(add.name)) d.append(add.name, add.value); add.classList.add('is-busy'); add.disabled = true;
            fetch(buy.action || location.href, { method: 'POST', body: d, credentials: 'same-origin' }).then(r => r.text()).then(t => {
                const doc = new DOMParser().parseFromString(t, 'text/html'), err = q('.woocommerce-error,.wc-block-components-notice-banner.is-error', doc); add.disabled = false; add.classList.remove('is-busy');
                if (err) { const n = el('p', 'smx-off', err.textContent.trim()); n.setAttribute('role', 'alert'); qa('.smx-off[role]', buy.parentElement).forEach(x => x.remove()); buy.after(n); return; }
                if (quick) quick.close();
                $(document.body).trigger('added_to_cart', [{}, '', $()]);
            }).catch(() => { add.disabled = false; buy.submit(); });
        });
        if (fast) fast.addEventListener('click', e => { if (add && add.classList.contains('disabled')) { e.preventDefault(); add.click(); } });
        return { form: buy, add: add, fast: fast };
    }
    const page = q('.smx-pp');
    if (page) {
        // WooCommerce looks for the pictures in the nearest ".product": make that the whole section, so a choice changes them.
        qa('.smx-shop.product', page).forEach(n => n.classList.remove('product')); page.classList.add('product');
        const one = product(page, null);
        if (one && one.add) {
            const bar = el('div', 'smx-buybar'), a = el('button', '', one.add.textContent), b = el('button', '', one.fast ? one.fast.textContent : ''); a.type = b.type = 'button'; a.onclick = () => one.add.click(); b.onclick = () => one.fast.click(); bar.append(a); if (one.fast) bar.append(b); document.body.append(bar);
            new IntersectionObserver(es => es.forEach(x => bar.classList.toggle('is-on', !x.isIntersecting && x.boundingClientRect.top < 0))).observe(one.form);
        }
        // Long texts open on request.
        qa('[data-part=desc] .smx-desc,[data-part=specs] .smx-specs', page).forEach(n => {
            const max = innerWidth < 761 ? 420 : 620; if (n.scrollHeight < max + 160) return;
            const b = el('button', 'smx-more', T.more); b.type = 'button'; b.setAttribute('aria-expanded', 'false'); n.classList.add('smx-fold', 'is-shut'); n.style.maxHeight = max + 'px'; n.after(b);
            b.onclick = () => { const shut = n.classList.toggle('is-shut'); n.style.maxHeight = shut ? max + 'px' : ''; b.textContent = shut ? T.more : T.less; b.setAttribute('aria-expanded', String(!shut)); if (shut) n.scrollIntoView({ block: 'nearest' }); };
        });
        // Reviews
        const write = q('.smx-rate__write', page), rev = q('.smx-reviews', page);
        if (write && rev) {
            const wrap = q('#review_form_wrapper', rev), list = q('#comments', rev); if (wrap && list) list.before(wrap);
            write.onclick = () => { const on = rev.classList.toggle('is-writing'); write.setAttribute('aria-expanded', String(on)); if (on) { const f = q('p.stars a,textarea,input:not([type=hidden])', wrap || rev); if (f) f.focus({ preventScroll: true }); (wrap || rev).scrollIntoView({ block: 'center', behavior: still ? 'auto' : 'smooth' }); } };
            if (!wrap && !q('.woocommerce-verification-required', rev)) write.hidden = true;
            qa('.smx-rate__bars button', page).forEach(b => b.addEventListener('click', () => { const on = b.getAttribute('aria-pressed') !== 'true'; qa('.smx-rate__bars button', page).forEach(x => x.setAttribute('aria-pressed', String(on && x === b))); qa('ol.commentlist>li', rev).forEach(li => { const r = q('.star-rating .rating', li); li.hidden = on && (!r || r.textContent !== b.dataset.stars); }); }));
        }
        page.addEventListener('click', e => { const a = e.target.closest('.woocommerce-review-link'), to = q('#reviews-part', page) || rev; if (a && to) { e.preventDefault(); to.scrollIntoView({ behavior: still ? 'auto' : 'smooth' }); } });
        // Buy it together
        const set = q('.smx-together', page);
        if (set && one) {
            const total = q('strong', set), go = q('.button', set), sum = () => { total.textContent = money(qa('input:checked', set).reduce((t, i) => t + Number(i.dataset.price), 0)); };
            set.addEventListener('change', sum);
            go.onclick = () => {
                if (one.add.classList.contains('disabled')) { one.add.click(); return; }
                go.disabled = true; go.classList.add('is-busy');
                qa('input:checked:not(:disabled)', set).reduce((p, i) => p.then(() => fetch(S.ajax, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ product_id: i.value, quantity: 1 }) }).then(r => r.json()).then(r => { if (r.error) throw r; })), Promise.resolve()).then(() => one.add.click(), () => say(T.failed)).then(() => { go.disabled = false; go.classList.remove('is-busy'); });
            };
        }
    }
    document.addEventListener('click', e => {
        const b = e.target.closest('.smx-share'); if (!b) return; const url = page ? location.href : b.dataset.url;
        if (navigator.share && matchMedia('(pointer:coarse)').matches) { navigator.share({ title: b.dataset.title, url: url }).catch(() => {}); return; }
        const done = () => say(T.copied); if (navigator.clipboard && isSecureContext) navigator.clipboard.writeText(url).then(done, () => {}); else { const i = el('input'); i.value = url; document.body.append(i); i.select(); document.execCommand('copy'); i.remove(); done(); }
    });

    /* ---- Cards: colours, second picture, choices without leaving the page ---- */
    document.addEventListener('mouseover', e => {
        const dot = e.target.closest('.smx-dots i[data-img]'), card = e.target.closest('.smx-loop article'); if (!card) return;
        const media = q('.smx-media', card), img = media && q('img:not(.smx-second)', media);
        if (dot && img) { if (!img.dataset.was) img.dataset.was = img.src; img.removeAttribute('srcset'); img.src = dot.dataset.img; qa('.smx-dots i', card).forEach(x => x.classList.toggle('is-on', x === dot)); const two = q('.smx-second', media); if (two) two.remove(); media.removeAttribute('data-second'); return; }
        if (media && media.dataset.second && matchMedia('(hover:hover)').matches) { const two = el('img', 'smx-second'); two.alt = ''; two.onload = () => requestAnimationFrame(() => two.classList.add('is-in')); two.src = media.dataset.second; media.removeAttribute('data-second'); media.append(two); }
    });
    let quick = null;
    document.addEventListener('click', e => {
        const a = e.target.closest('.smx-cart a.product_type_variable'); if (!a || e.ctrlKey || e.metaKey || e.shiftKey || !safe(a.href) || !$.fn.wc_variation_form) return;
        e.preventDefault();
        if (quick) quick.remove();
        quick = el('dialog', 'smx-quick'); const d = quick, x = el('button', 'smx-drawer__x', '×'), body = el('div'); x.type = 'button'; x.setAttribute('aria-label', T.close); x.onclick = () => d.close(); body.append(el('div', 'smx-wait')); d.append(x, body); d.setAttribute('aria-label', T.choose);
        d.addEventListener('click', ev => { if (ev.target === d) d.close(); }); document.body.append(d); d.showModal();
        fetch(a.href, { credentials: 'same-origin' }).then(r => r.ok ? r.text() : Promise.reject()).then(t => {
            const doc = new DOMParser().parseFromString(t, 'text/html'), top = q('.smx-pp__top', doc); if (!top || !q('form.cart', top)) { location.href = a.href; return; }
            const pics = q('[data-part=pictures]', top), im = pics && q('.woocommerce-product-gallery__image img', pics); if (pics) { pics.textContent = ''; if (im) { const n = el('img', 'smx-quick__pic'); n.src = safe(im.dataset.src || im.src); n.alt = ''; pics.append(n); } }
            qa('script', top).forEach(n => n.remove()); body.textContent = ''; body.className = 'smx-pp'; body.append(document.importNode(top, true));
            const link = el('a', 'smx-quick__link', T.full); link.href = a.href; q('form.cart', body).after(link);
            steps(body); const form = $(q('form.variations_form', body)); product(body, d); form.wc_variation_form();
        }).catch(() => { location.href = a.href; });
    });
    // The picture grows from the card into the product page.
    /* ---- Pictures of a product when WooCommerce's slider did not come ---- */
    const plain = () => qa('.smx-pp:not(.is-stack) .woocommerce-product-gallery').forEach(g => {
        const box = q('.woocommerce-product-gallery__wrapper', g), all = qa('.woocommerce-product-gallery__image', g);
        if (!box || all.length < 2 || q('.flex-viewport', g) || $.fn.flexslider) return;
        const view = el('div', 'flex-viewport'), list = el('ol', 'flex-control-nav flex-control-thumbs'); view.style.overflow = 'hidden'; box.before(view); view.append(box);
        all.forEach((pic, i) => { const li = el('li'), n = el('img', i ? '' : 'flex-active'); n.src = safe(pic.dataset.thumb) || safe(q('img', pic).src); n.alt = pic.dataset.thumbAlt || ''; n.tabIndex = 0; n.setAttribute('role', 'button'); const show = () => { box.prepend(pic); qa('img', list).forEach(x => x.classList.toggle('flex-active', x === n)); }; n.onclick = show; n.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); show(); } }; li.append(n); list.append(li); });
        g.append(list);
    });
    document.readyState === 'complete' ? plain() : addEventListener('load', plain);
    const photo = q('.smx-pp .woocommerce-product-gallery__image img'); if (photo) photo.style.viewTransitionName = 'smx-photo';
    document.addEventListener('click', e => { const a = e.target.closest('.smx-loop article a:not(.button)'), im = a && q('.smx-media img', a.closest('article')); if (im) { if (photo) photo.style.viewTransitionName = ''; im.style.viewTransitionName = 'smx-photo'; } }, true);
    addEventListener('pageshow', e => { if (e.persisted) { qa('.smx-media img').forEach(i => { i.style.viewTransitionName = ''; }); if (photo) photo.style.viewTransitionName = 'smx-photo'; } });

    // v15.10.0: a colour changes the picture, the ground and where the button leads.
    qa('.smx-spot').forEach(box => {
        const img = q('.smx-spot__pic img', box), go = q('.smx-spot__go', box); let turn = 0;
        qa('.smx-spot__dots button', box).forEach(b => b.addEventListener('click', () => {
            if (b.getAttribute('aria-pressed') === 'true') return;
            const me = ++turn; qa('.smx-spot__dots button', box).forEach(x => x.setAttribute('aria-pressed', String(x === b))); box.style.setProperty('--c', b.dataset.c); if (go) go.href = b.dataset.to;
            const next = new Image(); next.src = b.dataset.img; box.classList.add('is-turning');
            Promise.all([next.decode().catch(() => { }), new Promise(r => setTimeout(r, still ? 0 : 200))]).then(() => { if (me !== turn) return; img.removeAttribute('srcset'); img.src = b.dataset.img; box.classList.remove('is-turning'); });
        }));
    });
    // Choose other products to compare; lines that say the same are quieter.
    qa('.smx-cmp').forEach(box => {
        let all; try { all = JSON.parse(box.dataset.all); } catch (e) { return; }
        const same = () => qa('tbody tr', box).forEach(tr => { const v = qa('td', tr).filter(x => x.offsetParent).map(x => x.textContent); tr.classList.toggle('is-same', v.length > 1 && v.every(x => x === v[0])); });
        qa('thead select', box).forEach((s, i) => s.addEventListener('change', () => {
            const p = all[s.value], th = s.closest('th'); q('img', th).src = p.img; q('.smx-cmp__price', th).innerHTML = p.price; q('a', th).href = p.url;
            qa('tbody tr', box).forEach(tr => { q('td[data-col="' + i + '"]', tr).textContent = p.s[tr.dataset.row] || '–'; }); same();
        })); same();
    });
    // The message about a mistake at checkout must not end up behind the fixed header.
    jQuery(document.body).on('checkout_error', () => {
        const n = document.querySelector('.woocommerce-NoticeGroup-checkout'), h = document.querySelector('.smx-hd'); if (!n) return;
        jQuery('html, body').stop(true);
        const stuck = h && /sticky|fixed/.test([h, h.parentElement, ...h.querySelectorAll('*')].slice(0, 12).map(e => e ? getComputedStyle(e).position : '').join()) ? Math.max(0, h.getBoundingClientRect().height) : 0;
        window.scrollTo({ top: Math.max(0, n.getBoundingClientRect().top + window.scrollY - stuck - 24), behavior: 'smooth' });
    });
})(jQuery);
